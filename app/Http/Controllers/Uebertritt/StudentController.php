<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\PlacementDecision;
use App\Models\ProvisionalPlacement;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkTeacher;
use App\Models\SignatureRequest;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Signature\Attendance;
use App\Signature\DigitalSignature;
use App\Signature\OnsiteSignatures;
use App\Signature\PaperConfirmation;
use App\Signature\SignatureWorkflow;
use App\Signature\SignedOriginals;
use App\Support\Features;
use App\Support\RegistrySettings;
use App\Transition\Access\TeacherAccess;
use App\Transition\Access\TransitionSession;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Deadline;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\DocumentPath;
use App\Transition\Form\FormConflict;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormProgress;
use App\Transition\Form\FormsV8;
use App\Transition\Form\FormView;
use App\Transition\Form\Output;
use App\Transition\Form\ProcessFields;
use App\Transition\Form\ReviewState;
use App\Transition\Form\Templates\FormTemplateWithdrawn;
use App\Transition\Form\TransitionFormService;
use App\Transition\GuardianAuthority;
use App\Transition\Handover\HandoverConsent;
use App\Transition\ParentConsent;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\ImageConsent;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Process\ParentDecisionMail;
use App\Transition\Process\PrimarySchoolHeads;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\Process\SecondTalkRequests;
use App\Transition\Process\TalkDateMails;
use App\Transition\Process\TalkWaiver;
use App\Transition\Provisional\ProvisionalPlacements;
use App\Transition\ReadLog;
use App\Transition\RelationshipType;
use App\Transition\ReopenReason;
use App\Transition\RoundLock;
use App\Transition\SchoolModel;
use App\Transition\SocialSecurityNumberNotes;
use App\Transition\SocialSecurityNumbers;
use App\Transition\SpecialNeeds\GuestSpecialNeeds;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\SocialSecurityNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Formular je Kind für die Klassenlehrperson (Bildschirm L4, Stories D1–D3, E1–E2, F1; Formular der Sekundarschule):
 * nur Kinder der eigenen Klasse (BOLA), Entwurf jederzeit, Abschliessen mit Pflichtprüfung, PDF zum Unterschreiben.
 */
class StudentController extends Controller
{
    public function __construct(
        private readonly TransitionFormService $forms,
        private readonly SignatureWorkflow $signatures,
        private readonly SecondTalkRequests $talkRequests,
    ) {}

