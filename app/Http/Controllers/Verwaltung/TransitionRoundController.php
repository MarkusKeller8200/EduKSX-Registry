<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountAdministration;
use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Support\SchoolYear;
use App\Transition\Access\InvitationService;
use App\Transition\Assistant\Assistant;
use App\Transition\Calendar\CalendarFeed;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Export\EscolaImportFile;
use App\Transition\Export\PlacementExport;
use App\Transition\MunicipalityCounts;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Info\ClassParentInfos;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Process\RoundSchedule;
use App\Transition\Provisional\ProvisionalPlacements;
use App\Transition\Reminders;
use App\Transition\RoundDataDeletion;
use App\Transition\RoundLock;
use App\Transition\RoundStatus;
use App\Transition\SchoolModel;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Einschulungen der Verwaltung Sek (Story B1, Bildschirme V1 und V2): anlegen, bearbeiten, Übersicht je Gemeinde.
 * Abschliessen (H2, #21) nur über die eigene Aktion: alle Links werden ungültig, danach nur noch lesen; Wiederöffnen
 * nur mit transition_rounds.admin und protokolliert. Erinnerungen an alle offenen Klassen (G2, #20).
 */
class TransitionRoundController extends Controller
{
    public function index(): Response
    {
        $rounds = TransitionRound::query()
            ->withCount(['classes', 'students'])
            ->orderByDesc('school_year_start')
            ->get()
            ->map(fn (TransitionRound $round): array => $this->roundProps($round) + [
                'classes_count' => (int) $round->getAttribute('classes_count'),
                'students_count' => (int) $round->getAttribute('students_count'),
            ])
            ->values()
            ->all();

        return Inertia::render('verwaltung/runden/index', [
            'rounds' => $rounds,
            // Kommendes Schuljahr nach Stichtag (#56): im Frühling 2027 ist das 2027/28, nicht 2028/29
            'nextSchoolYear' => SchoolYear::current() + 1,
            // Vorgaben aus Administration › Einstellungen (#63)
            'defaultReminderDays' => RegistrySettings::reminderDays(),
            'defaultDeadlines' => RegistrySettings::roundDefaults(SchoolYear::current() + 1),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        // Sek-Modell der Schule als Kopie (#124, M4): spätere Änderungen der Vorgabe wirken nicht auf diese Einschulung
        $round = TransitionRound::query()->create($data + SchoolModel::fromSettings()->roundAttributes() + ['status' => RoundStatus::Draft->value]);

        return redirect()->route('verwaltung.runden.show', $round)->with('status', 'Einschulung angelegt.');
    }

    public function show(Request $request, TransitionRound $round, Assistant $assistant): Response
    {
        $user = $request->user();
        // feste Zahl Abfragen, unabhängig von der Zahl der Gemeinden und Klassen (#26)
        ['classes' => $classes, 'students' => $students, 'unassigned' => $unassigned] = MunicipalityCounts::forRound($round);
        // Lieferaufträge der Primarschulgemeinden (#111): Stand je Gemeinde, eine Abfrage
        $deliveries = MunicipalityDelivery::query()->where('transition_round_id', $round->id)->with('invitedUser')->get()
            ->keyBy('sending_municipality_id');
        $shows = fn (string $ability): bool => AccountRights::has($request->user(), $ability);
        $municipalities = SendingMunicipality::query()->orderBy('name')->get()->map(function (SendingMunicipality $municipality) use ($classes, $students, $unassigned, $deliveries): array {
            $delivery = $deliveries->get($municipality->id);

            return [
                'id' => $municipality->id,
                'name' => $municipality->name,
                'classes_count' => $classes[$municipality->id] ?? 0,
                'students_count' => $students[$municipality->id] ?? 0,
                'unassigned_count' => $unassigned[$municipality->id] ?? 0,
                'archived' => $municipality->archived_at !== null,
                'invite_domain' => AccountAdministration::primaryDomain($municipality),
                'delivery' => $delivery instanceof MunicipalityDelivery ? [
                    'id' => $delivery->id,
                    'due_on' => $delivery->due_on->toDateString(),
                    'invited_on' => $delivery->invited_at->toDateString(),
                    'invited_name' => $delivery->invitedUser?->name,
                    'last_reminded_on' => $delivery->last_reminded_at?->toDateString(),
                    'delivered_on' => $delivery->delivered_at?->toDateString(),
                    'completed_on' => $delivery->completed_at?->toDateString(),
                    'overdue' => $delivery->isOverdue(),
                    'completed_automatically' => $delivery->completed_automatically,
                    'expired' => $delivery->isExpired(),
                ] : null,
            ];
        })->values()->all();

        $imports = $round->importRuns()->with('municipality')->latest()->limit(20)->get()->map(fn (ImportRun $run): array => [
            'id' => $run->id,
            'municipality' => $run->municipality->name,
            'status' => $run->status->value,
            'created_at' => $run->created_at?->toIso8601String(),
            'row_count' => $run->row_count,
            'error_count' => $run->error_count,
            'duplicate_count' => $run->duplicate_count,
            'created_count' => $run->created_count,
        ])->values()->all();

        return Inertia::render('verwaltung/runden/show', [
            'round' => $this->roundProps($round) + [
                'lock_version' => $round->lock_version,
                // für die Bestätigung beim Abschliessen (H2): Kinder ohne abgeschlossenes Formular, nur die Zahl
                'open_students_count' => $this->openStudentsCount($round),
                'closed_at' => $round->closed_at?->toIso8601String(),
                // Terminplan nach Handreichung VSA (#66, U28) mit Hinweisen zur Reihenfolge (nicht blockierend)
                'schedule' => RoundSchedule::dates($round),
                'schedule_hints' => RoundSchedule::hints($round),
                // alle Termine chronologisch mit Warnung Ferien/Wochenende (#329, U73)
                'schedule_list' => RoundSchedule::chronological($round),
                'delivery_default_due' => MunicipalityDeliveries::defaultDue($round)->toDateString(),
            ],
            'municipalities' => $municipalities,
            'imports' => $imports,
            // Export der eingeteilten Lernenden (#116): nur Zahlen, nur mit beiden Rechten (Auflage 275)
            'export' => AccountRights::granted($request->user(), 'transition_students.export', 'placement_decisions.read_sensitive')
                ? PlacementExport::count($round)
                : null,
            // Importdateien für CMI und Escola (#142): nur ob verfügbar (Klasseneinteilung abgeschlossen), nur mit allen Rechten der Route
            'escola_file' => $shows('transition_students.export') && $shows('transition_students.export_ahv_sensitive') && $shows('transition_students.export_special_details') && $shows('student_languages.export_protected') && $shows('student_origins.export_protected') && $shows('placement_decisions.read_sensitive') && $shows('transition_students.read_personal')
                ? ['available' => EscolaImportFile::available($round)]
                : null,
            // Löschvorschlag ohne Schullaufbahn (#363, Auflage 1251): nur Datum und Zahl, nur mit «Einschulungen verwalten»; fällig erst
            // bei abgeschlossener Einschulung
            'data_deletion' => RoundDataDeletion::offered() && AccountRights::granted($request->user(), 'transition_rounds.admin')
                ? [
                    'proposed_on' => RoundDataDeletion::proposedOn($round)->toDateString(),
                    'due' => RoundDataDeletion::due($round),
                    'count' => RoundDataDeletion::count($round),
                ]
                : null,
            // Assistent (#110): «Nächster Schritt: …» (nur die Bezeichnung)
            'next_step' => $user instanceof User ? $assistant->next($assistant->snapshot($round, $user)) : null,
        ]);
    }

    public function update(Request $request, TransitionRound $round): RedirectResponse
    {
        $data = $this->validated($request, $round);
        $status = RoundStatus::from((string) $request->validate([
            'status' => ['required', Rule::enum(RoundStatus::class)],
        ])['status']);
        // Abschliessen nur über die eigene Aktion (H2): dort werden die Links ungültig
        if ($status === RoundStatus::Closed && ! $round->isClosed()) {
            Gate::authorize('transition_rounds.admin');
            throw ValidationException::withMessages(['status' => 'Bitte «Einschulung abschliessen» verwenden.']);
        }
        $reopening = $round->isClosed() && $status !== RoundStatus::Closed;
        // abgeschlossen und nicht wiedergeöffnet: nur lesen (H2)
        if ($round->isClosed() && ! $reopening) {
            RoundLock::assertWritable($round, 'status');
        }
        // Wiederöffnen einer abgeschlossenen Einschulung nur mit transition_rounds.admin (H2)
        if ($reopening) {
            Gate::authorize('transition_rounds.admin');
        }

        try {
            $round->assertLockVersion($request->input('lock_version'));
            // abgeschlossen: nur lesen, ausser Wiederöffnen (dann nur der Status)
            if (! $round->isClosed()) {
                $round->fill($data);
            }
            $round->status = $status;
            $round->closed_at = $status === RoundStatus::Closed ? $round->closed_at : null;
            $round->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
        if ($reopening) {
            SecurityLog::record('round.reopened', Organization::id(), ['round_id' => $round->id]);
        }

        return redirect()->route('verwaltung.runden.show', $round)->with('status', $reopening
            ? 'Einschulung wieder geöffnet. Frühere Links bleiben ungültig; bitte Zugänge neu senden.'
            : 'Einschulung gespeichert.');
    }

    /**
     * Einschulung abschliessen (H2, #21): nach Bestätigung mit der Anzahl offener Kinder; alle Links und Codes werden
     * ungültig, danach ist alles nur noch lesbar. Ab `closed_at` laufen die Löschfristen (#22).
     */
    public function close(Request $request, TransitionRound $round, InvitationService $invitations): RedirectResponse
    {
        if ($round->isClosed()) {
            throw ValidationException::withMessages(['close' => 'Die Einschulung ist bereits abgeschlossen.']);
        }
        $request->validate([
            'confirm' => ['accepted'],
            'lock_version' => ['required', 'integer'],
        ], ['confirm.accepted' => 'Bitte bestätigen Sie den Abschluss.']);

        try {
            [$revoked, $parentAccesses, $parentReports] = DB::transaction(function () use ($request, $round, $invitations): array {
                $round->assertLockVersion($request->input('lock_version'));
                $round->forceFill(['status' => RoundStatus::Closed->value, 'closed_at' => now()])->save();

                // Elternzugänge und Elternfunktionen (#224–#228, Auflagen 741, 743, 744): mit dem Abschluss gelöscht
                $reports = ParentReports::forgetRound($round);
                ConversationSlots::forgetRound($round);
                ParentPreinformation::forgetRound($round);
                // provisorische Zuteilung der KLP (#288, Auflage 1103)
                ProvisionalPlacements::forgetRound($round);
                // Kalender-Abos der Lehrpersonen (#290, Auflage 1142)
                CalendarFeed::forgetRound($round);
                // Elterninfo der Klassen und Verzichte (#291, #294, Auflagen 1122, 1132)
                ClassParentInfos::forgetRound($round);
                ConversationWaivers::forgetRound($round);

                return [$invitations->revokeRound($round), ParentAccessService::forgetRound($round), $reports];
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['close' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
        SecurityLog::record('round.closed', Organization::id(), ['round_id' => $round->id, 'revoked_links' => $revoked, 'deleted_parent_accesses' => $parentAccesses, 'deleted_parent_reports' => $parentReports]);

        return redirect()->route('verwaltung.runden.show', $round)->with('status', 'Einschulung abgeschlossen. Alle Links der Klassenlehrpersonen sind ungültig.');
    }

    /** Erinnerung an alle Klassen mit offenen Formularen (G2, #20); höchstens einmal am Tag je Lehrperson. */
    public function remind(TransitionRound $round, Reminders $reminders): RedirectResponse
    {
        if ($round->status !== RoundStatus::Open) {
            throw ValidationException::withMessages(['reminder' => 'Erinnerungen gehen nur bei offener Einschulung.']);
        }
        $sent = $reminders->sendNow($round);

        return back()->with('status', $sent > 0
            ? 'Erinnerung an '.$sent.' Lehrperson(en) versendet.'
            : 'Keine Erinnerung versendet: keine offenen Formulare, kein gültiger Link, Frist abgelaufen oder heute schon erinnert.');
    }

    /** Sofort an fehlende Unterschriften der Eltern erinnern (#326, U69): nur bis «Unterschriften der Eltern bis». */
    public function remindSignatures(TransitionRound $round, Reminders $reminders): RedirectResponse
    {
        if ($round->status !== RoundStatus::Open) {
            throw ValidationException::withMessages(['reminder' => 'Erinnerungen gehen nur bei offener Einschulung.']);
        }
        if ($round->signatures_due_on === null) {
            throw ValidationException::withMessages(['reminder' => 'Bitte zuerst im Terminplan «Unterschriften der Eltern bis» setzen.']);
        }
        $sent = $reminders->sendSignaturesNow($round);

        return back()->with('status', $sent > 0
            ? 'Erinnerung an fehlende Unterschriften an '.$sent.' Lehrperson(en) versendet.'
            : 'Keine Erinnerung versendet: keine fehlenden Unterschriften, kein gültiger Link, Frist abgelaufen oder heute schon erinnert.');
    }

    /** Kinder ohne abgeschlossenes Formular (nur Zahl, kein Inhalt). */
    private function openStudentsCount(TransitionRound $round): int
    {
        // «nicht eintretend» (#67) zählt nicht als offen
        return $round->students()->entering()->whereDoesntHave('form', fn ($q) => $q->whereNotNull('submitted_at'))->count();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?TransitionRound $round = null): array
    {
        $data = $request->validate([
            'school_year_start' => [
                'required', 'integer', 'between:2000,2100',
                Rule::unique('transition_rounds', 'school_year_start')
                    ->where('organization_id', Organization::id())
                    ->ignore($round?->id),
            ],
            'name' => ['nullable', 'string', 'max:120'],
            'submission_due_on' => ['required', 'date_format:Y-m-d'],
            'second_submission_due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:submission_due_on'],
            'links_valid_until_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:submission_due_on'],
            'placement_requests_due_on' => ['nullable', 'date_format:Y-m-d'],
            'reminder_days_before' => ['nullable', 'integer', 'between:1,30'],
        ], [
            'school_year_start.unique' => 'Für dieses Schuljahr gibt es schon eine Einschulung.',
            'second_submission_due_on.after_or_equal' => 'Die Frist ZE2 liegt nach der Frist ZE1.',
            'links_valid_until_on.after_or_equal' => 'Die Links gelten mindestens bis zur Frist ZE1.',
        ]);
        $year = (int) $data['school_year_start'];
        $name = trim((string) ($data['name'] ?? ''));

        return [
            'school_year_start' => $year,
            'name' => $name !== '' ? $name : TransitionRound::defaultName($year),
            'submission_due_on' => $data['submission_due_on'],
            'second_submission_due_on' => $data['second_submission_due_on'] ?? null,
            'links_valid_until_on' => $data['links_valid_until_on'],
            'placement_requests_due_on' => $data['placement_requests_due_on'] ?? null,
            'reminder_days_before' => isset($data['reminder_days_before']) ? (int) $data['reminder_days_before'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function roundProps(TransitionRound $round): array
    {
        return [
            'id' => $round->id,
            'name' => $round->name,
            'school_year_start' => $round->school_year_start,
            'school_year' => $round->schoolYearLabel(),
            'submission_due_on' => $round->submission_due_on->toDateString(),
            'second_submission_due_on' => $round->second_submission_due_on?->toDateString(),
            'links_valid_until_on' => $round->links_valid_until_on->toDateString(),
            'placement_requests_due_on' => $round->placement_requests_due_on?->toDateString(),
            'reminder_days_before' => $round->reminder_days_before,
            'status' => $round->status->value,
            'status_label' => $round->status->label(),
        ];
    }
}
