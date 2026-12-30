<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\TransitionStatistic;
use App\Models\User;
use App\Retention\RetentionDates;
use App\Signature\SignatureWorkflow;
use App\Statistics\StatisticsArchive;
use App\Support\Organization;
use App\Support\Quantity;
use App\Support\RegistrySettings;
use App\Support\SchoolYear;
use App\Transition\Assistant\Assistant;
use App\Transition\ClassAssignment\ClassAnnouncement;
use App\Transition\LevelSubject;
use App\Transition\Overview\ScheduleSteps;
use App\Transition\Overview\ScheduleView;
use App\Transition\Parents\ParentDates;
use App\Transition\Planning\PlanningChecklist;
use App\Transition\Process\RoundSchedule;
use App\Transition\Reminders;
use App\Transition\RestoreHold;
use App\Transition\RoundClosing;
use App\Transition\RoundDataDeletion;
use App\Transition\RoundLock;
use App\Transition\RoundReopenReason;
use App\Transition\RoundStatus;
use App\Transition\SchoolModel;
use App\Transition\TransitionReporting;
use App\Transition\TransitionScopes;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Einschulungen der Verwaltung Sek (Story B1, Bildschirme V1 und V2): anlegen, bearbeiten (nur die Planung, #572).
 * Eröffnen (#510), Abschliessen (H2, #21) und Wiederöffnen sind eigene Aktionen mit Bestätigung und Protokoll, nur mit
 * transition_rounds.open_close; mit dem Abschluss werden alle Links ungültig, danach nur noch lesen. Erinnerungen an alle offenen Klassen (G2, #20).
 */
class TransitionRoundController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $sight = HouseScope::sight($user, 'transition_rounds.read');
        // festgehaltene Zahlen: der Restbestand sind Kinder mit laufendem Rekurs (#669, Auflage 2151)
        $archived = TransitionStatistic::query()->distinct()->pluck('transition_round_id')->all();
        $rounds = TransitionRound::query()
            ->withCount($sight->counts())
            ->orderByDesc('school_year_start')
            ->get()
            ->map(fn (TransitionRound $round): array => $this->roundProps($round) + [
                'classes_count' => (int) $round->getAttribute('classes_count'),
                'students_count' => in_array($round->id, $archived, true) ? null : (int) $round->getAttribute('students_count'),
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
        $model = SchoolModel::fromSettings();
        // Vorgabe von früher mit vier Fächern (#826): zuerst in den Einstellungen korrigieren
        if (count($model->subjects) > SchoolModel::MAX_SUBJECTS) {
            throw ValidationException::withMessages(['school_year_start' => 'In den Einstellungen sind vier Niveaufächer gewählt, zulässig sind höchstens drei. Bitte zuerst dort eines abwählen.']);
        }
        // Sek-Modell der Schule als Kopie (#124, M4): spätere Änderungen der Vorgabe wirken nicht auf diese Einschulung
        // Termine, die der Dialog nicht zeigt, aus den Standardwerten (#562); «+» lässt Eingaben vorgehen, auch leere
        $round = TransitionRound::query()->create($data + RegistrySettings::roundDefaults($data['school_year_start'])
            + $model->roundAttributes()
            + ['status' => RoundStatus::Draft->value, 'schedule_notes' => RoundSchedule::DEFAULT_NOTES]);

        return redirect()->route('verwaltung.runden.show', $round)->with('status', 'Einschulung angelegt.');
    }

    public function show(Request $request, TransitionRound $round, Assistant $assistant): Response
    {
        $user = $request->user();
        // Interne Hinweise je Termin (#573): nur mit dem Recht zum Bearbeiten, auch bei abgeschlossener Einschulung (1572)
        $withNotes = AccountRights::granted($user, 'transition_rounds.write');
        $notes = $withNotes ? RoundSchedule::notes($round) : [];
        $steps = $user instanceof User ? $assistant->steps($assistant->snapshot($round, $user)) : [];
        $next = collect($steps)->firstWhere('current', true);
        $sight = $user instanceof User ? HouseScope::sight($user, 'transition_rounds.read') : new HouseSight([]);

        return Inertia::render('verwaltung/runden/show', [
            'round' => $this->roundProps($round) + [
                'lock_version' => $round->lock_version,
                // für die Bestätigung beim Abschliessen (H2): Kinder ohne abgeschlossenes Formular, nur die Zahl
                'open_students_count' => StatisticsArchive::exists($round) ? null : $round->openStudentsCount($sight),
                'class_announcement_until' => ClassAnnouncement::endsOn($round),
                'running_signatures_count' => SignatureWorkflow::runningCount($round, $sight),
                'closed_at' => $round->closed_at?->toIso8601String(),
                // Terminplan nach Handreichung VSA (#66, U28) mit Hinweisen zur Reihenfolge (nicht blockierend)
                'schedule' => RoundSchedule::dates($round),
                'schedule_hints' => RoundSchedule::hints($round),
                // Termine in den Ferien oder am Wochenende (#329, U73), mit Bestätigung (#666)
                'schedule_checks' => RoundSchedule::checks($round),
                // Schritt im Ablauf je Termin (#665), wie unter «Überblick › Terminplan»
                'schedule_steps' => (object) ScheduleSteps::for($steps, $round),
                // Termine auf der öffentlichen Seite für Eltern (#724, U106), Stand auch vor der Freigabe
                'parent_dates' => [
                    'place' => $round->info_event_place,
                    'published_on' => $round->parent_dates_published_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
                    'dates' => ParentDates::of($round),
                ],
                ...($withNotes ? ['schedule_notes' => (object) $notes] : []),
            ],
            // Druckblatt der Terminliste (#574): wie unter «Überblick › Terminplan»
            'print_sheet' => ScheduleView::sheet($round) + ['entries' => ScheduleView::all($round, $withNotes), 'holidays' => ScheduleView::holidays($round)],
            // «Standardwerte einsetzen» in den Formularen (#562): Jahr dieser Einschulung
            'default_dates' => RegistrySettings::roundDefaults($round->school_year_start),
            ...($withNotes ? ['default_notes' => RoundSchedule::DEFAULT_NOTES] : []),
            // Abschluss in EduKSX-Ident steht noch aus (UT8, #510)
            'ident_closing_pending_since' => TransitionReporting::closingPendingSince($round),
            // in EduKSX-Ident abgeschlossen, hier noch offen: Zugänge von dort gelten nicht mehr
            'ident_closed_first' => TransitionReporting::closedInIdentOnly($round),
            'reopen_reasons' => RoundReopenReason::options(),
            // Löschvorschlag ohne Schullaufbahn (#363, Auflage 1251): nur Datum und Zahl, nur mit «Einschulungen verwalten»; fällig erst
            // bei abgeschlossener Einschulung
            'data_deletion' => RoundDataDeletion::offered() && AccountRights::granted($request->user(), 'transition_rounds.admin')
                ? [
                    'proposed_on' => RoundDataDeletion::proposedOn($round)->toDateString(),
                    'due' => RoundDataDeletion::due($round),
                    'count' => RoundDataDeletion::count($round),
                ]
                : null,
            // Planung vor dem Eröffnen (#571); Namen und Kontaktangaben nur mit transition_rounds.write
            'planning' => $this->planningProps($round, $user instanceof User ? $user : null, $withNotes),
            // Assistent (#110): «Nächster Schritt: …» (nur die Bezeichnung)
            'next_step' => $next['label'] ?? null,
            // Seite dieses Schritts (#619), wie im Ablauf
            'next_step_link' => $next['link'] ?? null,
            // Wahl des Schuljahrs im Seitenkopf (#619)
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->get()
                ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'name' => $r->name, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
        ]);
    }

    /** Angaben bearbeiten. Der Status ändert sich nur über die eigenen Aktionen (#510); nach dem Eröffnen ist das Schuljahr fest. */
    public function update(Request $request, TransitionRound $round): RedirectResponse
    {
        RoundLock::assertWritable($round, 'name');
        $data = $this->validated($request, $round);
        // Das Schuljahr bestimmt, bis wann der Zugang der abgebenden Schulen gilt (UT8)
        if ($round->status !== RoundStatus::Draft && $data['school_year_start'] !== $round->school_year_start) {
            throw ValidationException::withMessages(['school_year_start' => 'Nach dem Eröffnen lässt sich das Schuljahr nicht mehr ändern.']);
        }

        try {
            $round->assertLockVersion($request->input('lock_version'));
            $round->fill($data)->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }

        // zurück in denselben Reiter (?reiter=…)
        return back(fallback: route('verwaltung.runden.show', $round))->with('status', 'Einschulung gespeichert.');
    }

    /**
     * Übertritt eröffnen (KONZEPT-IDENT UT4, #510): nach Bestätigung; ab jetzt lassen sich Gemeinden und Klassenlehrpersonen einladen.
     * Ein Weg zurück auf «Vorbereitet» besteht nicht.
     */
    public function open(Request $request, TransitionRound $round): RedirectResponse
    {
        if ($round->status !== RoundStatus::Draft) {
            throw ValidationException::withMessages(['open' => 'Die Einschulung ist bereits eröffnet.']);
        }
        if ($round->accessEnded()) {
            throw ValidationException::withMessages(['open' => 'Das Schuljahr dieser Einschulung hat begonnen. Sie lässt sich nicht mehr eröffnen.']);
        }
        if (! $round->schoolYearOpenable()) {
            throw ValidationException::withMessages(['open' => 'Eröffnen lässt sich nur eine Einschulung, deren Schuljahr noch nicht begonnen hat und höchstens zwei Jahre voraus liegt. Bitte das Schuljahr prüfen.']);
        }
        $unconfirmed = PlanningChecklist::unconfirmed($round);
        if ($unconfirmed !== []) {
            throw ValidationException::withMessages(['open' => 'Eröffnen lässt sich die Einschulung erst, wenn die Planung bestätigt ist. Noch nicht bestätigt: '.implode(', ', $unconfirmed).'.']);
        }
        $this->changeStatus($request, $round, 'open', 'Bitte bestätigen Sie das Eröffnen.', 'round.opened', ['classes' => $round->classes()->count()]);

        return redirect()->route('verwaltung.runden.show', $round)
            ->with('status', 'Einschulung eröffnet. Sie können jetzt die Schulgemeinden und die Klassenlehrpersonen einladen.');
    }

    /** Abgeschlossene Einschulung für Korrekturen wieder öffnen (H2): nach Bestätigung; frühere Links bleiben ungültig. */
    public function reopen(Request $request, TransitionRound $round): RedirectResponse
    {
        if (! $round->isClosed()) {
            throw ValidationException::withMessages(['reopen' => 'Die Einschulung ist nicht abgeschlossen.']);
        }
        // fester Grund statt Freitext und selbsttätiges Schliessen nach 30 Tagen (Entscheid 24.12.2026)
        $data = $request->validate(['reason' => ['required', Rule::enum(RoundReopenReason::class)]], [
            'reason.required' => 'Bitte einen Grund wählen.', 'reason.enum' => 'Bitte einen Grund aus der Liste wählen.',
        ]);
        $this->changeStatus($request, $round, 'reopen', 'Bitte bestätigen Sie das Wiederöffnen.', 'round.reopened', ['reason' => $data['reason']]);

        return redirect()->route('verwaltung.runden.show', $round)
            ->with('status', $round->accessEnded()
                ? 'Einschulung für Korrekturen wieder geöffnet. Zugänge für Schulgemeinden, Lehrpersonen und Eltern gibt es nicht mehr.'
                : 'Einschulung für Korrekturen wieder geöffnet. Frühere Zugänge bleiben beendet; bei Bedarf Links einzeln neu senden oder Schulgemeinden neu einladen.');
    }

    /** @param  array<string, mixed>  $details */
    private function changeStatus(Request $request, TransitionRound $round, string $field, string $confirm, string $event, array $details = []): void
    {
        $request->validate([
            'confirm' => ['accepted'],
            'lock_version' => ['required', 'integer'],
        ], ['confirm.accepted' => $confirm]);

        try {
            $round->assertLockVersion($request->input('lock_version'));
            // Änderung und Eintrag gemeinsam oder gar nicht (Auflage 1508)
            DB::transaction(function () use ($round, $event, $details): void {
                $reopened = $round->isClosed();
                $round->forceFill(['status' => RoundStatus::Open->value, 'closed_at' => null] + ($reopened ? ['reopened_at' => now()] : []))->save();
                if (! $reopened) {
                    TransitionScopes::open($round);
                }
                SecurityLog::record($event, Organization::id(), ['round_id' => $round->id] + $details);
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages([$field => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
    }

    /** Nach dem Zurückspielen einer Sicherung: Stand geprüft, Zugänge gelten wieder (#510, Auflage 1516). */
    public function confirmRestored(Request $request, TransitionRound $round): RedirectResponse
    {
        $request->validate([
            'confirm' => ['accepted'],
            'lock_version' => ['required', 'integer'],
        ], ['confirm.accepted' => 'Bitte bestätigen Sie den Stand.']);
        try {
            $round->assertLockVersion($request->input('lock_version'));
            $problem = $round->isHeld() ? RestoreHold::identProblem($round) : null;
            if ($problem !== null) {
                throw ValidationException::withMessages(['restored' => $problem]);
            }
            $confirmed = RestoreHold::confirm($round);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['restored' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
        if (! $confirmed) {
            throw ValidationException::withMessages(['restored' => 'Die Einschulung ist nicht gesperrt.']);
        }

        return redirect()->route('verwaltung.runden.show', $round)->with('status', 'Stand bestätigt. Die Zugänge gelten wieder.');
    }

    /**
     * Einschulung abschliessen (H2, #21): nach Bestätigung mit der Anzahl offener Kinder; alle Links und Codes werden
     * ungültig, danach ist alles nur noch lesbar. Ab `closed_at` laufen die Löschfristen (#22).
     */
    public function close(Request $request, TransitionRound $round, RoundClosing $closing): RedirectResponse
    {
        if ($round->isClosed()) {
            throw ValidationException::withMessages(['close' => 'Die Einschulung ist bereits abgeschlossen.']);
        }
        // sonst führte «Wieder öffnen» an der Planung (#571) und an der Freigabe für EduKSX-Ident vorbei
        if ($round->status === RoundStatus::Draft) {
            throw ValidationException::withMessages(['close' => 'Eine vorbereitete Einschulung lässt sich nicht abschliessen. Bitte zuerst eröffnen.']);
        }
        $request->validate([
            'confirm' => ['accepted'],
            'lock_version' => ['required', 'integer'],
        ], ['confirm.accepted' => 'Bitte bestätigen Sie den Abschluss.']);

        try {
            $round->assertLockVersion($request->input('lock_version'));
            $closing->close($round);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['close' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }

        // von «Abschluss und Datenübernahme» (#645) dorthin zurück
        $back = $request->boolean('from_transfer') ? redirect()->route('verwaltung.abschluss', ['einschulung' => $round->id]) : redirect()->route('verwaltung.runden.show', $round);

        return $back->with('status', 'Einschulung abgeschlossen. Alle Links der Klassenlehrpersonen sind ungültig, laufende digitale Unterschriften zurückgezogen.');
    }

    /** Erinnerung an alle Klassen mit offenen Formularen (G2, #20); höchstens einmal am Tag je Lehrperson. */
    public function remind(TransitionRound $round, Reminders $reminders): RedirectResponse
    {
        if (! $round->isAccessible()) {
            throw ValidationException::withMessages(['reminder' => 'Erinnerungen gehen nur bei offener Einschulung.']);
        }
        $sent = $reminders->sendNow($round);

        return back()->with('status', $sent > 0
            ? 'Erinnerung an '.Quantity::of($sent, 'Lehrperson', 'Lehrpersonen').' versendet.'
            : 'Keine Erinnerung versendet: keine offenen Formulare, kein gültiger Link, Frist abgelaufen oder heute schon erinnert.');
    }

    /** Sofort an fehlende Unterschriften der Eltern erinnern (#326, U69): nur bis «Unterschriften der Eltern bis», nur nach der Vorschau (#758). */
    public function remindSignatures(Request $request, TransitionRound $round, Reminders $reminders): RedirectResponse
    {
        $data = $request->validate(['expected' => ['required', 'string', 'size:64']], ['expected.*' => 'Bitte zuerst die Vorschau öffnen.']);
        try {
            $sent = $reminders->sendSignaturesExpected($round, (string) $data['expected']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reminder' => $e->getMessage()]);
        }

        return back()->with('status', match ($sent) {
            0 => 'Keine Erinnerung versendet.',
            1 => 'Erinnerung an fehlende Unterschriften an 1 Lehrperson versendet.',
            default => 'Erinnerung an fehlende Unterschriften an '.$sent.' Lehrpersonen versendet.',
        });
    }

    /** Vorschau dazu (#758, Auflage 2000): Empfängerinnen und Empfänger, Ausgelassene mit Grund, Text der E-Mail; erst beim Öffnen geladen. */
    public function signatureReminderPreview(TransitionRound $round, Reminders $reminders): JsonResponse
    {
        return response()->json($reminders->signaturePreview($round))->header('Cache-Control', 'no-store, private');
    }

    /**
     * Liste «Planung bestätigen» (#571). Ohne `$withNames` nur der Stand, ohne Namen, Kontaktangaben und Konten.
     *
     * @return array<string, mixed>
     */
    private function planningProps(TransitionRound $round, ?User $user, bool $withNames): array
    {
        $editable = $withNames && ! $round->isClosed() && ! $round->accessEnded();
        $points = array_map(fn (array $point): array => [
            'key' => $point['key'],
            'label' => $point['label'],
            'state' => $point['state'],
            'missing' => $point['missing'],
            'simulated' => $point['simulated'],
            'confirmed_on' => $point['confirmation']?->confirmed_at->copy()->setTimezone('Europe/Zurich')->toDateString(),
        ] + ($withNames ? ['confirmed_by' => $point['confirmation']?->confirmedBy?->name, 'fingerprint' => $point['fingerprint']] : []),
            array_values(PlanningChecklist::evaluate($round)));
        $model = SchoolModel::fromRound($round);
        $props = [
            'points' => $points,
            'editable' => $editable,
            'model' => ['divisions' => $round->divisions, 'subjects' => $model->subjectValues(), 'levels' => $round->levels],
        ];
        if (! $withNames) {
            return $props;
        }
        $contacts = [];
        foreach (PlanningChecklist::CONTACTS as $point => $role) {
            $contact = PlanningChecklist::contact($round, $role);
            // Konto weg oder gesperrt: auch Funktion und Telefon nicht mehr ausgeben, sie gehören zur Person
            $contacts[$point] = [
                'contact_id' => $contact?->id,
                'name' => $contact?->name,
                'email' => $contact?->email,
                'function' => $contact === null ? null : $round->getAttribute($role.'_contact_function'),
                'phone' => $contact === null ? null : $round->getAttribute($role.'_contact_phone'),
            ];
        }
        $candidates = $editable ? PlanningChecklist::candidates()->get() : collect();
        // Vorschlag für die Technik: eine Person mit Administration
        $suggestion = $candidates->first(fn (User $u): bool => AccountRights::has($u, 'users.manage'))?->id;

        return $props + [
            'contacts' => $contacts,
            'candidates' => $candidates->map(fn (User $u): array => ['value' => $u->id, 'label' => $u->name.' ('.$u->email.')'])->values()->all(),
            'technology_suggestion' => $suggestion,
            'choices' => [
                'divisions' => SchoolModel::DIVISION_CHOICES,
                'subjects' => array_map(fn (LevelSubject $s): array => ['value' => $s->value, 'label' => $s->label()], LevelSubject::cases()),
                'levels' => SchoolModel::LEVEL_CHOICES,
            ],
            'mail' => [
                'simulation' => PlanningChecklist::simulationAllowed(),
                'locked' => MailConnections::locked(),
                'can_configure' => AccountRights::has($user, 'settings.write'),
            ],
        ];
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
        // sonst löschte der Lösch-Job eingelesene Kinder schon in der nächsten Nacht (Auflage 1628)
        if ($year !== $round?->school_year_start && ! now()->lt(RetentionDates::personalDue(new TransitionRound(['school_year_start' => $year])))) {
            throw ValidationException::withMessages(['school_year_start' => 'Die Löschfrist dieses Schuljahrs ist schon abgelaufen. Bitte das Schuljahr prüfen.']);
        }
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
            'status_label' => $round->statusLabel(),
            // Zugang der Gemeinden, Klassenlehrpersonen und Eltern (UT8, #510): bis zum Beginn des Sek-Schuljahres
            'access_ends_on' => $round->accessEndsAt()->toDateString(),
            'access_ended' => $round->accessEnded(),
            'reopened' => $round->isReopened(),
            // gesperrt nach dem Zurückspielen einer Sicherung (Auflage 1516)
            'held_since' => $round->isHeld() ? $round->restored_at?->toDateString() : null,
            'held_backup_at' => $round->isHeld() && $round->restored_backup_at !== null ? $round->restored_backup_at->copy()->setTimezone('Europe/Zurich')->format('d.m.Y, H:i').' Uhr' : null,
            // Zugang für andere endet mit dem früheren der beiden Daten
            'last_access_on' => $round->lastAccessOn()->toDateString(),
            'reopening_ends_on' => $round->isReopened() ? $round->reopeningEndsOn()->toDateString() : null,
        ];
    }
}