    public function show(Request $request, TransitionStudent $student): Response
    {
        $this->authorizeStudent($request, $student);
        $student->load(['guardians', 'placementDecisions', 'form', 'transitionClass.school', 'round', 'secondTalkPlan', 'secondTalkRequest', 'conversationAppointment', 'onsiteSignatures']);
        $first = $student->placementDecisions->firstWhere('stage', 1);
        $second = $student->placementDecisions->firstWhere('stage', 2);
        // Planung der Sekundarschule (#114, Auflage 264): nur dieses Kind der eigenen Klasse, solange sie gilt
        $plan = SecondTalkPlanning::applies($student) ? $student->secondTalkPlan : null;
        // Schulleitung des eigenen Schulhauses, wie die Lehrperson Sek vorausgefüllt (Schlusstest): ohne ihre Adresse ist der
        // Zuteilungsentscheid 2 nach dem Abschliessen nicht digital versendbar
        $head = $plan === null ? null : PrimarySchoolHeads::reachable($student)->first();
        $headName = $head === null ? '' : $head->given_name.' '.$head->family_name;
        $form = $student->form;
        $deadline = Deadline::forStudent($student);
        $model = SchoolModel::fromRound($student->round);
        $origin = TransitionFormService::originOpen($student);
        // AHV-Nummer nur mit einem Link (Auflage 1540); die Beilage dazu nur ohne echte Daten (#1044, Auflage 2720)
        $protected = TransitionSession::access($request)->protectedData();
        $specialNeeds = TransitionSession::access($request)->specialNeeds();
        // nach einem Nein sieht auch die Klassenlehrperson keine weiteren Angaben mehr (#1081)
        $further = HandoverConsent::collects($student);
        $specialNeedsPage = $model->specialNeedsPage && $specialNeeds && $further;
        $missing = $this->forms->missing($student);
        ReadLog::placementDecisions('detail', [$student->id], $student->transition_round_id);

        return Inertia::render('uebertritt/kind', [
            'student' => [
                'id' => $student->id,
                'class' => $student->className(),
                'school' => $student->schoolName(),
                'submitted' => $form?->submitted_at !== null,
                'special_needs_completed' => $specialNeedsPage && $form?->special_needs_completed_at !== null,
                // Fristsperre (H1): nach Ablauf nur noch lesen und PDF
                'due_on' => $deadline->toDateString(),
                'locked' => Deadline::passed($deadline),
                'locked_message' => Deadline::passed($deadline) ? Deadline::lockedMessage($deadline) : null,
                // Terminplan (#66): Gespräch voraussichtliche Zuteilung bis
                'preliminary_talk_due_on' => $student->round->preliminary_talk_due_on?->toDateString(),
                // Zeitplan Gespräche ohne Einigung (#213): Hinweis nur bei «nicht einverstanden» (Auflage 670, Oberfläche)
                'second_talk_report_due_on' => $student->round->second_talk_report_due_on?->toDateString(),
                // Rückfrage der Sek-Verwaltung (#113, Auflage 240): nur hier, für die eigene Klasse, Grund als festes Label
                'query_reason' => ReviewState::of($form) === ReviewState::Query
                    ? (ReopenReason::tryFrom((string) $form?->reopen_reason_category)?->label() ?? 'Rückfrage der Verwaltung')
                    : null,
                'query_contact' => ReviewState::of($form) === ReviewState::Query ? RegistrySettings::contact() : null,
            ],
            'lock_version' => TransitionFormService::version($student),
            // Stand des eigenen Speicherns (#604): die Seite führt ihn nach, auch wenn seither jemand anderes gespeichert hat
            'saved_version' => $request->session()->get('saved_version:'.$student->id),
            // Sek-Modell der Einschulung (#124): Abteilungen, Niveaufächer und Stufen für die Auswahl
            'school_model' => $model->props(),
            // Formular der Sekundarschule (#124, M6): ohne Formular kein Gymnasium/Privatschule, keine Bemerkungen und
            // kein PDF des Formulars (Auflage 328: Werte gar nicht senden); unterschrieben werden dann ZE1/ZE2
            'school_form' => $model->schoolForm,
            // Formulare V8 (#825): ZE1, ZE2, Personaldaten und Fördermassnahmen je als eigenes Blatt; sonst Formular mit Rückseite
            'forms_v8' => SchoolModel::v8For($student),
            // Erziehungsberechtigte mit eigenem Blatt der Personaldaten; nicht bei «keine Zustellung» (Auflage 2192)
            'personal_sheets' => ! SchoolModel::v8For($student) ? [] : $student->guardians->whereNull('no_delivery_at')->filter(fn (TransitionGuardian $g): bool => $g->parental())->sortBy('position')
                ->map(fn (TransitionGuardian $g): array => ['position' => $g->position, 'name' => trim($g->first_name.' '.$g->last_name)])->values()->all(),
            // Datei mit unsichtbaren Platzhaltern zum Hochladen bei DeepSign (Auflage 2196)
            'signature_placeholders' => SchoolModel::v8For($student) && RegistrySettings::signaturePlaceholders(),
            // Rückseite «Sonderpädagogische Massnahmen» (#124, M6, Entscheid B), unabhängig vom Formular
            'special_needs_page' => $specialNeedsPage,
            // überall derselbe Hinweis, unabhängig vom Kind: über EduKSX-Ident zu AHV-Nummer und Massnahmen (Auflage 1540), mit einem Link
            // nur zu den Massnahmen (Auflage 2709)
            // Beilage ohne Konto (#1044): derselbe Verweis bei jedem Kind, Stand und Angaben erst nach dem Code (Auflage 2709)
            'special_needs_link' => $model->specialNeedsPage && GuestSpecialNeeds::enabled() && TransitionSession::access($request)->link() !== null,
            'protected_elsewhere' => match (true) {
                ! $protected => 'all',
                $model->specialNeedsPage && ! $specialNeeds => 'special_needs',
                default => null,
            },
            // Zusatzformular «erforderlich» (Z7, #202, U47): nur hier für die Klassenlehrperson der eigenen Klasse
            // (Auflage 632); has_data für die Rückfrage vor dem Ausschalten (löscht die Angaben der Rückseite)
            'special_needs_required' => $specialNeedsPage && (bool) $form?->special_needs_required,
            'special_needs_has_data' => $specialNeedsPage && $form !== null && (bool) $form->special_needs_required
                && TransitionFormService::hasSpecialNeedsData($form),
            'personal' => [
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'born_on' => $student->born_on->toDateString(),
                // Herkunft nur bis zum Abschluss der Klasse (DB-Standard RS10, Auflage 1422)
                'nationality_code' => $origin ? ($student->nationality_code ?? '') : '',
                'first_language_code' => $student->first_language_code ?? '',
                'street_address' => $student->street_address ?? '',
                'postal_code' => $student->postal_code ?? '',
                'locality' => $student->locality ?? '',
                'phone' => $student->phone ?? '',
                'reviewed' => $student->personal_data_reviewed_at !== null,
            ],
            'origin_visible' => $origin,
            // AHV-Nummer (DB-Standard RS11, Auflage 2755): nur ihr Stand, nie der Wert; ihn zeigt showSocialSecurityNumber()
            'social_security_number' => ! $protected || ! SocialSecurityNumbers::enabled() ? null : self::socialSecurityNumber(TransitionSession::access($request), $student),
            // Schritt «Daten prüfen» (#193): Vermerk «Mit den Eltern geprüft», nur Zeitpunkt (Auflage 602)
            'data_checked' => $form?->data_checked_at !== null,
            'data_checked_on' => $form?->data_checked_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
            // «Schule und Unterricht» prüft die Klassenlehrperson (#874); Lehrplan und Abteilung nie (Auflage 2231)
            'municipality' => $student->municipality->name,
            'schooling' => array_map(fn (string $key): string => $further ? (string) (($student->details->schooling ?? [])[$key] ?? '') : '',
                array_combine(TransitionFormService::SCHOOLING, TransitionFormService::SCHOOLING)) + ['reviewed' => $student->schooling_reviewed_at !== null],
            'relationships' => RelationshipType::options(),
            'authorities' => GuardianAuthority::options(),
            'guardians' => [
                '1' => $this->guardianProps($student->guardians->firstWhere('position', 1)),
                '2' => $this->guardianProps($student->guardians->firstWhere('position', 2)),
            ],
            // Prozess nach VSA (#66): Gespräch voraussichtliche Zuteilung (U34), Korrespondenzweg beim ZE1 (U35)
            'preliminary_talk_on' => $form?->preliminary_talk_on?->toDateString() ?? '',
            // Standortgespräch (#744): geplantes Datum und Freigabe; die Freigabe gibt es nur mit Elternzugang
            'preliminary_talk_planned_on' => $form?->preliminary_talk_planned_on?->toDateString() ?? '',
            'preliminary_talk_shared' => $form?->preliminary_talk_shared_at !== null,
            // mit wem es vereinbart ist (#1080), als Platz im Formular; immer gezeigt, damit der Schutz nicht erkennbar ist
            'preliminary_talk_with' => (string) ($student->guardians->firstWhere('id', $form?->preliminary_talk_guardian_id)->position ?? ''),
            // Datum per E-Mail mitteilen (#744): null, solange der Schalter aus ist
            'talk_mail' => TalkDateMails::props($student),
            // «Kein Gespräch gewünscht» zur Wahl (#879)
            'talk_waiver_allowed' => TalkWaiver::allowed($student),
            'ze1' => $this->decisionProps($first, $further) + [
                'conversation_mode' => $first->conversation_mode ?? '',
                // Abteilungswunsch der Eltern bei «nicht einverstanden» (#214, Auflage 674): nur hier, eigenes Kind
                'parent_division' => $first->parent_division ?? '',
            ] + ($model->schoolForm ? [
                'is_registered_gymnasium' => (bool) $form?->is_registered_gymnasium,
                'is_registered_private_school' => (bool) $form?->is_registered_private_school,
                'is_registered_sport_school' => (bool) $form?->is_registered_sport_school,
            ] : []) + (SchoolModel::v8For($student) ? [
                // jede Art Beilage; sagt nichts darüber, welche es ist (Auflage 2190)
                'has_attachments' => $further && $form?->has_attachments,
            ] : []),
            // provisorische Zuteilung der Klasse (#288): Angebot «Übernehmen» im Schritt ZE1
            'ze1_proposal' => self::proposal($student, $first),
            'ze2' => $this->decisionProps($second, $further) + [
                // vorausgefüllt aus der Planung, nur wenn noch leer: Eingaben der KLP werden nie überschrieben (#114)
                'secondary_teacher_name' => self::filled($second?->secondary_teacher_name, $plan?->secondary_teacher_name),
                'school_head_name' => self::filled($second?->school_head_name, $headName),
                'secondary_teacher_email' => self::filled($second?->secondary_teacher_email, $plan?->secondary_teacher_email),
                'school_head_email' => self::filled($second?->school_head_email, $head?->email),
            ],
            // Hinweis, wer die Schulleitung des Schulhauses erfasst (#735)
            'school_head_missing' => $plan !== null && $head === null,
            // Vorausgefüllte Lehrperson gilt erst mit dem Speichern: «Entwurf speichern» bleibt dafür aktiv (#598)
            'ze2_prefilled' => self::filled($second?->secondary_teacher_name, $plan?->secondary_teacher_name) !== ($second->secondary_teacher_name ?? '')
                || self::filled($second?->secondary_teacher_email, $plan?->secondary_teacher_email) !== ($second->secondary_teacher_email ?? '')
                || self::filled($second?->school_head_name, $headName) !== ($second->school_head_name ?? '')
                || self::filled($second?->school_head_email, $head?->email) !== ($second->school_head_email ?? ''),
            // Termin des Zuteilungsgesprächs (#198), geplant auf «Gespräche planen»; nur dieses Kind der eigenen Klasse
            'conversation_appointment' => $student->conversationAppointment === null ? null
                : array_diff_key(AppointmentController::appointmentProps($student->conversationAppointment), ['lock_version' => true, 'appointment_id' => true]),
            // Hinweis «Geplant durch die Sekundarschule»: Termin, Ort, Lehrperson (#114)
            'second_talk' => $plan === null ? null : [
                // Termin durch die KLP (#215): Stand der Planung für «Termin speichern»
                'lock_version' => $plan->lock_version,
                'scheduled_by_teacher' => $plan->scheduled_by_teacher,
                'editable' => ! Deadline::passed($deadline) && ! $student->round->isClosed(),
                'scheduled_at' => $plan->scheduled_at?->toIso8601String(),
                // Datum und Zeit getrennt in Europe/Zurich, unabhängig von der Zeitzone des Browsers
                'date' => $plan->scheduled_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
                'time' => $plan->scheduled_at?->copy()->setTimezone('Europe/Zurich')->format('H:i'),
                'place' => $plan->place,
                'secondary_teacher_name' => $plan->secondary_teacher_name,
            ] + self::teacherContact($plan, $student),
            // Anfrage Zweitgespräch (#229): nur bei «nicht einverstanden» bzw. bestehender Anfrage, eigenes Kind
            'second_talk_request' => $this->secondTalkRequestProps($student, $deadline),
            // Zuteilungswünsche der Eltern im Gespräch (#204, Z9): nur selbst erfasste, Auswahl nur eigene Klasse (641); direkte Gesuche nur als Hinweis (2032)
            'wishes' => WishController::props($student),
            // Einwilligung zu weiteren Angaben (#1081, UT13); nach dem Abschluss der Klasse erfasst sie das Sekretariat
            'handover' => HandoverConsent::props($student) + ['collects' => $further, 'editable' => $origin && $student->round->isAccessible()],
            'remarks' => $model->schoolForm && $further ? [
                'remarks' => $form->remarks ?? '',
                'remarks_signed_place' => $form->remarks_signed_place ?? '',
                'remarks_signed_on' => $form?->remarks_signed_on?->toDateString() ?? '',
            ] : null,
            // eine offene Beilage steht nur da, wo sie sich öffnen lässt; sonst verriete sie sich
            'missing' => array_diff_key($missing, $specialNeeds ? [] : ['special_needs' => true]),
            // Menü «Zuteilung» (#919): Fortschritt je Schritt nur für dieses Kind, Unterschriften getrennt vom Formular
            'progress' => FormProgress::of($student, $missing, $specialNeeds),
            'signed' => TeacherChecklist::signed($student),
            'classmates' => FormProgress::classmates($student),
            'signature' => $this->signatureProps($request, $student),
            'onsite' => $this->onsiteProps($request, $student),
            // PDF ZE1/ZE2 auf Wunsch der Eltern per E-Mail (#205, Z6): null, solange die Funktion aus ist (Auflage 623)
            'parent_mail' => ParentDecisionMail::props($student),
            // Elternzugang (#225 E2, O8): nur «bestätigt am» und «Korrektur offen»; null, solange der Elternzugang aus ist
            'parent_reports' => ParentAccessService::enabled() ? ParentReports::teacherStatus($student) : null,
            // Bildverwendung (#878): geltendes Ergebnis, ohne wer was geantwortet hat
            'image_consent' => ParentAccessService::enabled() ? ImageConsent::summary($student) : null,
            // Vorinformation der Eltern (#228 E5, Auflage 743): nur der Stand, ohne wer; nie im PDF
            'parent_preinfo' => ParentAccessService::enabled() ? ParentPreinformation::summary($student) : null,
        ]);
    }

