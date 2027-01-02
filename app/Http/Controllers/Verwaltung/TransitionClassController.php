<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\AccessLink;
use App\Models\DeliveredStudent;
use App\Models\EscolaTransfer;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Signature\Attendance;
use App\Signature\OnsiteSignatures;
use App\Signature\PaperConfirmation;
use App\Signature\SignatureWorkflow;
use App\Signature\SignedOriginals;
use App\Support\Features;
use App\Support\Organization;
use App\Support\Quantity;
use App\Transition\Access\ClassAccesses;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Deadline;
use App\Transition\ExitOutcome;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\DocumentPath;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormReopener;
use App\Transition\Form\FormReviewQueue;
use App\Transition\Form\FormReviewService;
use App\Transition\Form\FormsV8;
use App\Transition\Form\FormView;
use App\Transition\Form\Output;
use App\Transition\Form\ReviewState;
use App\Transition\GuardianAuthority;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Manual\ClassStudents;
use App\Transition\NameKey;
use App\Transition\Parents\ChildAddress;
use App\Transition\Parents\ContactProtection;
use App\Transition\Process\BoardCases;
use App\Transition\Process\BoardDecisionService;
use App\Transition\Process\ConversationMode;
use App\Transition\Process\EffectivePlacement;
use App\Transition\Process\ExitOutcomes;
use App\Transition\Process\NotEnteringService;
use App\Transition\Process\PlacementWishes;
use App\Transition\Process\StudentStage;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;
use App\Transition\Process\WishReason;
use App\Transition\Process\WorkState;
use App\Transition\ReadLog;
use App\Transition\Reminders;
use App\Transition\ReopenReason;
use App\Transition\RoundLock;
use App\Transition\Scan\PaperScans;
use App\Transition\SchoolModel;
use App\Transition\SocialSecurityNumbers;
use App\Transition\SpecialNeeds\GuestSpecialNeeds;
use App\Transition\StudentView;
use App\Transition\SubjectAccess\SubjectAccessReport;
use Closure;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Verwaltung Sek: Klassen einer Einschulung mit Einladungen und Stand (Stories C1, C3, G1), Kind im Detail nach Kategorie
 * (StudentView), Bestätigung der unterschriebenen Rückseite (Auflage 37). Etappe 2 (#18–#21): E-Mail-Adresse der
 * Klassenlehrperson ändern (C3), Formular wieder öffnen (D4), Erinnerung (G2), Frist der Klasse verlängern (H1).
 * Abgeschlossene Einschulung: nur lesen (H2). Rechte nach config/eduksx.php.
 */
class TransitionClassController extends Controller
{
    private const EMAIL_TAKEN = 'Diese Adresse gehört in dieser Einschulung schon zu einer anderen Lehrperson.';

    /** Absage für Kinder «nicht eintretend» (#67, U31). */
    public const NOT_ENTERING = 'Das Kind tritt nicht in die Sekundarschule ein. Das Formular lässt sich nicht mehr bearbeiten.';

    public function index(Request $request, TransitionRound $round): Response
    {
        // Adresse und Notiz der Primar (#180) nur mit dem Recht für die Zugänge, nicht mit placement_decisions.read allein (Auflagen 506, 1721)
        $withAccess = AccountRights::granted($this->user($request), 'invitations.write');
        $sight = HouseScope::sight($this->user($request), 'placement_decisions.read');
        $classes = $sight->classes($round->classes())->with(['school.municipality', 'teachers', 'students' => fn ($q) => $sight->students($q), 'students.form', 'students.placementDecisions'])
            ->orderBy('name')->get();
        $classes->each(fn (TransitionClass $class) => $class->setRelation('round', $round));
        $teachers = ClassAccesses::rows($round, $classes, $withAccess);

        return Inertia::render('verwaltung/runden/klassen', [
            'round' => self::roundProps($round),
            'rounds' => self::rounds(),
            'classes' => $classes->map(fn (TransitionClass $class): array => [
                'id' => $class->id,
                'name' => $class->name,
                // Frist der Klasse (H1): ZE1 oder Verlängerung
                'due_on' => Deadline::forClass($class)->toDateString(),
                'deadline_extended_until' => $class->deadline_extended_until?->toDateString(),
                'school_id' => $class->sending_school_id,
                'school' => $class->school->name,
                'municipality_id' => $class->sending_municipality_id,
                'municipality' => $class->school->municipality->name,
                // ohne Kinder «nicht eintretend» (#67), diese als eigene Zahl
                'students' => $class->students->whereNull('not_entering_at')->count(),
                'submitted' => $class->students->filter(fn (TransitionStudent $s): bool => $s->not_entering_at === null && $s->form?->submitted_at !== null)->count(),
                'not_entering' => $class->students->whereNotNull('not_entering_at')->count(),
                'state' => WorkState::ofClass($class)->value,
                'teachers' => $teachers[$class->id] ?? [],
            ])->values()->all(),
        ]);
    }

    /** @return array{id: string, name: string, status: string, accessible: bool, reopened: bool, held: bool, submission_due_on: string, links_valid_until_on: string} */
    public static function roundProps(TransitionRound $round): array
    {
        return [
            'id' => $round->id, 'name' => $round->name, 'status' => $round->status->value,
            // Links gehen nur bei zugänglicher Einschulung hinaus (InvitationService::issue)
            'accessible' => $round->isAccessible(), 'reopened' => $round->isReopened(), 'held' => $round->isHeld(),
            'submission_due_on' => $round->submission_due_on->toDateString(),
            'links_valid_until_on' => $round->links_valid_until_on->toDateString(),
        ];
    }

    /** @return list<array{id: string, school_year: string}> Wahl des Schuljahrs im Seitenkopf */
    public static function rounds(): array
    {
        return array_values(TransitionRound::query()->orderByDesc('school_year_start')->get()
            ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')])->all());
    }

    public function show(Request $request, TransitionClass $class): Response
    {
        $user = $this->user($request);
        $sight = HouseScope::sight($user, 'placement_decisions.read');
        $students = $sight->students($class->students())->with(['form', 'placementDecisions', 'signatureRequests.signees', 'guardians',
            // Unterschrift vor Ort (#201): nur Stand, ohne Bild und Name
            'onsiteSignatures' => fn ($query) => $query->select(OnsiteSignatures::LIST_COLUMNS)])->orderBy('family_name')->orderBy('given_name')->get();
        // Ergebnis (Elternerklärung, ZE2) nur mit read_sensitive, sonst nur offen / in Arbeit / abgeschlossen
        $withResult = AccountRights::granted($this->user($request), 'placement_decisions.read_sensitive');
        // Zusatzformular (Z7, #202, Auflage 632): schon «erforderlich» ist K4 – Stand der Rückseite nur mit dem Recht dafür
        $withSpecialNeeds = AccountRights::granted($this->user($request), 'transition_students.read_special_needs');
        // je Kind: Was nur aus der Funktion Schulleitung kommt, gilt nur für ihr Schulhaus (#439 R5)
        $results = HouseScope::sight($user, 'placement_decisions.read_sensitive')->only($students);
        $needs = HouseScope::sight($user, 'transition_students.read_special_needs')->only($students);
        if ($withResult) {
            ReadLog::placementDecisions('list', array_keys($results), $class->transition_round_id);
        }

        $round = $class->round;
        $class->load(['teachers', 'school.municipality']);
        $passed = Deadline::passed(Deadline::forClass($class));
        // E-Mail-Adressen und Zugänge nur mit dem Recht für die Zugänge (Auflage 1721)
        $withAccess = AccountRights::granted($this->user($request), 'invitations.write');

        return Inertia::render('verwaltung/klassen/show', [
            'class' => ['id' => $class->id, 'name' => $class->name, 'school' => $class->school->name, 'round_id' => $class->transition_round_id,
                'municipality' => $class->school->municipality->name, 'municipality_id' => $class->sending_municipality_id,
                'due_on' => Deadline::forClass($class)->toDateString(), 'deadline_extended_until' => $class->deadline_extended_until?->toDateString(),
                'assign_blocked' => ClassStudents::blocked($class)],
            'round' => self::roundProps($round),
            'rounds' => self::rounds(),
            'teacher_names' => $class->teachers->map(fn (TransitionTeacher $t): string => ClassAccesses::name($t))->values()->all(),
            'teachers' => $withAccess ? (ClassAccesses::rows($round, collect([$class]), true)[$class->id] ?? []) : null,
            // «Klasse wechseln»: dieselben Angaben wie in der Übersicht, ohne Zahlen
            'classes' => $sight->classes($round->classes())->with('school.municipality')->get()
                ->sortBy(fn (TransitionClass $c): string => NameKey::normalize($c->school->municipality->name.' '.$c->school->name.' '.$c->name), SORT_NATURAL)
                ->map(fn (TransitionClass $c): array => ['id' => $c->id, 'name' => $c->name, 'school' => $c->school->name, 'municipality' => $c->school->municipality->name])->values()->all(),
            'supplement_page' => GuestSpecialNeeds::visible($user, $class),
            // ohne Rückseite in der Einschulung (#124, M6, Entscheid B) keine Spalte «Rückseite auf Papier»; ohne Recht für
            // die Rückseite ebenso (Z7, #202, Auflage 632: die Spalte verriete, für wen sie erforderlich ist)
            'special_needs_page' => $class->round->special_needs_page && $withSpecialNeeds,
            // Spalte «Zuteilung» (massgebende Abteilung mit Quelle, #66) nur mit read_sensitive
            'with_placement' => $withResult,
            'students' => $students->map(function (TransitionStudent $student) use ($withResult, $withSpecialNeeds, $results, $needs, $class, $passed): array {
                $withResult = $withResult && isset($results[$student->id]);
                $student->setRelation('transitionClass', $class);
                $withSpecialNeeds = $withSpecialNeeds && isset($needs[$student->id]) && HandoverConsent::allows($student);
                // Stand nach U30 (#66): ohne read_sensitive neutral, auch kein «Rekurs hängig» (Auflage 196)
                $stage = StudentStage::of($student, $withResult);

                return [
                    'id' => $student->id,
                    'name' => $student->family_name.', '.$student->given_name,
                    'status' => $stage->value,
                    'status_label' => $stage->label(),
                    'state' => WorkState::ofStudent($student, $passed)->value,
                    // ohne Ergebnis und erst nach dem Abschluss: Entwürfe der Lehrperson bleiben verborgen (Auflage 1723)
                    'placement_recorded' => $student->form?->submitted_at !== null && $student->placementDecisions->contains('stage', 1),
                    'placement' => $withResult ? EffectivePlacement::of($student)?->label() : null,
                    'paper_confirmed' => $withSpecialNeeds && $student->form?->paper_signature_confirmed_at !== null,
                    // Stand der digitalen Unterschrift je Dokument (#16), ohne Inhalte; Rückseite nur mit Recht (Z7)
                    'signatures' => array_values(array_map(fn (array $s): array => [
                        'label' => $s['label'],
                        'status' => $s['status'],
                        'status_label' => $s['status_label'],
                    ], self::signatureSummary($student, $withSpecialNeeds, $withResult))),
                ];
            })->values()->all(),
        ]);
    }

    /**
     * E-Mail-Adresse der Klassenlehrperson ändern (C3, #18): alte Links ungültig, bei offener Einschulung neuer Link je
     * Klasse an die neue Adresse. Recht transition_rounds.admin (#85, Auflage 137); neue Adresse nur aus erlaubten
     * Domains; Mitteilung ohne Link an die bisherige Adresse und die Verwaltung.
     */
    public function changeEmail(Request $request, TransitionTeacher $teacher, InvitationService $invitations): RedirectResponse
    {
        $round = $teacher->round;
        RoundLock::assertWritable($round, 'email');
        $request->merge(['email' => trim((string) $request->input('email'))]);
        $data = $request->validate([
            'email' => [
                'required', 'string', 'email', 'max:254',
                // eindeutig je Einschulung (gleiche Normalisierung wie im Modell)
                function (string $attribute, mixed $value, Closure $fail) use ($teacher): void {
                    $normalized = TransitionTeacher::normalizeEmail((string) $value);
                    if ($normalized === $teacher->email_normalized) {
                        $fail('Das ist bereits die Adresse dieser Lehrperson.');
                    } elseif (TransitionTeacher::query()->where('transition_round_id', $teacher->transition_round_id)
                        ->where('email_normalized', $normalized)->whereKeyNot($teacher->id)->exists()) {
                        $fail(self::EMAIL_TAKEN);
                    } elseif (! TeacherEmailDomains::allows($teacher, (string) $value)) {
                        $allowed = TeacherEmailDomains::for($teacher);
                        $fail($allowed === []
                            ? 'Für Klassenlehrpersonen ist noch keine Domain freigegeben. Bitte die Administration informieren.'
                            : 'Diese Domain ist für Klassenlehrpersonen nicht erlaubt. Erlaubt: '.implode(', ', $allowed).'.');
                    }
                },
            ],
        ]);
        try {
            $sent = $invitations->changeEmail($teacher, (string) $data['email'], $this->user($request));
        } catch (UniqueConstraintViolationException) {
            // gleichzeitige Änderung auf dieselbe Adresse (#90): verständliche Meldung statt Fehler 500
            throw ValidationException::withMessages(['email' => self::EMAIL_TAKEN]);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['email' => 'Die Lehrperson wurde gerade geändert. Bitte die Seite neu laden und erneut versuchen.']);
        } catch (InvalidArgumentException) {
            // Ändern und neue Links gehören zusammen: Geht ein Link nicht hinaus, ist auch die Adresse unverändert
            throw ValidationException::withMessages(['email' => 'Es wurde nichts geändert. Bitte die Seite neu laden und erneut versuchen.']);
        }

        return back()->with('status', $sent > 0
            ? 'Adresse geändert. Frühere Links gelten nicht mehr; ein neuer Link ging an '.$teacher->email.'.'
            : 'Adresse geändert. Frühere Links gelten nicht mehr.'.match (true) {
                $teacher->round->isHeld() => ' Neue Links bitte nach dem Bestätigen des Standes senden.',
                $teacher->round->isAccessible() && $invitations->roundExpiry($teacher->round)->isPast() => ' Für neue Links zuerst «Zugänge gültig bis» im Terminplan anpassen.',
                default => '',
            });
    }

    /** Frist einer Klasse verlängern oder zurücksetzen (H1, #21). Recht transition_rounds.write. */
    public function extendDeadline(Request $request, TransitionClass $class): RedirectResponse
    {
        $round = $class->round;
        RoundLock::assertWritable($round, 'deadline_extended_until');
        $data = $request->validate([
            'deadline_extended_until' => [
                'nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'after:'.$round->submission_due_on->toDateString(),
                'before_or_equal:'.$round->links_valid_until_on->toDateString(),
            ],
        ], [
            'deadline_extended_until.after_or_equal' => 'Die neue Frist liegt frühestens heute.',
            'deadline_extended_until.after' => 'Die neue Frist liegt nach der Frist ZE1 der Einschulung ('.$round->submission_due_on->format('d.m.Y').').',
            'deadline_extended_until.before_or_equal' => 'Die Links gelten nur bis '.$round->links_valid_until_on->format('d.m.Y').'. Bitte zuerst die Einschulung anpassen.',
        ]);
        $until = $data['deadline_extended_until'] ?? null;
        $class->forceFill(['deadline_extended_until' => $until])->save();
        SecurityLog::record('class.deadline_changed', Organization::id(), ['class_id' => $class->id, 'until' => $until]);

        return back()->with('status', $until !== null
            ? 'Frist der Klasse '.$class->name.' bis '.Carbon::parse($until)->format('d.m.Y').' verlängert.'
            : 'Die Klasse '.$class->name.' hat wieder die Frist der Einschulung.');
    }

    /** Erinnerung sofort senden (G2, #20): nur bei offenen Formularen, höchstens einmal am Tag je Lehrperson. */
    public function remind(TransitionClass $class, Reminders $reminders): RedirectResponse
    {
        $round = $class->round;
        if (! $round->isAccessible()) {
            throw ValidationException::withMessages(['reminder' => 'Erinnerungen gehen nur bei offener Einschulung.']);
        }
        $sent = $reminders->sendNow($round, $class);

        return back()->with('status', $sent > 0
            ? 'Erinnerung an '.Quantity::of($sent, 'Lehrperson', 'Lehrpersonen').' der Klasse '.$class->name.' versendet.'
            : 'Keine Erinnerung versendet: keine offenen Formulare, kein gültiger Link, Frist abgelaufen oder heute schon erinnert.');
    }

    /**
     * Abgeschlossenes Formular wieder öffnen (D4, #19): mit Grund aus fester Auswahl (#86, Auflage 139), protokolliert.
     * Recht transition_rounds.write.
     * Digitale Unterschriften des Kindes (#16) werden vorher zurückgezogen bzw. ersetzt, damit nach dem erneuten
     * Abschluss neu gesendet werden kann; nach Escola übertragene Dokumente bleiben dort unverändert (Hinweis).
     */
    public function reopen(Request $request, TransitionStudent $student, FormReopener $reopener): RedirectResponse
    {
        RoundLock::assertWritable($student->round, 'reason');
        $data = $request->validate([
            'reason' => ['required', 'string', Rule::enum(ReopenReason::class)],
            // unterschriebene Blätter löschen statt als «Ersetzt» behalten: falsche Person darauf (#833, Auflage 2438)
            'discard_sheets' => ['sometimes', 'boolean'],
        ], [
            'reason.required' => 'Bitte einen Grund auswählen.',
            'reason.enum' => 'Bitte einen Grund aus der Liste auswählen.',
        ]);
        // Sperren und Ersetzen der Unterschriften gemeinsam mit der Rückfrage des Prüfstands (#113, Auflage 241)
        $superseded = $reopener->reopen($student, ReopenReason::from((string) $data['reason']), $this->user($request), keepSheets: ! $request->boolean('discard_sheets'));
        $message = 'Formular wieder geöffnet. Die Klassenlehrperson kann es über ihren Link wieder bearbeiten.';
        if ($superseded['superseded'] > 0) {
            $message .= ' Die bisherigen digitalen Unterschriften gelten nicht mehr; nach dem erneuten Abschluss wird neu zur Unterschrift gesendet.';
        }
        if ($superseded['transferred'] > 0) {
            $message .= ' Achtung: Ein unterschriebenes Dokument ist bereits im Escola-Dossier. Es bleibt dort unverändert; bitte nach der neuen Unterschrift ersetzen.';
        }
        if (Deadline::studentLocked($student->refresh())) {
            $message .= ' Achtung: Die Frist ist abgelaufen. Bitte die Frist der Klasse verlängern.';
        }

        return back()->with('status', $message);
    }

    public function invite(Request $request, TransitionClass $class, InvitationService $invitations): RedirectResponse
    {
        $data = $request->validate(['teacher_id' => ['required', 'uuid']]);
        $teacher = TransitionTeacher::query()->findOrFail((string) $data['teacher_id']);
        try {
            $invitations->issue($class, $teacher);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['teacher_id' => $e->getMessage()]);
        }

        return back()->with('status', 'Einladung an '.$teacher->email.' versendet. Ein früherer Link gilt nicht mehr.');
    }

    public function revoke(AccessLink $link, InvitationService $invitations): RedirectResponse
    {
        RoundLock::assertWritable($link->transitionClass->round, 'link');
        $invitations->revoke($link);

        return back()->with('status', 'Link widerrufen. Bereits erfasste Angaben bleiben erhalten.');
    }

    public function unlock(AccessLink $link, InvitationService $invitations): RedirectResponse
    {
        RoundLock::assertWritable($link->transitionClass->round, 'link');
        $invitations->unlock($link);

        return back()->with('status', 'Zugang entsperrt.');
    }

    public function student(Request $request, TransitionStudent $student, NotEnteringService $notEntering): Response
    {
        $user = $this->user($request);
        $student->load(['round', 'form', 'placementDecisions', 'signatureRequests.signees', 'guardians',
            'onsiteSignatures' => fn ($query) => $query->select(OnsiteSignatures::LIST_COLUMNS)]);
        $sensitive = HouseScope::granted($user, $student, 'placement_decisions.read_sensitive');
        // Abteilung und Elternerklärung aus ZE1/ZE2 (#747): auch das Sekretariat; alles andere zur Zuteilung hängt an $sensitive
        $formSensitive = HouseScope::granted($user, $student, 'placement_decisions.read_form_sensitive');
        // Zusatzformular (Z7, #202, Auflage 632): Stand der Rückseite (auch ob sie erforderlich ist) nur mit dem Recht dafür
        $specialNeeds = HandoverConsent::specialNeeds($student) && HouseScope::granted($user, $student, 'transition_students.read_special_needs');
        $schoolForm = SchoolModel::schoolFormFor($student);
        $schoolFields = SchoolModel::schoolFieldsFor($student->round);
        $formsV8 = SchoolModel::v8For($student);
        $stage = StudentStage::of($student, $sensitive);
        $decisions = null;
        // ohne Klasse (#159 Teil B): Frist der Einschulung
        $deadline = ($sensitive && $student->form?->submitted_at !== null) || $student->transitionClass === null
            ? Deadline::forStudent($student)
            : Deadline::forClass($student->transitionClass);
        // Zuteilung und Elternerklärung erst nach dem Abschluss durch die Klassenlehrperson
        // bei «nicht eintretend» gibt es nichts mehr zu prüfen: dann nur mit read_sensitive (#747)
        if (($sensitive || ($formSensitive && $student->not_entering_at === null)) && $student->form?->submitted_at !== null) {
            ReadLog::placementDecisions('detail', [$student->id], $student->transition_round_id);
            $decisions = $student->placementDecisions->whereIn('stage', [1, 2])->sortBy('stage')->map(fn (PlacementDecision $d): array => [
                'stage' => $d->stage,
                'division' => $d->division,
                // Anforderungsstufen (#124) als Kurztext, z. B. «Mathematik II, Englisch I»; leer ohne Niveaus
                'levels' => SchoolModel::describe($d->levels),
                'parent_consent' => $d->parent_consent,
                'conversation_held_on' => $d->conversation_held_on?->toDateString(),
                // wer am Gespräch war (#831, Auflage 2244): nur read_sensitive, im Leseprotokoll oben
                'present' => $sensitive ? self::presentLabels($student, $d) : [],
                'talk_waived' => $d->conversation_mode === ConversationMode::Waived->value,
                'by_correspondence' => $d->conversation_mode === ConversationMode::Correspondence->value,
                // «Papier liegt vor» über Papier zuordnen (Entscheid 11.12.2026)
                'paper_received_on' => $d->signed_form_received_on?->toDateString(),
                // Aktennotiz zum Zweitgespräch (#325, Auflage 1234): nur read_sensitive, im Leseprotokoll oben
                'file_note' => $sensitive && $d->stage === 2 && HandoverConsent::allows($student) ? $d->file_note : null,
            ])->values()->all();
        }
        $view = StudentView::forUser($user, $student);

        return Inertia::render('verwaltung/kinder/show', [
            'student' => $view,
            // «Kontaktangaben geschützt» (#841): nur mit Personalien
            'contact_protected' => isset($view['personal']) ? $student->contact_protected_at !== null : null,
            // vermutlich gleiche Adresse mit Tippfehler (#874): Der Elternzugang zeigt dann nichts, die Verwaltung prüft
            // bei Schutz verriete der Name, wer beim Kind wohnt (#999, Auflage 2520)
            'similar_addresses' => ! isset($view['personal']) || StudentView::contactsHidden($user, $student) ? [] : $student->guardians->filter(fn (TransitionGuardian $g): bool => ChildAddress::similar($g, $student))
                ->map(fn (TransitionGuardian $g): string => trim($g->first_name.' '.$g->last_name))->values()->all(),
            // AHV-Nummer erfassen, korrigieren, löschen (RS11): nur mit Schreibrecht; Hinweise nur mit Leserecht
            'social_security_number' => SocialSecurityNumberController::props($user, $student, isset($view['social_security_number'])),
            'status' => $stage->value,
            'status_label' => $stage->label(),
            'decisions' => $decisions,
            // die PDF nach VSA enthalten die Bemerkungen zum Gespräch: nur mit read_sensitive (#747); V8 gibt es auch ohne sie (Auflage 2197)
            'decision_pdfs' => $sensitive || $formsV8,
            'forms_v8' => $formsV8,
            // massgebende Zuteilung samt Schulpflege und Rekurs sichtbar? Sonst sagt die Seite, dass sie abweichen kann (#747)
            'effective_visible' => $sensitive,
            'preliminary_talk_on' => $decisions !== null ? $student->form->preliminary_talk_on?->toDateString() : null,
            // Prozess nach VSA (#66): nur mit read_sensitive nach dem Abschluss (Leseprotokoll oben)
            'board' => $sensitive && $decisions !== null && $stage->needsBoard() ? $this->boardProps($student, $this->user($request)) : null,
            'placement' => $sensitive && $decisions !== null ? EffectivePlacement::of($student)?->label() : null,
            // nur auf dem Formular der Sekundarschule (#124, M6, Auflage 328)
            'gymnasium' => $decisions !== null && $schoolFields ? (bool) $student->form->is_registered_gymnasium : null,
            'private_school' => $decisions !== null && $schoolFields ? (bool) $student->form->is_registered_private_school : null,
            'sport_school' => $decisions !== null && $schoolFields ? (bool) $student->form->is_registered_sport_school : null,
            'has_attachments' => $decisions !== null && $formsV8 && HandoverConsent::allows($student) ? (bool) $student->form->has_attachments : null,
            // Resultat nach dem Abschluss (#324, U65, Auflage 1233): Wert nur mit transition_rounds.write oder read_sensitive
            'exit_outcome' => ExitOutcomes::props($user, $student),
            'exit_outcomes' => ExitOutcome::options(),
            'school_form' => $schoolForm,
            // Rückseite K4 der Einschulung (#124, M6, Entscheid B), nur wenn für das Kind erforderlich und nur mit dem Recht
            // für die Rückseite (Z7, #202, Auflage 632)
            'special_needs_page' => $specialNeeds,
            'special_needs_completed' => $specialNeeds && $student->form?->special_needs_completed_at !== null,
            'paper_confirmed' => $specialNeeds && $student->form?->paper_signature_confirmed_at !== null,
            // Formular auf Papier unterschrieben (Papier zuordnen, Entscheid 11.12.2026)
            'form_paper_confirmed_on' => $student->form?->form_paper_confirmed_at?->toDateString(),
            'personal_data_confirmed_on' => $student->personal_data_confirmed_at?->toDateString(),
            // Scans unterschriebener Blätter (#231): nur Dokumente, die die Person ansehen darf
            'scans' => PaperScans::forStudent($user, $student),
            // unterschriebene Blätter im Original, geltend und ersetzt (#833)
            'signed_originals' => $originals = SignedOriginals::forStudent($user, $student),
            // Das Original kann Adresse und Kontakte von vor dem Schutz zeigen (Auflage 2439)
            'signed_originals_protected' => $originals !== [] && isset($view['personal']) && ContactProtection::applies($student),
            'submitted' => $student->form?->submitted_at !== null,
            // Digitale Unterschrift (#16): Stand je Dokument ohne Adressen; Download nach Recht
            'signatures' => self::signatureSummary($student, $specialNeeds, $sensitive),
            'signature_downloads' => [
                // die signierten Blätter zeigen die Kontaktangaben (#999, Auflage 2520)
                'form' => $sensitive && ! StudentView::contactsHidden($user, $student),
                'ze2' => $sensitive && ! StudentView::contactsHidden($user, $student),
                'special_needs' => $specialNeeds,
            ],
            // Zurückziehen, erneut senden, Papier bestätigen je Dokument (Z7, #202, Auflage 650): Rückseite auch mit
            // signature_requests.write_special_needs, nur wenn sie für das Kind erforderlich ist und das Recht dafür besteht
            'signature_control' => [
                'form' => SignatureController::showsControl($user, SignatureRequest::KIND_FORM),
                'ze2' => SignatureController::showsControl($user, SignatureRequest::KIND_SECOND_DECISION),
                'special_needs' => $specialNeeds && SignatureController::showsControl($user, SignatureRequest::KIND_SPECIAL_NEEDS),
            ],
            'reopened_at' => $student->form?->reopened_at?->toIso8601String(),
            // Grund nur mit read_sensitive: «Elternentscheid geändert» verrät die Elternerklärung (Auflagen 14, 26, 171)
            'reopen_reason' => $sensitive ? ReopenReason::tryFrom((string) $student->form?->reopen_reason_category)?->label() : null,
            'reopen_reasons' => ReopenReason::options(),
            // Prüfstand der Sek-Verwaltung (#113, E4): berechnet; setzen mit transition_rounds.write
            'review' => [
                'state' => ReviewState::of($student->form)->value,
                'state_label' => ReviewState::of($student->form)->label(),
                'reviewed_at' => ReviewState::of($student->form) === ReviewState::Reviewed ? $student->form?->reviewed_at?->toIso8601String() : null,
                'version' => FormReviewService::version($student),
                // Zuteilung und Elternerklärung sichtbar? Sonst bestätigt «geprüft» nur Personalien und Vollständigkeit (Auflage 1907)
                'decisions_visible' => $formSensitive,
            ],
            'review_queue' => self::reviewQueue($request, $user, $student),
            'authorities' => GuardianAuthority::options(),
            'round_closed' => $student->round->isClosed(),
            // Frist je Kind verrät die Elternerklärung (ZE2 bei Uneinigkeit): nur mit read_sensitive nach Abschluss,
            // sonst die Frist der Klasse (Auflagen 14, 26)
            'due_on' => $deadline->toDateString(),
            // abgeschlossene Formulare sind nicht mehr fällig
            'deadline_passed' => $student->form?->submitted_at === null && Deadline::passed($deadline),
            'round_id' => $student->transition_round_id,
            'school_year' => $student->round->schoolYearLabel(),
            'class_id' => $student->transition_class_id,
            // «nicht eintretend» (#67, U31): Stand, und für Berechtigte die Zahlen für den Dialog bzw. was noch offen ist
            'not_entering' => $this->notEnteringProps($user, $student, $notEntering),
            // Einteilungswünsche (#115): nur mit placement_wishes.write, Grund nur mit read_sensitive (Auflage 266)
            // Auswahl (#204, Z9): «nicht mit Kind» nur mit read_sensitive (Auflage 642); Listen nur mit dem Abschnitt
            'wishes' => $wishes = PlacementWishController::forStudent($user, $student),
            'wish_kinds' => WishKind::options($sensitive),
            'wish_houses' => $wishes === null ? [] : PlacementWishes::houseOptions(),
            'wish_students' => $wishes === null ? [] : PlacementWishes::studentOptions(
                HouseScope::sight($user, 'placement_wishes.write')->students(PlacementWishes::targets($student))->with('transitionClass')->orderBy('family_name')->orderBy('given_name')->get()
            ),
            'wish_outcomes' => WishOutcome::options(),
            'wish_reasons' => WishReason::options(),
            'wish_hint' => PlacementWishController::CONTENT_HINT,
            // Klasseneinteilung (#31): nur mit class_assignments.write und read_sensitive (Auflagen 522, 525)
            'class_assignment' => $this->classAssignmentProps($user, $student),
            // Auskunft nach § 20 IDG (#23): Abschnitt nur mit der Zusatzrolle «Auskunft» (Auflage 949)
            // bei geschützten Kontaktangaben nur, wer sie sieht (#999, Auflage 2522)
            'subject_access' => HouseScope::has($user, $student, 'subject_access.export') && ! StudentView::contactsHidden($user, $student),
        ]);
    }

    /**
     * Prüfmodus (#691): Anzahl noch zu prüfender Formulare der Auswahl und Adresse des nächsten, ohne Namen; null ausserhalb
     * des Prüfmodus.
     *
     * @return array{selection: array<string, string|null>, pending: int, next_url: string|null, list_url: string}|null
     */
    private static function reviewQueue(Request $request, User $user, TransitionStudent $student): ?array
    {
        if (! $request->boolean('pruefen')) {
            return null;
        }
        $queue = FormReviewQueue::forReview($user, $student->round, $request->query('liste'));
        $selection = $queue->selection($request->query());
        $next = $queue->next($student, $selection);

        return [
            'selection' => $selection,
            'pending' => $queue->pending($selection)->count(),
            'next_url' => $next === null ? null : FormReviewQueue::studentUrl($next, $selection),
            'list_url' => $queue->listUrl($selection),
        ];
    }

    /**
     * Schulhaus und Klasse der Sek mit Hinweisen (#31, K2.9); null ohne Recht oder für Kinder «nicht eintretend». Die
     * Anzeige kommt ins Leseprotokoll (Kontext detail, Auflage 541).
     *
     * @return array{house: string|null, class: string|null, division_changed: bool, changed_after_completion: bool}|null
     */
    private function classAssignmentProps(User $user, TransitionStudent $student): ?array
    {
        if (! Features::classAssignment() || $student->not_entering_at !== null || ! HouseScope::granted($user, $student, 'class_assignments.write') || ! HouseScope::granted($user, $student, 'placement_decisions.read_sensitive')) {
            return null;
        }
        $assignment = $student->classAssignment()->with(['house', 'secondaryClass'])->first();
        $division = EffectivePlacement::of($student)?->division->value;
        // Anzeige der Einteilung im Leseprotokoll (Auflage 541), wie Einteilungsseite und Klassenliste
        ReadLog::classAssignments('detail', [$student->id], $student->transition_round_id);

        return [
            'house' => $assignment?->house->name,
            'class' => $assignment?->secondaryClass?->name,
            'division_changed' => $assignment !== null && $assignment->division_at_assignment !== null && $assignment->division_at_assignment !== $division,
            'changed_after_completion' => $assignment?->changed_after_completion_at !== null,
        ];
    }

    /**
     * Abschnitt «Kind tritt nicht in die Sekundarschule ein» (#67): Rückruf-Zahlen vom Server (nur Mengen). Ohne Recht nur
     * der Zeitpunkt, wenn das Kind schon markiert ist.
     *
     * @return array{at: string|null, can_mark: bool, delivery_copy: bool, ask_others: bool, preview: array{signatures_running: int, signed_documents: int, escola_files: int, class_assignment: bool}|null, escola_open: int, deepsign_open: int}
     */
    private function notEnteringProps(User $user, TransitionStudent $student, NotEnteringService $service): array
    {
        $canMark = HouseScope::granted($user, $student, 'transition_students.mark_not_entering');
        $marked = $student->not_entering_at !== null;
        // Zahlen ohne Recht für die Rückseite ohne die Rückseite: schon dass es sie gibt, ist K4 (Z7, #202, Auflage 632)
        $withSpecialNeeds = HouseScope::granted($user, $student, 'transition_students.read_special_needs');

        return [
            'at' => $student->not_entering_at?->toIso8601String(),
            'can_mark' => $canMark && ! $marked && $student->career_transferred_at === null,
            // die Liste der Primarschule bleibt bis zum Abschluss ihrer Lieferung (#1031)
            'delivery_copy' => $canMark && DeliveredStudent::query()->where('transition_student_id', $student->id)->exists(),
            // ohne das Recht nur der Hinweis, wer es kann
            'ask_others' => ! $canMark && ! $marked && $student->career_transferred_at === null
                && HouseScope::granted($user, $student, 'transition_rounds.write'),
            'preview' => $canMark && ! $marked ? $service->preview($student, $withSpecialNeeds) : null,
            // noch in Escola liegende Dateien: Aufgabe für die Administration (Liste «Escola-Entfernung offen»)
            'escola_open' => $marked ? EscolaTransfer::query()->where('transition_student_id', $student->id)->removable()
                ->when(! $withSpecialNeeds, fn ($q) => $q->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS))->count() : 0,
            // bei Deepsign noch nicht gelöscht (Löschen läuft mit Wartezeit über den Abgleich)
            'deepsign_open' => $marked ? SignatureRequest::query()->where('transition_student_id', $student->id)
                ->when(! $withSpecialNeeds, fn ($q) => $q->where('document_kind', '!=', SignatureRequest::KIND_SPECIAL_NEEDS))
                ->whereNotNull('provider_document_id')->whereNull('remote_deleted_at')->count() : 0,
        ];
    }

    /**
     * Papier-Rückfall (#16, Auflage 153): die unterschriebene Rückseite liegt auf Papier vor; erst danach (oder nach der
     * digitalen Unterschrift) sieht die Sek die Rückseite (Auflage 37). Verlangt eine ausdrückliche Bestätigung, schreibt
     * das Sicherheitsprotokoll mit Akteur und zieht eine laufende digitale Unterschrift der Rückseite zurück.
     */
    public function confirmPaper(Request $request, TransitionStudent $student, PaperConfirmation $paper): RedirectResponse
    {
        // ohne Rückseite in der Einschulung (#124, M6, Entscheid B) nichts zu bestätigen; 404 ohne Hinweis (Auflage 332).
        // Auf der Seite des Kindes nur mit dem Recht für die Rückseite (Z7, #202, Auflage 632); sonst über «Papier zuordnen»
        $user = $this->user($request);
        abort_unless(HouseScope::granted($user, $student, 'transition_students.read_special_needs') && HandoverConsent::specialNeeds($student), 404);
        // signature_requests.write_special_needs oder signature_requests.write (Z7, #202, Auflage 650)
        abort_unless(SignatureController::mayControl($user, SignatureRequest::KIND_SPECIAL_NEEDS), 403);
        RoundLock::assertWritable($student->round, 'form');
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bitte bestätigen, dass die unterschriebene Beilage «Fördermassnahmen» auf Papier vorliegt.']);

        // Logik gemeinsam mit «Papier zuordnen» (#199)
        return back()->with('status', $paper->confirm($student, $this->user($request)));
    }

    public function formPdf(Request $request, TransitionStudent $student, FormPdf $pdf): HttpResponse
    {
        // Entwürfe sieht die Sek nicht (Auflage 26); «nicht eintretend» (#67): kein Formular mehr; ohne Formular der
        // Sekundarschule (#124, M6) kein PDF davon
        if ($student->form?->submitted_at === null || $student->not_entering_at !== null || ! SchoolModel::schoolFormFor($student)) {
            abort(404);
        }
        $user = $this->user($request);
        // nur prüfen, was im PDF steht: Jede erlaubte Prüfung zählt als Zugriff (#322)
        $withPersonal = HouseScope::has($user, $student, 'transition_students.read_personal') && AccountRights::grantedOrFail($user, 'transition_students.read_personal');
        $withProtected = $withPersonal && ($student->nationality_code !== null || $student->first_language_code !== null)
            && AccountRights::grantedOrFail($user, 'transition_students.read_protected', [$student->id]);
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);

        // Unterschriften vor Ort (#201, Auflage 607) nur mit read_sensitive und den Personalien im PDF, nie fürs Sekretariat (#747)
        $withOnsite = $withPersonal && HouseScope::granted($user, $student, 'placement_decisions.read_sensitive');

        $output = Output::fromRequest($request);
        $original = $withOnsite && $output === Output::Document && AccountRights::has($user, AccountRights::PROTECTED) ? SignedOriginals::deliverable($student, DocumentCodes::FORM) : null;
        if ($original !== null) {
            // das Original zeigt den Stand der Unterschrift, auch wenn die Angabe seither fehlt (#833, Auflage 2439)
            if (! $withProtected) {
                AccountRights::authorizeSignedForm($user, $student->id);
            }

            return FormPdf::download($original->pdf(), FormPdf::fileName('uebertritt-formular', $student));
        }

        return $pdf->form($student, $withPersonal, $withOnsite, true, $withProtected, output: $output);
    }

    /**
     * Stufe 3 (Schulpflege) und Rekurs für die Detailansicht (#66); nur mit read_sensitive aufrufen (Leseprotokoll).
     *
     * @return array<string, mixed>
     */
    private function boardProps(TransitionStudent $student, User $user): array
    {
        $board = BoardDecisionService::decision($student);

        return BoardCases::values($board) + [
            // Anhörung nur, wer sie auch erfassen darf (Auflagen 639, 2240)
            ...(HouseScope::has($user, $student, 'placement_decisions.board_write') ? [
                'hearing_held_on' => $board?->hearing_held_on?->toDateString(),
                'hearing_absence' => $board?->hearing_absence,
            ] : []),
            // Sek-Modell der Einschulung (#124): Abteilungen, Niveaufächer und Stufen für die Auswahl
            'school_model' => SchoolModel::fromRound($student->round)->props(),
        ];
    }

    /** VSA-Formular Zuteilungsentscheid 1 oder 2 (#65): wie das Formular nur abgeschlossen, je Stufe nur mit erfasstem Entscheid. */
    public function placementDecisionPdf(Request $request, TransitionStudent $student, string $decision, FormPdf $pdf): HttpResponse
    {
        $stage = DocumentPath::stage($decision);
        if ($student->form?->submitted_at === null || $student->not_entering_at !== null || ! $student->placementDecisions()->where('stage', $stage)->exists()) {
            abort(404);   // Entwürfe sieht die Sek nicht (Auflage 26)
        }
        $user = $this->user($request);
        $sensitive = HouseScope::granted($user, $student, 'placement_decisions.read_sensitive');
        // das Blatt nach VSA enthält immer die Bemerkungen zum Gespräch; V8 gibt es auch ohne sie (Auflage 2197)
        abort_unless($sensitive || SchoolModel::v8For($student), 403);
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);

        // Unterschriften vor Ort (#201, Auflage 607) nur mit read_personal wie die Personalien im Formular-PDF
        $personal = HouseScope::granted($user, $student, 'transition_students.read_personal');

        $output = Output::fromRequest($request);
        $original = $sensitive && $personal && $output === Output::Document
            ? SignedOriginals::deliverable($student, $stage === 1 ? DocumentCodes::FIRST_DECISION : DocumentCodes::SECOND_DECISION) : null;
        if ($original !== null) {
            return FormPdf::download($original->pdf(), FormPdf::fileName('uebertritt-zuteilungsentscheid-'.$stage, $student));
        }

        return $pdf->placementDecision($student, $stage, new FormView(
            personal: $personal,
            remarks: $sensitive,
            onsite: $sensitive && $personal,
            output: $output,
        ), true);
    }

    /**
     * Personaldaten V8 (#825, Auflagen 2191, 2192): nur, was die Person auch auf der Seite des Kindes sieht; weitere Angaben der
     * Gemeindeliste zusätzlich mit read_special_details (Sekretariat). Mit `person` das Blatt für eine erziehungsberechtigte Person.
     */
    public function personalDataPdf(Request $request, TransitionStudent $student, FormPdf $pdf): HttpResponse
    {
        abort_unless(SchoolModel::v8For($student) && $student->not_entering_at === null, 404);
        $user = $this->user($request);
        // das Blatt besteht aus den Kontaktangaben: bei Schutz nur für die Rollen, die sie sehen (#999, Auflage 2520)
        StudentView::denyHiddenContacts($user, $student, 'personal_data', 'Das Blatt druckt die Schulverwaltung.');
        abort_unless(HouseScope::granted($user, $student, 'transition_students.read_personal'), 403);
        $guardian = FormPdf::guardianPosition($request, $student);
        // ohne Angaben kein Zugriff, also auch kein Eintrag (#322)
        $details = $student->details->personal ?? [];
        $protected = fn (string $ability, ?string $code, array $fields): bool => HouseScope::has($user, $student, $ability)
            && (array_filter([$code, ...array_values(Arr::only($details, $fields))], filled(...)) === [] || AccountRights::grantedOrFail($user, $ability, [$student->id]));
        $office = HouseScope::granted($user, $student, 'transition_students.read_special_details');
        $output = Output::fromRequest($request);
        // AHV-Nummer nur auf Verlangen, nie in der Vorschau (#1081, Auflage 2758)
        $number = $request->boolean('ahv');
        if ($number) {
            abort_unless($output === Output::Document && SocialSecurityNumbers::enabled(), 404);
            abort_unless(HouseScope::has($user, $student, 'transition_students.read_ahv_sensitive'), 403);
            AccountRights::grantedOrFail($user, 'transition_students.read_ahv_sensitive', [$student->id]);
            if (FormsV8::printsSocialSecurityNumber($student, $guardian)) {
                ReadLog::socialSecurityNumbers('pdf', [$student->id], $student->transition_round_id);
            }
        }
        ReadLog::personalData('pdf', [$student->id], $student->transition_round_id);

        return $pdf->personalData($student, new FormView(
            nationality: $protected('student_origins.read_protected', $student->nationality_code, SubjectAccessReport::ORIGIN_DETAILS),
            language: $protected('student_languages.read_protected', $student->first_language_code, SubjectAccessReport::LANGUAGE_DETAILS),
            office: $office,
            guardian: $guardian,
            output: $output,
            socialSecurityNumber: $number,
        ), true);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    /** @return list<string> Beziehung der Personen am Gespräch (#831), leer ohne Angabe */
    private static function presentLabels(TransitionStudent $student, PlacementDecision $decision): array
    {
        return array_values(array_filter(array_map(
            fn (int $position): ?string => OnsiteSignatures::guardian($student, $position)?->relationship_type->label(),
            Attendance::present($decision) ?? [],
        )));
    }

    /**
     * Stand der digitalen Unterschrift je Dokument; die Rückseite nur mit dem Recht dafür (Z7, #202, Auflage 632). Die
     * unterzeichnenden Personen nur mit read_sensitive: Daraus liesse sich ableiten, wer am Gespräch war (#831, Auflage 2244).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function signatureSummary(TransitionStudent $student, bool $withSpecialNeeds, bool $withSignees): array
    {
        $summary = SignatureWorkflow::summary($student);
        if (! $withSignees) {
            $summary = array_map(fn (array $s): array => ['signees' => []] + $s, $summary);
        }

        return $withSpecialNeeds ? $summary : array_diff_key($summary, [SignatureRequest::KIND_SPECIAL_NEEDS => true]);
    }

    public function specialNeedsPdf(Request $request, TransitionStudent $student, FormPdf $pdf): HttpResponse
    {
        $form = $student->form;
        // sichtbar nach digitaler Unterschrift (abgelegt) oder bestätigtem Papier (#16); nur mit Rückseite (#124, Entscheid B)
        if ($form === null || ! HandoverConsent::specialNeeds($student) || $student->not_entering_at !== null || $form->special_needs_completed_at === null || $form->submitted_at === null || ! SignatureWorkflow::specialNeedsSigned($student)) {
            abort(404);
        }
        ReadLog::specialNeeds('pdf', [$student->id], $student->transition_round_id);

        $output = Output::fromRequest($request);
        $original = $output === Output::Document ? SignedOriginals::deliverable($student, DocumentCodes::SPECIAL_NEEDS) : null;

        return $original !== null
            ? FormPdf::download($original->pdf(), FormPdf::fileName(FormPdf::specialNeedsName($student), $student))
            : $pdf->specialNeeds($student, true, $output);
    }
}
