<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\ParentAccess;
use App\Models\ParentPendingSubmission;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Access\TransitionSession;
use App\Transition\Form\FormPdf;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Parents\Letter\ParentLetterPdf;
use App\Transition\Parents\Pending\PendingInbox;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Slots\ConversationSlots;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seite «Eltern» der Klassenlehrperson (#224 E1, Menüpunkt `/uebertritt/eltern`): je Kind der eigenen Klasse und je
 * erziehungsberechtigte Person der Stand des Elternzugangs und die Aktionen Bestätigung anfordern, Zugang senden,
 * Brief (PDF), Neuer Code, Widerrufen und Vermerk «kein Elternzugang». Nur Kinder der eigenen Klasse (BOLA wie das
 * Formular, sonst 404), nur mit eingeschaltetem Elternzugang (Middleware, sonst 404). Dazu Einladungen zum Gespräch
 * (#226 E3: je Kind, ganze Klasse mit Vorschau, Sammelbrief) und der Stand der Angaben (#225 E2).
 */
class ParentAccessController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $class = TransitionSession::access($request)->transitionClass();
        $students = $class->students()->entering()->with(['guardians', 'parentAccesses', 'conversationAppointment'])
            ->orderBy('family_name')->orderBy('given_name')->get();
        // je Klasse vorab geladen (keine Abfrage je Kind): Zugänge, Stand der Angaben, Vorinformation
        $ids = array_values($students->map(fn (TransitionStudent $s): string => $s->id)->all());
        $accesses = ParentAccess::query()->whereIn('transition_student_id', $ids)->get()->keyBy('transition_guardian_id');
        $reports = ParentReports::teacherStatuses($ids);
        $preinfo = ParentPreinformation::summaries($ids);
        $invitations = $students->mapWithKeys(fn (TransitionStudent $student): array => [$student->id => ParentInvitations::state($student, $accesses)]);

        return Inertia::render('uebertritt/eltern', [
            'class' => ['name' => $class->name, 'school' => $class->school->name],
            // freie, freigegebene Zeitfenster (#227): ohne sie ist «Wahl online» keine Option (Spalte, Vorschau, Mail)
            'free_slots' => ConversationSlots::freeCount($class),
            // Text der Einladung und Freigabe der provisorischen Zuteilung (#291 L5, #294 L8)
            'info' => ParentInfoController::props($class),
            // «Alle anfragen» (#682): Personen, bei denen die Anfrage zur Bestätigung noch fehlt
            'confirmable' => $students->sum(fn (TransitionStudent $student): int => $student->guardians
                ->filter(fn (TransitionGuardian $g): bool => EmailConfirmations::requestable($accesses->get($g->id), $g))->count()),
            // Vorschau «Alle einladen» (#226 E3): nur Zahlen
            'preview' => [
                'children' => $invitations->filter(fn (array $i): bool => $i['mails'] > 0)->count(),
                'mails' => $invitations->sum('mails'),
                'letters' => $invitations->sum('letters'),
                'code_letters' => $invitations->sum('code_letters'),
                // Briefe, deren Code «Neue Codes» ersetzt
                'codes_printed' => $students->sum(fn (TransitionStudent $student): int => $student->guardians
                    ->filter(fn (TransitionGuardian $g): bool => $accesses->get($g->id)?->code_hash !== null
                        && ParentInvitations::classLetter($accesses->get($g->id), $g, true) === 'code')->count()),
            ],
            // Wortlaut, den die Klassenlehrperson für die Anmeldung ohne Brief bestätigt (#745); null = nicht eingeschaltet
            'without_letter_statement' => LoginWithoutLetter::allowed() ? LoginWithoutLetter::STATEMENT : null,
            // ohne Brief gesendet, gilt erst nach der Bestätigung (#1046)
            'pending' => PendingInbox::teacher($ids),
            'pending_statement' => PendingSubmissions::STATEMENT,
            'students' => $students->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                // Einladung (#226 E3): nicht eingeladen / eingeladen am / Termin seither geändert
                'invitation' => $invitations->get($student->id),
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'has_appointment' => $student->conversationAppointment !== null,
                // Angaben (#225 E2, O8): nur «bestätigt am» und «Korrektur offen», nie der Inhalt
                'reports' => $reports[$student->id],
                // Vorinformation (#228 E5, Auflage 743): Stand je Kind, bei Widerspruch «Gespräch verlangt», ohne wer
                'preinfo' => $preinfo[$student->id],
                'guardians' => $student->guardians->map(fn (TransitionGuardian $guardian): array => [
                    'id' => $guardian->id,
                    'position' => $guardian->position,
                    'name' => trim(($guardian->first_name ?? '').' '.$guardian->last_name),
                ] + ParentAccessService::status($accesses->get($guardian->id), $guardian)
                    + self::withoutLetter($accesses->get($guardian->id), $guardian))->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function confirm(Request $request, TransitionGuardian $guardian, EmailConfirmations $confirmations): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $confirmations->request($guardian, $this->actor($request));

        return back()->with('status', 'Die Bestätigung ist an die E-Mail-Adresse unterwegs.');
    }

    /** Bestätigung bei allen noch nicht angefragten Personen der Klasse anfordern (#682, nach der Vorschau mit der Anzahl). */
    public function confirmAll(Request $request, EmailConfirmations $confirmations): RedirectResponse
    {
        $class = TransitionSession::access($request)->transitionClass();
        $students = $class->students()->entering()->with(['guardians', 'round'])->get();
        $accesses = ParentAccess::query()->whereIn('transition_student_id', $students->pluck('id'))->get()->keyBy('transition_guardian_id')->toBase();
        ['mails' => $mails, 'skipped' => $skipped] = $confirmations->requestMany($students, $accesses, $this->actor($request));
        if ($mails === 0) {
            throw ValidationException::withMessages(['parent_access' => $skipped === 0
                ? 'In der Klasse ist keine Anfrage mehr offen: Alle E-Mail-Adressen sind bestätigt oder angefragt.'
                : 'Es wurde keine Anfrage gesendet. Bitte versuchen Sie es später noch einmal.']);
        }

        return back()->with('status', ($mails === 1 ? 'Die Anfrage ist unterwegs (1 E-Mail).' : "Die Anfragen sind unterwegs ({$mails} E-Mails).")
            .($skipped > 0 ? " Übersprungen: {$skipped}. Bitte später bei diesen Personen einzeln anfordern." : ''));
    }

    public function send(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $accesses->sendLink($guardian, $this->actor($request));

        return back()->with('status', 'Der Link zum Elternzugang ist unterwegs. Ein früherer Link gilt nicht mehr.');
    }

    /**
     * Brief als PDF (mit `fetch`, Antwort nie zwischengespeichert). Mit bestätigter Adresse mit neuem Code (besteht
     * schon einer, nur mit `new_code`: der alte Brief gilt dann nicht mehr), sonst ohne Code (kein Online-Zugang).
     * Neuer Code und PDF in einer Transaktion, die Antwort erst nach dem Commit: scheitert das PDF, bleibt der
     * bisherige Code gültig.
     */
    public function letter(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses, ParentLetterPdf $letter): Response
    {
        $this->authorizeGuardian($request, $guardian);
        $data = $request->validate(['new_code' => ['sometimes', 'boolean']]);
        // Vermerk «keine Zustellung» (#327, Auflagen 1236, 1861): auch kein Brief über die Klassenlehrperson
        if ($guardian->blocked()) {
            throw ValidationException::withMessages(['parent_access' => $guardian->blockedReason()]);
        }
        $access = ParentAccessService::find($guardian);
        if ($access?->revoked_at !== null) {
            throw ValidationException::withMessages(['parent_access' => ParentAccessService::REVOKED]);
        }
        $withCode = $access !== null && $access->no_access_at === null && ParentAccessService::confirmed($access, $guardian);
        $replace = (bool) ($data['new_code'] ?? false);
        $student = $guardian->student;
        $actor = $this->actor($request);
        $bytes = DB::transaction(function () use ($accesses, $letter, $guardian, $student, $access, $withCode, $replace, $actor): string {
            $code = $withCode ? $accesses->issueCode($guardian, $replace, $actor, $access) : null;

            return $letter->bytes($student, $guardian, $access, $code);
        });
        SecurityLog::record('parent_access.letter_printed', Organization::id(), [
            'student_id' => $student->id,
            'parent_access_id' => $access?->id,
            'with_code' => $withCode,
            'new_code' => $withCode && $replace,
        ], null, $this->actor($request));

        return FormPdf::download($bytes, ParentLetterPdf::FILENAME);
    }

    /** Einladung zum Gespräch an die bestätigten Personen eines Kindes (#226 E3). */
    public function invite(Request $request, TransitionStudent $student, ParentInvitations $invitations): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        $count = $invitations->invite($student, $this->actor($request));

        return back()->with('status', $count === 1 ? 'Die Einladung ist unterwegs (1 E-Mail).' : "Die Einladungen sind unterwegs ({$count} E-Mails).");
    }

    /** Ganze Klasse einladen (#226 E3, nach der Vorschau mit Anzahl Mails und Briefen). */
    public function inviteAll(Request $request, ParentInvitations $invitations): RedirectResponse
    {
        $class = TransitionSession::access($request)->transitionClass();
        $students = $class->students()->entering()->with(['guardians', 'conversationAppointment', 'round'])->get();
        ['mails' => $mails, 'skipped' => $skipped] = $invitations->inviteMany($students, $this->actor($request));
        if ($mails === 0 && $skipped === 0) {
            throw ValidationException::withMessages(['parent_access' => 'In der Klasse kann niemand eine Einladung per E-Mail erhalten: Die Adressen sind nicht bestätigt, oder die Anmeldung ohne Brief ist nicht möglich. Bitte Briefe drucken.']);
        }

        return back()->with('status', "Einladungen unterwegs: {$mails} E-Mails.".($skipped > 0 ? " {$skipped} Personen wurden übersprungen, weil für sie eben oder heute schon genug Mails ausgelöst wurden." : ''));
    }

    /**
     * Sammelbrief der Klasse als PDF (#226 E3): eine Seite je Person. Personen mit bestätigter Adresse erhalten einen
     * Brief mit Code; wer schon einen Brief hat, nur mit `new_code` (der alte Brief gilt dann nicht mehr). Personen ohne
     * bestätigte Adresse erhalten einen Brief ohne Code. Vermerk «kein Elternzugang» oder «keine Zustellung»: kein Brief
     * (`ParentInvitations::classLetter`, gleiche Regel wie die Vorschau). Neue Codes und PDF in einer Transaktion, die
     * Antwort erst nach dem Commit (scheitert das PDF, bleiben die bisherigen Codes gültig).
     */
    public function letters(Request $request, ParentAccessService $accesses, ParentLetterPdf $letter): Response
    {
        $replace = (bool) ($request->validate(['new_code' => ['sometimes', 'boolean']])['new_code'] ?? false);
        $class = TransitionSession::access($request)->transitionClass();
        $chosen = $this->classLetters($request, $replace);
        $actor = $this->actor($request);
        [$bytes, $count, $withCode] = DB::transaction(function () use ($chosen, $replace, $accesses, $letter, $actor): array {
            $letters = [];
            $withCode = 0;
            foreach ($chosen as ['student' => $student, 'guardian' => $guardian, 'access' => $access, 'kind' => $kind]) {
                $code = $kind === 'code' ? $accesses->issueCode($guardian, $replace, $actor, $access) : null;
                $withCode += $code !== null ? 1 : 0;
                $letters[] = ['student' => $student, 'guardian' => $guardian, 'access' => $access, 'code' => $code];
            }
            if ($letters === []) {
                throw ValidationException::withMessages(['parent_access' => 'Es ist kein Brief zu drucken. Für einen Nachdruck «Alle Briefe mit neuem Code» wählen; die bisherigen Briefe gelten dann nicht mehr.']);
            }

            return [$letter->classBytes($letters), count($letters), $withCode];
        });
        SecurityLog::record('parent_access.class_letters_printed', Organization::id(), [
            'class_id' => $class->id,
            'letters' => $count,
            'with_code' => $withCode,
            'new_code' => $replace,
        ], null, $this->actor($request));

        return FormPdf::download($bytes, ParentLetterPdf::CLASS_FILENAME);
    }

    public function revoke(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $access = ParentAccessService::find($guardian);
        if ($access !== null) {
            $accesses->revoke($access, $this->actor($request));
        }

        return back()->with('status', 'Zugang widerrufen. Link und Code gelten nicht mehr.');
    }

    /** Widerruf aufheben (#694): gibt noch keinen Zugang, macht aber Bestätigung, Link und Brief wieder möglich. */
    public function restore(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $access = ParentAccessService::find($guardian);
        if ($access !== null) {
            $accesses->restore($access, $this->actor($request));
        }

        return back()->with('status', 'Widerruf aufgehoben. Einen Zugang gibt es erst mit neuem Link und Code.');
    }

    /** Anmeldung mit oder ohne Brief (#745), je Person einzeln; ohne Brief nur mit bestätigtem Wortlaut. */
    public function loginMode(Request $request, TransitionGuardian $guardian, LoginWithoutLetter $login, ParentAccessService $accesses): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $data = $request->validate([
            'mode' => ['required', Rule::in([LoginWithoutLetter::LETTER, LoginWithoutLetter::MAIL])],
            'statement' => ['exclude_unless:mode,'.LoginWithoutLetter::MAIL, 'accepted'],
            'knows_reset' => ['sometimes', 'boolean'],
        ], ['statement.accepted' => 'Bitte bestätigen Sie die Aussage.']);
        if ($data['mode'] === LoginWithoutLetter::MAIL) {
            $login->enable($guardian, (bool) ($data['knows_reset'] ?? false), $accesses, $this->actor($request));

            return back()->with('status', 'Anmeldung ohne Brief eingerichtet. Bitte senden Sie jetzt den Link.');
        }
        $access = ParentAccessService::find($guardian);
        if ($access !== null) {
            $login->disable($access, false, $accesses, $this->actor($request));
        }

        return back()->with('status', 'Auf Brief umgestellt. Bitte drucken Sie den Codebrief und senden Sie den Link neu.');
    }

    /** Eingabe ohne Brief bestätigen (#1046): nur mit dem bestätigten Wortlaut. */
    public function confirmSubmission(Request $request, ParentPendingSubmission $pending, PendingSubmissions $submissions): RedirectResponse
    {
        $this->authorizeSubmission($request, $pending);
        $request->validate(['statement' => ['accepted']], ['statement.accepted' => 'Bitte bestätigen Sie die Aussage.']);
        $submissions->confirm($pending, $this->actor($request));

        return back()->with('status', 'Bestätigt. Die Eingabe gilt jetzt.');
    }

    public function discardSubmission(Request $request, ParentPendingSubmission $pending, PendingSubmissions $submissions): RedirectResponse
    {
        $this->authorizeSubmission($request, $pending);
        $submissions->discard($pending, $this->actor($request));

        return back()->with('status', 'Verworfen. Die Eingabe gilt nicht und ist gelöscht.');
    }

    private function authorizeSubmission(Request $request, ParentPendingSubmission $pending): void
    {
        StudentController::authorizeStudent($request, $pending->student);
        abort_unless(in_array($pending->kind, PendingSubmissions::TEACHER, true), 404);
    }

    public function noAccess(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $accesses->setNoAccess($guardian, true, $this->actor($request));

        return back()->with('status', 'Vermerkt: kein Elternzugang für diese Person.');
    }

    /**
     * Für das Fenster «Ohne Brief anmelden» (#745): die ganze Adresse, damit die Klassenlehrperson sie mit der genannten vergleicht;
     * leer, wenn dieser Weg für die Person nicht möglich ist.
     *
     * @return array{without_letter_email: string|null, login_reset_on: string|null}
     */
    private static function withoutLetter(?ParentAccess $access, TransitionGuardian $guardian): array
    {
        $possible = LoginWithoutLetter::allowed() && $access !== null
            // nach 90 Tagen bestätigt die Klassenlehrperson den Weg neu
            && (! LoginWithoutLetter::applies($access) || LoginWithoutLetter::expired($access))
            && LoginWithoutLetter::problem($access, $guardian) === null;

        return [
            'without_letter_email' => $possible ? trim((string) $guardian->email) : null,
            'login_reset_on' => $possible ? $access->login_mode_reset_at?->copy()->setTimezone('Europe/Zurich')->toDateString() : null,
        ];
    }

    /** Vorschau eines Briefs (#837): ohne neuen Code; der bisherige Brief gilt weiter. */
    public function letterPreview(Request $request, TransitionGuardian $guardian, ParentLetterPdf $letter): Response
    {
        $this->authorizeGuardian($request, $guardian);
        $access = ParentAccessService::find($guardian);
        abort_if($guardian->blocked() || $access?->revoked_at !== null, 404);
        $this->logPreview($request, 1, ['student_id' => $guardian->transition_student_id, 'guardian_id' => $guardian->id, 'parent_access_id' => $access?->id]);

        return FormPdf::download($letter->previewBytes([[
            'student' => $guardian->student,
            'guardian' => $guardian,
            'access' => $access,
            'with_code' => $access !== null && $access->no_access_at === null && ParentAccessService::confirmed($access, $guardian),
        ]]), 'vorschau.pdf');
    }

    /** Vorschau der Briefe der Klasse (#837): dieselbe Auswahl wie beim Druck. */
    public function lettersPreview(Request $request, ParentLetterPdf $letter): Response
    {
        $letters = $this->classLetters($request, $request->boolean('neu'));
        abort_if($letters === [], 404);
        $this->logPreview($request, count($letters));

        return FormPdf::download($letter->previewBytes(array_map(fn (array $l): array => [
            'student' => $l['student'], 'guardian' => $l['guardian'], 'access' => $l['access'], 'with_code' => $l['kind'] === 'code',
        ], $letters)), 'vorschau.pdf');
    }

    /**
     * Briefe der Klasse in der Reihenfolge des Drucks.
     *
     * @return list<array{student: TransitionStudent, guardian: TransitionGuardian, access: ParentAccess|null, kind: string}>
     */
    private function classLetters(Request $request, bool $replace): array
    {
        $students = TransitionSession::access($request)->transitionClass()->students()->entering()->with(['guardians', 'conversationAppointment', 'round'])
            ->orderBy('family_name')->orderBy('given_name')->get();
        // Zugänge der Klasse vorab (keine Abfrage je Person)
        $known = ParentAccess::query()->whereIn('transition_student_id', $students->pluck('id'))->get()->keyBy('transition_guardian_id');
        $letters = [];
        foreach ($students as $student) {
            foreach ($student->guardians->sortBy('position') as $guardian) {
                $guardian->setRelation('student', $student);
                /** @var ParentAccess|null $access */
                $access = $known->get($guardian->id);
                $kind = ParentInvitations::classLetter($access, $guardian, $replace);
                if ($kind !== null) {
                    $letters[] = ['student' => $student, 'guardian' => $guardian, 'access' => $access, 'kind' => $kind];
                }
            }
        }

        return $letters;
    }

    /** @param  array<string, string|null>  $person  bei einem einzelnen Brief */
    private function logPreview(Request $request, int $letters, array $person = []): void
    {
        SecurityLog::record('parent_access.letters_previewed', Organization::id(), [
            'class_id' => TransitionSession::access($request)->transitionClass()->id,
            'letters' => $letters,
        ] + $person, null, $this->actor($request));
    }

    /** Nur Personen von Kindern der eigenen Klasse, eintretend (BOLA); sonst 404. */
    private function authorizeGuardian(Request $request, TransitionGuardian $guardian): void
    {
        $student = $guardian->student;
        StudentController::authorizeStudent($request, $student);
    }

    private function actor(Request $request): Actor
    {
        return TransitionSession::access($request)->actor();
    }
}