    /**
     * Anfrage für ein Zweitgespräch (#229, Auflage 716): Stand, eigene Nachricht und zuständige Stelle (Name der
     * Schulleitung bzw. «Verwaltung der Sekundarschule»); null, wenn weder zulässig noch vorhanden.
     *
     * @return array<string, mixed>|null
     */
    private function secondTalkRequestProps(TransitionStudent $student, Carbon $deadline): ?array
    {
        $request = $student->secondTalkRequest;
        if ($request === null && ! SecondTalkPlanning::applies($student)) {
            return null;
        }
        $request?->setRelation('student', $student);
        $heads = SecondTalkRequests::heads($student);

        return [
            'lock_version' => $request->lock_version ?? 0,
            'message' => HandoverConsent::collects($student) ? $request->message ?? '' : '',
            'requested_at' => $request?->requested_at->toIso8601String(),
            'status' => $request === null ? 'none' : SecondTalkRequests::status($request),
            'editable' => ! Deadline::passed($deadline) && ! $student->round->isClosed(),
            'responsible' => $heads->isNotEmpty() ? 'Schulleitung '.$heads->pluck('name')->implode(', ') : 'Verwaltung der Sekundarschule',
        ];
    }

    /**
     * Telefon und Erreichbarkeit der zugeteilten Lehrperson Sek aus der Liste der Schulleitung (#222), nur für das
     * Zweitgespräch des eigenen Kindes; ohne Eintrag auf der Liste leer.
     *
     * @return array{secondary_teacher_phone: string|null, secondary_teacher_availability: string|null}
     */
    private static function teacherContact(SecondTalkPlan $plan, TransitionStudent $student): array
    {
        $teacher = SecondTalkTeacher::query()->where('transition_round_id', $student->transition_round_id)
            ->where('email_hash', SecondTalkTeacher::emailHash($plan->secondary_teacher_email))->first();

        return [
            'secondary_teacher_phone' => $teacher?->phone,
            'secondary_teacher_availability' => $teacher?->availability,
        ];
    }

    public function update(Request $request, TransitionStudent $student): RedirectResponse
    {
        $this->authorizeStudent($request, $student);
        self::assertOpen($student);
        $specialNeeds = TransitionSession::access($request)->specialNeeds();
        $data = $request->validate($this->rules(SchoolModel::fromRound($student->round), $student, $specialNeeds));
        if (! $specialNeeds) {
            // «prohibited» lässt leere Werte durch: Sie dürfen den Schalter weder ausschalten noch nach vorhandenen Angaben fragen
            unset($data['special_needs_required'], $data['special_needs_discard']);
        }
        $personal = (array) ($data['personal'] ?? []);
        if (! TransitionFormService::originOpen($student)) {
            // nicht angezeigt, also auch nicht überschreiben
            unset($personal['nationality_code']);
        }
        $data['personal'] = $personal;
        try {
            $version = $this->forms->save($student, $data, (int) $data['lock_version']);
        } catch (FormConflict $conflict) {
            throw ValidationException::withMessages(['lock_version' => $conflict->getMessage()]);
        }

        return back()->with('saved_version:'.$student->id, $version)->with('status', 'Entwurf gespeichert um '.now()->format('H:i:s').'.'.$this->talkRequestHint($student));
    }

    /** Anfrage für das Zweitgespräch dem ZE1 nachführen und die Klassenlehrperson darauf hinweisen (#703, Auflage 1915) */
    private function talkRequestHint(TransitionStudent $student): string
    {
        $result = $this->talkRequests->automatic($student);

        return match (true) {
            $result['change'] === 'withdrawn' => ' Die Anfrage für das Zweitgespräch entfällt.',
            $result['change'] !== 'created' => '',
            $result['recipients'] > 0 => ' Die Sekundarschule erhält eine Anfrage für das Zweitgespräch.',
            default => ' '.SecondTalkRequestController::NO_RECIPIENTS,
        };
    }

    /**
     * Fehlende AHV-Nummer nachtragen (DB-Standard RS11, #1081, Auflage 2753): eigene Klasse, bis zum Abschluss der Klasse. Überschreibt nie;
     * Antwort, Meldung und Protokoll nennen weder den Wert noch, ob schon eine Nummer erfasst ist oder bei einem anderen Kind steht.
     */
    public function recordSocialSecurityNumber(Request $request, TransitionStudent $student): RedirectResponse
    {
        $this->authorizeStudent($request, $student);
        abort_unless(TransitionSession::access($request)->protectedData() && SocialSecurityNumbers::enabled(), 404);
        $value = $request->input('social_security_number');
        if (! is_string($value) || mb_strlen($value) > 40 || SocialSecurityNumber::problem(trim($value)) !== null) {
            throw ValidationException::withMessages(['social_security_number' => 'Die AHV-Nummer ist ungültig. Bitte die Eingabe kontrollieren.']);
        }
        $this->onSocialSecurityNumber($request, $student, fn (TransitionStudent $fresh, Actor $actor) => SocialSecurityNumberNotes::supplement($fresh, $value, $actor));

        return back()->with('status', SocialSecurityNumberNotes::RECEIVED);
    }

    /** Nummer zur Kontrolle anzeigen (#1081, AH4, Auflage 2755): einzeln, auf Knopfdruck, nie in den Angaben der Seite. */
    public function showSocialSecurityNumber(Request $request, TransitionStudent $student): JsonResponse
    {
        $this->authorizeStudent($request, $student);
        abort_unless(self::socialSecurityNumberShown(TransitionSession::access($request), $student), 404);
        ReadLog::socialSecurityNumbers('detail', [$student->id], $student->transition_round_id);

        return response()->json(['social_security_number' => $student->social_security_number], headers: ['Cache-Control' => 'no-store, private']);
    }

    /** «Die Nummer stimmt nicht»: ohne Wert und ohne freien Text, das Sekretariat klärt es. */
    public function reportSocialSecurityNumber(Request $request, TransitionStudent $student): RedirectResponse
    {
        $this->authorizeStudent($request, $student);
        abort_unless(self::socialSecurityNumberShown(TransitionSession::access($request), $student), 404);
        $this->onSocialSecurityNumber($request, $student, function (TransitionStudent $fresh, Actor $actor) use ($request): void {
            // inzwischen gelöscht, gesperrt oder schon gemeldet
            if (! self::socialSecurityNumberShown(TransitionSession::access($request), $fresh)) {
                throw ValidationException::withMessages(['social_security_number' => 'Die Angaben des Kindes wurden inzwischen geändert. Bitte die Seite neu laden.']);
            }
            SocialSecurityNumberNotes::mismatch($fresh, $actor);
        });

        return back()->with('status', 'Gemeldet. Die Schulverwaltung prüft die AHV-Nummer.');
    }

    /** @param  Closure(TransitionStudent, Actor): void  $change */
    private function onSocialSecurityNumber(Request $request, TransitionStudent $student, Closure $change): void
    {
        DB::transaction(function () use ($request, $student, $change): void {
            RoundLock::assertAccessible($student->transition_round_id, 'social_security_number');
            $fresh = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $this->authorizeStudent($request, $fresh);
            if (! self::socialSecurityNumberOpen($fresh)) {
                throw ValidationException::withMessages(['social_security_number' => 'Die Erfassung ist abgeschlossen. Die AHV-Nummer ergänzt die Schulverwaltung.']);
            }
            $change($fresh, TransitionSession::access($request)->actor());
        });
    }

    /**
     * Stand der AHV-Nummer, nie der Wert. «received»: selbst nachgetragen und noch nicht geprüft, auch bei einer gesperrten Nummer; danach «recorded».
     *
     * @return array{state: 'missing'|'recorded'|'received'|'mismatch', editable: bool, viewable: bool, printable: bool}
     */
    private static function socialSecurityNumber(TeacherAccess $access, TransitionStudent $student): array
    {
        $state = match (true) {
            $student->social_security_number_note === SocialSecurityNumberNotes::MISMATCH => 'mismatch',
            SocialSecurityNumberNotes::pending($student) => 'received',
            SocialSecurityNumbers::answered($student) => 'recorded',
            default => 'missing',
        };

        return [
            'state' => $state,
            'editable' => $state === 'missing' && self::socialSecurityNumberOpen($student),
            'viewable' => self::socialSecurityNumberShown($access, $student),
            'printable' => self::confirmationSheet($access, $student),
        ];
    }

    /** Blatt «Personaldaten» zur Unterschrift: gleiche Grenzen wie die Anzeige, aber auch ohne Nummer (Auflage 2764) */
    private static function confirmationSheet(TeacherAccess $access, TransitionStudent $student): bool
    {
        return $access->readsSocialSecurityNumber() && SocialSecurityNumbers::enabled() && self::socialSecurityNumberOpen($student);
    }

    /** Anzeigen nur bis zum Abschluss der Klasse und nicht, solange das Sekretariat einen Nachtrag prüft */
    private static function socialSecurityNumberShown(TeacherAccess $access, TransitionStudent $student): bool
    {
        return $access->readsSocialSecurityNumber() && SocialSecurityNumbers::enabled() && SocialSecurityNumbers::recorded($student)
            && ! SocialSecurityNumberNotes::pending($student) && self::socialSecurityNumberOpen($student);
    }

    private static function socialSecurityNumberOpen(TransitionStudent $student): bool
    {
        return TransitionFormService::originOpen($student) && ! Deadline::passed(Deadline::forStudent($student));
    }

    public function submit(Request $request, TransitionStudent $student): RedirectResponse
    {
        $this->authorizeStudent($request, $student);
        self::assertOpen($student);
        $version = (int) $request->validate(['lock_version' => ['required', 'integer', 'min:0']])['lock_version'];
        try {
            // prüft die Pflichtangaben am gesperrten, aktuellen Stand
            $this->forms->submit($student, $version, TransitionSession::access($request)->specialNeeds());
        } catch (FormConflict $conflict) {
            throw ValidationException::withMessages(['lock_version' => $conflict->getMessage()]);
        }

        // weiter zur Unterschrift (#16): Empfänger:innen prüfen und versenden (ohne Sek-Formular die ZE, #124 Entscheid A)
        return redirect('/uebertritt/kinder/'.$student->id)->with('status', 'Formular abgeschlossen. Prüfen Sie die Empfänger:innen und senden Sie es zur Unterschrift.'.$this->talkRequestHint($student));
    }

    public function pdf(Request $request, TransitionStudent $student, FormPdf $pdf): HttpResponse
    {
        $this->authorizeStudent($request, $student);
        // ohne Formular der Sekundarschule (#124, M6) gibt es kein PDF davon; 404 ohne Hinweis (Auflage 332)
        abort_unless(SchoolModel::schoolFormFor($student), 404);
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);

        // Unterschriften vor Ort (#201, Auflage 607) nach Ablauf der Frist nicht mehr an die KLP
        $onsite = ! Deadline::passed(Deadline::forStudent($student));
        $origin = TransitionFormService::originOpen($student);
        $output = Output::fromRequest($request);
        // das Blatt, wie es unterschrieben ist (#833); es zeigt die Nationalität, darum nur, solange die KLP sie sieht (RS10)
        $original = $onsite && $origin && $output === Output::Document ? SignedOriginals::deliverable($student, DocumentCodes::FORM) : null;

        return $original !== null
            ? FormPdf::download($original->pdf(), FormPdf::fileName('uebertritt-formular'))
            : $pdf->form($student, true, $onsite, withOrigin: $origin, output: $output);
    }

    /**
     * VSA-Formular Zuteilungsentscheid 1 oder 2 (#65): ZE1 jederzeit (ohne Entscheid nur mit Kind und Klasse), ZE2 nur
     * mit erfasstem Entscheid wie in der Verwaltung (Auflage 212).
     */
    public function placementDecisionPdf(Request $request, TransitionStudent $student, string $decision, FormPdf $pdf): HttpResponse
    {
        $stage = DocumentPath::stage($decision);
        $this->authorizeStudent($request, $student);
        if ($stage === 2 && ! $student->placementDecisions()->where('stage', 2)->exists()) {
            abort(404);
        }
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);

        $onsite = ! Deadline::passed(Deadline::forStudent($student));
        $output = Output::fromRequest($request, SchoolModel::v8For($student));
        $original = $onsite && $output === Output::Document
            ? SignedOriginals::deliverable($student, $stage === 1 ? DocumentCodes::FIRST_DECISION : DocumentCodes::SECOND_DECISION) : null;

        return $original !== null
            ? FormPdf::download($original->pdf(), FormPdf::fileName('uebertritt-zuteilungsentscheid-'.$stage))
            : $pdf->placementDecision($student, $stage, new FormView(onsite: $onsite, output: $output));
    }

    /**
     * Personaldaten V8 (#825, Auflagen 2191, 2192): dieselben Angaben wie auf der Seite des Kindes; weitere Angaben der Gemeindeliste
     * bleiben der Verwaltung vorbehalten. Mit `person` das Blatt für eine erziehungsberechtigte Person.
     */
    public function personalDataPdf(Request $request, TransitionStudent $student, FormPdf $pdf): HttpResponse
    {
        $this->authorizeStudent($request, $student);
        abort_unless(SchoolModel::v8For($student), 404);
        $guardian = FormPdf::guardianPosition($request, $student);
        $output = Output::fromRequest($request);
        // mit AHV-Nummer zur Kontrolle durch die Eltern (#1081, AH4, Auflage 2758): gleiche Grenzen wie die Anzeige
        $number = $request->boolean('ahv');
        $shown = $number && self::socialSecurityNumberShown(TransitionSession::access($request), $student);
        if ($number) {
            abort_unless($output === Output::Document && self::confirmationSheet(TransitionSession::access($request), $student), 404);
            if ($shown && FormsV8::printsSocialSecurityNumber($student, $guardian)) {
                ReadLog::socialSecurityNumbers('pdf', [$student->id], $student->transition_round_id);
            }
        }
        ReadLog::personalData('pdf', [$student->id], $student->transition_round_id);

        return $pdf->personalData($student, new FormView(
            nationality: TransitionFormService::originOpen($student),
            guardian: $guardian,
            output: $output,
            socialSecurityNumber: $number,
            // fehlend, gesperrt und Nachtrag in Prüfung sehen gleich aus
            withoutNumber: ! $shown,
        ));
    }

    /**
     * Digitale Unterschrift (#16): Empfänger:innen je Dokument (erst nach dem Abschluss, nur dieses Kind der eigenen
     * Klasse, Auflage 162) und Stand. Ausserhalb Produktion gehen alle Einladungen an die Test-Empfänger:in.
     *
     * @return array<string, mixed>
     */
    private function signatureProps(Request $request, TransitionStudent $student): array
    {
        $submitted = $student->form?->submitted_at !== null;
        $plan = $submitted ? $this->signatures->plan($student, TransitionSession::access($request)->teacher()) : [];
        $status = SignatureWorkflow::summary($student);
        $schoolForm = SchoolModel::schoolFormFor($student);

        return [
            // Deepsign ist eine Option (#347): aus = kein Abschnitt «Digitale Unterschrift»
            'available' => $submitted && Features::deepsign(),
            'test_mode' => ! app()->environment('production'),
            'documents' => array_map(fn (string $kind): array => [
                'kind' => $kind,
                'label' => SignatureWorkflow::kindLabel($kind, $schoolForm),
                'recipients' => array_map(fn (array $r): array => [
                    'role_label' => $r['role_label'],
                    'name' => $r['name'],
                    'email' => $r['email'],
                ], $plan[$kind]['recipients'] ?? []),
                'problems' => $plan[$kind]['problems'] ?? [],
                'includes_second_stage' => $plan[$kind]['includes_second_stage'] ?? false,
                'status' => $status[$kind]['status'],
                'status_label' => $status[$kind]['status_label'],
                'failure' => $status[$kind]['failure'],
                'active' => $status[$kind]['active'],
                'onsite_signed_on' => $status[$kind]['onsite_signed_on'],
                'signees' => $status[$kind]['signees'],
            ], self::signatureKinds(TransitionSession::access($request), $student)),
        ];
    }

    /**
     * Unterschrift vor Ort (#201, Z4, U44): je Dokument die nötigen Personen und ihr Stand. Bild bzw. eingetippter Name
     * nur hier für die Klassenlehrperson der eigenen Klasse (keine eigene Bild-Adresse) und nur, solange das Unterschreiben
     * möglich ist (nach dem Abschluss, vor der Frist; sonst nur Stand und Datum, Auflage 607); die Rückseite nur mit
     * frischem Code und mit Leseprotokoll wie die Rückseite selbst.
     *
     * @return array<string, mixed>
     */
    private function onsiteProps(Request $request, TransitionStudent $student): array
    {
        $deadline = Deadline::forStudent($student);
        // Unterschriftsfeld vor Ort ist eine Option (#347): aus = kein Abschnitt
        $available = Features::onsiteSignature() && $student->form?->submitted_at !== null && ! Deadline::passed($deadline);
        $rows = OnsiteSignatures::of($student, true);
        $teacher = TransitionSession::access($request)->teacher();
        $specialNeedsAllowed = TransitionSession::specialNeedsAllowed($request);
        $status = SignatureWorkflow::summary($student);
        $documents = [];
        foreach (OnsiteSignatures::documents($student) as $document => $kind) {
            if ($document === DocumentCodes::SPECIAL_NEEDS && ! TransitionSession::access($request)->specialNeeds()) {
                continue;
            }
            $showContent = $available && ($document !== DocumentCodes::SPECIAL_NEEDS || $specialNeedsAllowed);
            if ($document === DocumentCodes::SPECIAL_NEEDS && $showContent && ($rows[$document] ?? []) !== []) {
                ReadLog::specialNeeds('detail', [$student->id], $student->transition_round_id);
            }
            $signers = [];
            foreach (OnsiteSignatures::signers($student, $document) as $role => $roleLabel) {
                $row = $rows[$document][$role] ?? null;
                $guardian = match ($role) {
                    OnsiteSignatures::GUARDIAN_1 => OnsiteSignatures::guardian($student, 1),
                    OnsiteSignatures::GUARDIAN_2 => OnsiteSignatures::guardian($student, 2),
                    default => null,
                };
                $image = $row !== null && $showContent ? $row->imageBytes() : null;
                $signers[] = [
                    'role' => $role,
                    'role_label' => $roleLabel,
                    'name' => match (true) {
                        $guardian !== null => trim($guardian->first_name.' '.$guardian->last_name),
                        // Zweitgespräch (#217): Namen nur aus dem ZE2 (Auflage 687)
                        in_array($role, [OnsiteSignatures::SECONDARY_TEACHER, OnsiteSignatures::SCHOOL_HEAD], true) => OnsiteSignatures::secondTalkName($student, $role),
                        default => trim($teacher->given_name.' '.$teacher->family_name),
                    },
                    'signed' => $row !== null,
                    'signed_at' => $row?->signed_at->toIso8601String(),
                    'lock_version' => $row?->lock_version,
                    'image' => $image !== null ? 'data:image/png;base64,'.base64_encode($image) : null,
                    'typed_name' => $row !== null && $showContent ? $row->typedName() : null,
                ];
            }
            $completed = OnsiteSignatures::completedAt($student, $document);
            $documents[] = [
                'document' => $document,
                'label' => DocumentCodes::LABELS[$document],
                'completed_at' => $completed?->toIso8601String(),
                'form_version' => $available ? self::formVersion($student, $document) : null,
                'signed_elsewhere' => PaperConfirmation::confirmedOn($student, $document) !== null
                    || in_array($status[$kind]['status'] ?? null, ['completed', 'stored'], true),
                'needs_completion' => $document === DocumentCodes::SPECIAL_NEEDS && $student->form?->special_needs_completed_at === null,
                'code_needed' => $document === DocumentCodes::SPECIAL_NEEDS && ! $specialNeedsAllowed,
                'signers' => $signers,
                // warum es bei zwei erfassten Personen beide Unterschriften braucht (#831), sonst null
                'attendance_note' => Attendance::note($student, $document),
                // Verzicht auf das Gespräch (#879): nur mit Deepsign
                'digital_only' => TalkWaiver::digitalOnly($student, $document) ? TalkWaiver::DIGITAL_ONLY : null,
            ];
        }

        return [
            'available' => $available,
            'legal_note' => DigitalSignature::onsiteNote(in_array(DocumentCodes::SPECIAL_NEEDS, array_column($documents, 'document'), true)),
            'parent_info' => OnsiteSignatures::PARENT_INFO.($student->placementDecisions->contains(fn (PlacementDecision $d): bool => Attendance::present($d) !== null) ? ' '.Attendance::PARENT_INFO : ''),
            'second_talk_info' => OnsiteSignatures::SECOND_TALK_INFO,
            'documents' => $documents,
        ];
    }

    /** Fassung von Formular und Rechtsgrundlagen, die jetzt unterschrieben würde (#933, #832, Auflage 2340); nur Formulare V8. */
    private static function formVersion(TransitionStudent $student, string $document): ?string
    {
        if (! SchoolModel::v8For($student)) {
            return null;
        }
        try {
            return (new FormsV8)->shown($student, $document);
        } catch (FormTemplateWithdrawn) {
            return null;
        }
    }

    /** @return list<string> Dokumente zur Unterschrift; die Rückseite nur mit einem Link (Auflage 1540) */
    public static function signatureKinds(TeacherAccess $access, TransitionStudent $student): array
    {
        return array_values(array_filter(SignatureWorkflow::kinds($student), fn (string $kind): bool => $access->specialNeeds() || $kind !== SignatureRequest::KIND_SPECIAL_NEEDS));
    }

    /**
     * BOLA: nur Kinder der Klasse des eigenen Links; sonst 404 ohne Hinweis. Kinder «nicht eintretend» (#67, U31): kein
     * Formular und kein PDF mehr (404).
     */
    public static function authorizeStudent(Request $request, TransitionStudent $student): void
    {
        if ($student->transition_class_id !== TransitionSession::access($request)->classId() || $student->not_entering_at !== null) {
            abort(404);
        }
    }

    /** Nicht abgeschlossen und Frist nicht abgelaufen (D4, H1); sonst Meldung ohne Speichern. */
    public static function assertOpen(TransitionStudent $student): void
    {
        if ($student->form?->submitted_at !== null) {
            throw ValidationException::withMessages(['form' => 'Das Formular ist abgeschlossen. Änderungen sind nur über die Verwaltung möglich.']);
        }
        $deadline = Deadline::forStudent($student);
        if (Deadline::passed($deadline)) {
            throw ValidationException::withMessages(['form' => Deadline::lockedMessage($deadline)]);
        }
    }

    /** @return array<string, mixed> */
    private function rules(SchoolModel $model, TransitionStudent $student, bool $protected): array
    {
        $specialNeedsPage = $model->specialNeedsPage && $protected;
        $decision = fn (string $prefix): array => [
            // Abteilungen und Niveaus aus dem Sek-Modell der Einschulung (#124)
            $prefix.'.division' => ['nullable', Rule::in($model->divisionValues())],
            $prefix.'.levels' => $model->hasLevels() ? ['nullable', 'array:'.implode(',', $model->subjectValues())] : ['prohibited'],
            $prefix.'.levels.*' => ['nullable', Rule::in($model->levelValues())],
            $prefix.'.decided_place' => ['nullable', 'string', 'max:100'],
            $prefix.'.decided_on' => ['nullable', 'date_format:Y-m-d'],
            $prefix.'.conversation_held_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            $prefix.'.conversation_place' => ['nullable', 'string', 'max:100'],
            // wer von zwei erfassten Personen am Gespräch war (#831)
            $prefix.'.guardians_present' => ['nullable', 'array', 'max:2'],
            $prefix.'.guardians_present.*' => ['integer', 'distinct', Rule::in([1, 2])],
            $prefix.'.conversation_remark' => ['nullable', 'string', 'max:500'],
            $prefix.'.parent_consent' => ['nullable', Rule::enum(ParentConsent::class)],
            $prefix.'.parents_declared_place' => ['nullable', 'string', 'max:100'],
            $prefix.'.parents_declared_on' => ['nullable', 'date_format:Y-m-d'],
        ];

        return [
            'lock_version' => ['required', 'integer', 'min:0'],
            'personal' => ['required', 'array'],
            'personal.family_name' => ['required', 'string', 'max:100'],
            'personal.given_name' => ['required', 'string', 'max:100'],
            'personal.born_on' => ['required', 'date_format:Y-m-d'],
            // nie über das Formular (RS11); eigener Endpunkt recordSocialSecurityNumber()
            'personal.social_security_number' => ['prohibited'],
            'personal.nationality_code' => ['nullable', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'personal.first_language_code' => ['nullable', 'string', 'regex:/^[A-Za-z]{2,3}$/'],
            'personal.street_address' => ['nullable', 'string', 'max:200'],
            'personal.postal_code' => ['nullable', 'string', 'max:10'],
            'personal.locality' => ['nullable', 'string', 'max:100'],
            'personal.phone' => ['nullable', 'string', 'max:40'],
            'personal.reviewed' => ['boolean'],
            // fehlt der Block (Seite noch offen aus einer früheren Version), bleibt alles, wie es ist
            'schooling' => ['sometimes', 'array:reviewed,'.implode(',', TransitionFormService::SCHOOLING)],
            'schooling.reviewed' => ['boolean'],
            'schooling.external_school' => ['nullable', 'string', 'max:120'],
            'schooling.previous_school_location' => ['nullable', 'string', 'max:120'],
            'schooling.entry_on' => ['nullable', 'date_format:Y-m-d'],
            'schooling.kindergarten_entry_on' => ['nullable', 'date_format:Y-m-d'],
            'data_checked' => ['sometimes', 'boolean'],
            // Zusatzformular «erforderlich» (Z7, #202) nur, wenn die Einschulung die Rückseite verwendet
            'special_needs_required' => $specialNeedsPage ? ['sometimes', 'boolean'] : ['prohibited'],
            'special_needs_discard' => $specialNeedsPage ? ['sometimes', 'boolean'] : ['prohibited'],
            // höchstens zwei Erziehungsberechtigte (Position 1 und 2)
            'guardians' => ['nullable', 'array:1,2'],
            'guardians.*.authority' => ['nullable', Rule::enum(GuardianAuthority::class)],
            'guardians.*.relationship_type' => ['nullable', Rule::enum(RelationshipType::class)],
            'guardians.*.last_name' => ['nullable', 'string', 'max:100'],
            'guardians.*.first_name' => ['nullable', 'string', 'max:100'],
            'guardians.*.email' => ['nullable', 'email', 'max:254'],
            'guardians.*.mobile_phone' => ['nullable', 'string', 'max:40'],
            'ze1' => ['nullable', 'array'],
            // nur auf dem Formular der Sekundarschule (#124, M6)
            'ze1.is_registered_gymnasium' => $model->schoolForm ? ['boolean'] : ['prohibited'],
            'ze1.is_registered_private_school' => $model->schoolForm ? ['boolean'] : ['prohibited'],
            // Sportschule (#324, U67)
            'ze1.is_registered_sport_school' => $model->schoolForm ? ['boolean'] : ['prohibited'],
            // «Weitere Beilagen vorhanden» (#825), nur auf dem ZE1 V8
            'ze1.has_attachments' => SchoolModel::v8For($student) ? ['boolean'] : ['prohibited'],
            // Abteilungswunsch der Eltern (#214): nur Abteilung, keine Begründung; geleert ausser bei «nicht einverstanden»
            'ze1.parent_division' => ['nullable', Rule::in($model->divisionValues()), function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== null && $value === request()->input('ze1.division')) {
                    $fail('Der Wunsch der Eltern entspricht dem Antrag. Bitte «Keine Angabe» wählen.');
                }
            }],
            'ze2' => ['nullable', 'array'],
            'ze2.secondary_teacher_name' => ['nullable', 'string', 'max:200'],
            'ze2.school_head_name' => ['nullable', 'string', 'max:200'],
            // ZE2 über Deepsign (E3): Adressen für die Einladung zur Unterschrift
            'ze2.secondary_teacher_email' => ['nullable', 'email', 'max:254'],
            'ze2.school_head_email' => ['nullable', 'email', 'max:254', function (string $attribute, mixed $value, Closure $fail) use ($student): void {
                // immer die Schulleitung der Primarschule (#735): nur Adressen ihrer Schulgemeinde
                if (is_string($value) && trim($value) !== '' && ! PrimarySchoolHeads::allowsSecondTalk($student, $value)) {
                    $domains = PrimarySchoolHeads::domains($student);
                    $fail('Bitte die dienstliche Adresse der Schulleitung der Primarschule eintragen.'.($domains !== [] ? ' Erlaubt: '.implode(', ', $domains).'.' : ''));
                }
            }],
            // Aktennotiz zum Zweitgespräch (#325, U68, Auflage 1234): höchstens 1000 Zeichen
            'ze2.file_note' => ['nullable', 'string', 'max:1000'],
        ] + ($model->schoolForm ? [
            'remarks' => ['nullable', 'array'],
            'remarks.remarks' => ['nullable', 'string', 'max:500'],
            'remarks.remarks_signed_place' => ['nullable', 'string', 'max:100'],
            'remarks.remarks_signed_on' => ['nullable', 'date_format:Y-m-d'],
        ] : ['remarks' => ['prohibited']]) + $decision('ze1') + $decision('ze2') + ProcessFields::rules($student->form);
    }

    /** Eigener Wert der Klassenlehrperson, sonst der Vorschlag aus der Planung (#114). */
    private static function filled(?string $own, ?string $planned): string
    {
        return trim((string) $own) !== '' ? (string) $own : (string) $planned;
    }

    /** @return array<string, string> */
    private function guardianProps(?TransitionGuardian $guardian): array
    {
        return [
            'authority' => $guardian->authority->value ?? GuardianAuthority::Parental->value,
            'relationship_type' => $guardian?->relationship_type->value ?? '',
            'last_name' => $guardian->last_name ?? '',
            'first_name' => $guardian->first_name ?? '',
            'email' => $guardian->email ?? '',
            'mobile_phone' => $guardian->mobile_phone ?? '',
        ];
    }

    /**
     * Provisorische Zuteilung der KLP (#288, Auflage 1104): nur als Angebot im Schritt ZE1 («Übernehmen»); der ZE1 wird
     * erst gefüllt, wenn die KLP übernimmt und speichert. Null, wenn keine besteht oder der ZE1 schon eine Abteilung hat.
     *
     * @return array{division: string, levels: object}|null
     */
    private static function proposal(TransitionStudent $student, ?PlacementDecision $first): ?array
    {
        $proposal = ProvisionalPlacements::editable($student, $first)
            ? ProvisionalPlacement::query()->where('transition_student_id', $student->id)->first() : null;

        return $proposal === null ? null : ['division' => $proposal->division ?? '', 'levels' => (object) ($proposal->levels ?? [])];
    }

    /** @return array<string, mixed> */
    private function decisionProps(?PlacementDecision $decision, bool $further): array
    {
        return [
            'division' => $decision->division ?? '',
            'levels' => (object) ($decision->levels ?? []),
            'decided_place' => $decision->decided_place ?? '',
            'decided_on' => $decision?->decided_on?->toDateString() ?? '',
            'conversation_held_on' => $decision?->conversation_held_on?->toDateString() ?? '',
            'conversation_place' => $decision->conversation_place ?? '',
            'conversation_remark' => $further ? ($decision->conversation_remark ?? '') : '',
            'guardians_present' => Attendance::present($decision) ?? [],
            // nur am ZE2 gespeichert (#325); die KLP sieht sie nur über ihren gültigen Link der eigenen Klasse
            'file_note' => $further && $decision?->stage === 2 ? ($decision->file_note ?? '') : '',
            'parent_consent' => $decision->parent_consent ?? '',
            'parents_declared_place' => $decision->parents_declared_place ?? '',
            'parents_declared_on' => $decision?->parents_declared_on?->toDateString() ?? '',
        ];
    }
}
