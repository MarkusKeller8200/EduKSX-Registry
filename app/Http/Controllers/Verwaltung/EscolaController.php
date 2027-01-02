<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Escola\DryRunMarker;
use App\Escola\EscolaClient;
use App\Escola\EscolaException;
use App\Escola\EscolaRoundProgress;
use App\Escola\EscolaSession;
use App\Escola\EscolaSetup;
use App\Escola\EscolaState;
use App\Escola\EscolaStudent;
use App\Escola\EscolaTransfers;
use App\Http\Controllers\Controller;
use App\Models\EscolaTransfer;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Handover\HandoverConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Verwaltung Sek › Escola (#17, Entscheid E4): signierte Dokumente ins Escola-Dossier übertragen. Nur mit
 * escola_transfers.write (vorerst nur admin) und frischem zweitem Faktor (Routen). Ablauf: bei Escola mit zweitem
 * Faktor anmelden (EscolaSession, Auflage 156), Kind zuordnen und bestätigen (Auflage 158), Probelauf, Übertragen,
 * bei Bedarf rückgängig machen (EscolaTransfers). Nach der Übertragung, bei Fehlern und nach 15 Minuten wird bei Escola
 * abgemeldet.
 *
 * Die Rückseite (K4) wird nur übertragen: Diese Seiten zeigen weder ihren Inhalt noch einen Download (U15, admin).
 * Ohne transition_students.read_special_needs zeigen sie auch nicht, ob es sie gibt (Z7, #202, Auflage 632): keine
 * Dokumentart «Rückseite» und keine Anzahl, die sie einschliesst, in Listen, Protokoll, Probelauf und «Escola-Entfernung
 * offen». Übertragen wird sie trotzdem mit den übrigen Dokumenten des Kindes (Rückmeldung je Kind).
 */
class EscolaController extends Controller
{
    public function __construct(
        private readonly EscolaClient $client,
        private readonly EscolaSession $session,
        private readonly EscolaTransfers $transfers,
        private readonly DryRunMarker $marker,
    ) {}

    public function index(Request $request): Response
    {
        $visible = self::visibleKinds($request);
        $students = TransitionStudent::query()->entering()
            ->whereHas('signatureRequests', fn ($q) => $q->where('status', 'stored')->whereIn('document_kind', $visible)->whereHas('signedDocument'))
            ->with(['transitionClass', 'form', 'guardians', 'signatureRequests' => fn ($q) => $q->where('status', 'stored')->whereIn('document_kind', $visible)
                // neueste Anfrage je Art zuerst, wie im Sammellauf
                ->orderByDesc('created_at')->orderByDesc('id')
                ->with(['signedDocument' => fn ($d) => $d->withoutContent()])])
            ->orderBy('family_name')->orderBy('given_name')->limit(500)->get();

        /** @var array<string, Collection<string, SignedDocument>> $documents */
        $documents = $students->mapWithKeys(fn (TransitionStudent $s): array => [$s->id => EscolaState::documents($s)])->all();
        // nur eine gesperrte Beilage: Das Kind steht nicht in der Liste (#1081)
        $students = $students->filter(fn (TransitionStudent $s): bool => $documents[$s->id]->isNotEmpty())->values();
        $failed = EscolaState::failedDocuments(collect($documents)->flatMap(fn (Collection $d): array => $d->pluck('id')->all())->values());
        $current = AllocationController::menuRound($request)?->id;

        return Inertia::render('verwaltung/escola/index', [
            'escola' => $this->session->summary($request),
            'setup' => EscolaSetup::for($this->client),
            'students' => $students->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                'name' => $student->family_name.' '.$student->given_name,
                'class_name' => $student->className(),
                'escola_student_id' => $student->escola_student_id,
                'documents' => $documents[$student->id]->count(),
                'transferred' => $documents[$student->id]->filter(fn (SignedDocument $d): bool => $d->transferred_at !== null)->count(),
                'state' => EscolaState::of($student, $documents[$student->id], $failed),
            ])->values()->all(),
            'removals' => $this->pendingRemovals($visible),
            // Sammellauf je Einschulung (#116): Link und Stand (nur Zahlen), zuerst die laufende
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->limit(10)->get()
                ->map(fn (TransitionRound $round): array => [
                    'id' => $round->id,
                    'name' => $round->name,
                    'current' => $round->id === $current,
                    'progress' => EscolaRoundProgress::forRound($round)->toArray(),
                    'linked' => TransitionStudent::query()->entering()->where('transition_round_id', $round->id)
                        ->whereNotNull('escola_student_id')->whereNotNull('escola_link_confirmed_at')->count(),
                ])->sortByDesc('current')->values()->all(),
        ]);
    }

    /**
     * «Escola-Entfernung offen» (#67, Plan P9, Auflage 193): Dateien von Kindern «nicht eintretend», die noch in Escola
     * liegen (übertragen oder nicht vermerkt mit Datei-ID). Nur K1 zur Zuordnung; erledigte verschwinden. Die Rückseite nur
     * mit dem Recht dafür (Z7, #202, Auflage 632; Entfernung durch SL/SHP: Auflage 653).
     *
     * @param  list<string>  $visible  sichtbare Dokumentarten
     * @return list<array{id: string, student: string, class_name: string, label: string, escola_student_id: int, status_label: string, performed_at: string}>
     */
    private function pendingRemovals(array $visible): array
    {
        return array_values(EscolaTransfer::query()->removable()->whereIn('document_kind', $visible)
            ->where(fn ($w) => $w->whereHas('student', fn ($q) => $q->notEntering())
                ->orWhere(fn ($k) => $k->where('document_kind', SignatureRequest::KIND_SPECIAL_NEEDS)->whereHas('student')))
            ->with(['student.transitionClass', 'student.form', 'student.guardians'])
            ->orderBy('performed_at')->get()
            // dazu die Beilage «Fördermassnahmen», sobald die Schule sie nicht (mehr) sehen darf (#1081, UT13), auch vor dem Löschen bei einem Rekurs
            ->filter(fn (EscolaTransfer $t): bool => $t->student?->not_entering_at !== null || ($t->student !== null && ! HandoverConsent::allows($t->student)))
            ->take(200)
            ->map(fn (EscolaTransfer $t): array => [
                'id' => $t->id,
                'student' => $t->student !== null ? $t->student->family_name.' '.$t->student->given_name : '–',
                'class_name' => $t->student?->className() ?? '–',
                'label' => EscolaTransfers::KIND_LABELS[$t->document_kind] ?? $t->document_kind,
                'escola_student_id' => $t->escola_student_id,
                'status_label' => $t->status === 'succeeded' ? 'übertragen' : 'übertragen, aber nicht vermerkt',
                'performed_at' => $t->performed_at->toIso8601String(),
            ])->all());
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
        ], [], ['username' => 'Benutzername', 'password' => 'Passwort']);
        try {
            $login = $this->client->login((string) $data['username'], (string) $data['password']);
        } catch (EscolaException $e) {
            throw ValidationException::withMessages(['username' => self::message($e)]);
        }
        $this->session->start($request, $login);

        return back()->with('status', $login->authenticated
            ? 'Bei Escola angemeldet.'
            : 'Bitte den Code des zweiten Faktors für Escola eingeben.');
    }

    public function method(Request $request): RedirectResponse
    {
        $data = $request->validate(['method' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_\-]+$/']]);
        $token = $this->pendingToken($request);
        try {
            $this->client->chooseMethod($token, (string) $data['method']);
        } catch (EscolaException $e) {
            throw ValidationException::withMessages(['code' => self::message($e)]);
        }

        return back()->with('status', 'Methode gewählt. Bitte den Code eingeben.');
    }

    public function code(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\s*\d{4,10}\s*$/']], ['code.regex' => 'Der Code besteht aus Ziffern.']);
        $token = $this->pendingToken($request);
        try {
            $ok = $this->client->verifyCode($token, trim((string) $data['code']));
        } catch (EscolaException $e) {
            if ($e->code() !== 'code_invalid') {
                $this->session->end($request, 'error');
            }

            throw ValidationException::withMessages(['code' => self::message($e)]);
        }
        if (! $ok) {
            throw ValidationException::withMessages(['code' => EscolaTransfers::ERROR_LABELS['code_invalid']]);
        }
        $this->session->markAuthenticated($request);

        return back()->with('status', 'Bei Escola angemeldet (höchstens '.EscolaSession::minutes().' Minuten).');
    }

    public function resend(Request $request): RedirectResponse
    {
        $token = $this->pendingToken($request);
        try {
            $this->client->resendCode($token);
        } catch (EscolaException $e) {
            throw ValidationException::withMessages(['code' => self::message($e)]);
        }

        return back()->with('status', 'Der Code wurde erneut gesendet.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->session->end($request, 'user');

        return back()->with('status', 'Bei Escola abgemeldet.');
    }

    public function student(Request $request, TransitionStudent $student): Response
    {
        return $this->studentPage($request, $student);
    }

    /** Treffer suchen (POST, damit Namen nicht in Adresszeile und Zugriffsprotokoll stehen; nichts wird gespeichert). */
    public function search(Request $request, TransitionStudent $student): Response|RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'escola_id' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ], [], ['name' => 'Nachname', 'escola_id' => 'Escola-ID']);
        $token = $this->session->token($request);
        if ($token === null) {
            return $this->needsLogin();
        }
        $name = isset($data['name']) && trim((string) $data['name']) !== '' ? trim((string) $data['name']) : null;
        $escolaId = isset($data['escola_id']) ? (int) $data['escola_id'] : null;
        try {
            $candidates = $this->transfers->candidates($token, $student, $name, $escolaId);
        } catch (EscolaException $e) {
            if ($e->code() !== 'not_allowed') {
                $this->session->end($request, 'error');
            }

            throw ValidationException::withMessages(['search' => self::message($e)]);
        }

        return $this->studentPage($request, $student, candidates: $candidates, searched: true);
    }

    public function confirm(Request $request, TransitionStudent $student): RedirectResponse
    {
        $data = $request->validate([
            'escola_id' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Bitte bestätigen, dass es sich um dasselbe Kind handelt.']);
        $token = $this->session->token($request);
        if ($token === null) {
            return $this->needsLogin();
        }
        try {
            $this->transfers->confirmLink($token, $student, (int) $data['escola_id'], $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['link' => $e->getMessage()]);
        } catch (EscolaException $e) {
            if (! in_array($e->code(), ['not_allowed', 'not_found'], true)) {
                $this->session->end($request, 'error');
            }

            throw ValidationException::withMessages(['link' => self::message($e)]);
        }
        $this->marker->forget($request, $student);

        return redirect()->route('verwaltung.escola.student', $student)->with('status', 'Zuordnung zu Escola bestätigt.');
    }

    /** Probelauf: prüft Ordner und Datei, schreibt nichts in Escola (nur das Protokoll in registry). */
    public function dryRun(Request $request, TransitionStudent $student): Response|RedirectResponse
    {
        $token = $this->session->token($request);
        if ($token === null) {
            return $this->needsLogin();
        }
        try {
            $result = $this->transfers->run($token, $student, $this->user($request), true);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['transfer' => $e->getMessage()]);
        }
        if ($result['ok']) {
            $this->marker->put($request, $student);
        } else {
            $this->session->end($request, 'error');
        }

        return $this->studentPage($request, $student, plan: self::visiblePlan($request, $result));
    }

    public function transfer(Request $request, TransitionStudent $student): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bitte die Übertragung bestätigen.']);
        $token = $this->session->token($request);
        if ($token === null) {
            return $this->needsLogin();
        }
        if (! $this->marker->isFresh($request, $student)) {
            throw ValidationException::withMessages(['transfer' => 'Bitte zuerst den Probelauf ausführen.']);
        }
        // Doppelklick bzw. zweite Person: je Kind höchstens eine Übertragung gleichzeitig
        $lock = Cache::lock('escola-transfer:'.$student->id, 300);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['transfer' => 'Die Übertragung für dieses Kind läuft bereits. Bitte das Ergebnis abwarten und die Seite neu laden.']);
        }
        try {
            $result = $this->transfers->run($token, $student, $this->user($request), false);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['transfer' => $e->getMessage()]);
        } finally {
            $lock->release();
            // Nach der Übertragung (auch bei Fehlern) bei Escola abmelden (Auflage 156)
            $this->marker->forget($request, $student);
            $this->session->end($request, 'transferred');
        }
        if (! $result['ok']) {
            throw ValidationException::withMessages(['transfer' => EscolaTransfers::ERROR_LABELS[$result['error'] ?? 'provider_error'] ?? EscolaTransfers::ERROR_LABELS['provider_error']]);
        }

        return redirect()->route('verwaltung.escola.student', $student)
            ->with('status', 'Ins Escola-Dossier übertragen. Die Escola-Anmeldung wurde beendet.');
    }

    public function undo(Request $request, EscolaTransfer $transfer): RedirectResponse
    {
        // Rückseite ohne Recht dafür: 404 ohne Hinweis (Z7, #202, Auflage 632). Entfernen geht auch ohne Ja der Eltern, gerade dann (#1081)
        abort_if($transfer->document_kind === SignatureRequest::KIND_SPECIAL_NEEDS && ! $this->user($request)->can('transition_students.read_special_needs'), 404);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bitte bestätigen, dass die Datei in Escola gelöscht wird.']);
        $token = $this->session->token($request);
        if ($token === null) {
            return $this->needsLogin();
        }
        try {
            $this->transfers->undo($token, $transfer, $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['transfer' => $e->getMessage()]);
        } catch (EscolaException $e) {
            $this->session->end($request, 'error');

            throw ValidationException::withMessages(['transfer' => self::message($e)]);
        }
        $this->session->end($request, 'undone');

        return back()->with('status', 'Übertragung rückgängig gemacht: Die Datei wurde in Escola gelöscht. Die Escola-Anmeldung wurde beendet.');
    }

    /**
     * Seite eines Kindes: Personalien K1 zum Abgleich, Zuordnung, Dokumente (ohne Inhalt und ohne Download),
     * Protokoll; Treffer bzw. Probelauf nur in dieser Antwort.
     *
     * @param  list<EscolaStudent>|null  $candidates
     * @param  array<string, mixed>|null  $plan
     */
    private function studentPage(Request $request, TransitionStudent $student, ?array $candidates = null, bool $searched = false, ?array $plan = null): Response
    {
        $student->loadMissing('transitionClass.school');
        $confirmedBy = $student->escola_link_confirmed_by_id !== null ? User::query()->find($student->escola_link_confirmed_by_id) : null;
        $visible = array_values(array_filter(self::visibleKinds($request), fn (string $kind): bool => $kind !== SignatureRequest::KIND_SPECIAL_NEEDS || HandoverConsent::allows($student)));
        $documents = $this->transfers->documents($student);
        // offene Dokumente aller Arten (auch die Rückseite, die mitübertragen wird); ohne Recht für die Rückseite nur ja/nein
        $pending = array_filter($documents, fn (SignedDocument $d): bool => $d->transferred_at === null) !== [];
        $documents = array_intersect_key($documents, array_flip($visible));
        $transfers = EscolaTransfer::query()->where('transition_student_id', $student->id)->whereIn('document_kind', $visible)
            ->orderByDesc('performed_at')->orderByDesc('created_at')->limit(30)->get();

        return Inertia::render('verwaltung/escola/kind', [
            'escola' => $this->session->summary($request),
            'setup' => EscolaSetup::for($this->client),
            'student' => [
                'id' => $student->id,
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'born_on' => $student->born_on->toDateString(),
                'class_name' => $student->className(),
                'school' => $student->schoolName(),
            ],
            'link' => $student->escola_student_id !== null ? [
                'escola_student_id' => $student->escola_student_id,
                'confirmed_at' => $student->escola_link_confirmed_at?->toIso8601String(),
                'confirmed_by' => $confirmedBy?->name,
            ] : null,
            'locked' => $this->transfers->hasActiveTransfers($student),
            // Zuteilungsentscheid 2 als eigenes Dokument nur, wenn es eines gibt (ohne Formular, bei Nichteinigung, #124)
            'documents' => array_map(fn (string $kind): array => [
                'kind' => $kind,
                'label' => EscolaTransfers::KIND_LABELS[$kind],
                'available' => isset($documents[$kind]),
                'transferred_at' => isset($documents[$kind]) ? $documents[$kind]->transferred_at?->toIso8601String() : null,
            ], array_values(array_filter($visible, fn (string $kind): bool => $kind !== SignatureRequest::KIND_SECOND_DECISION || isset($documents[$kind])))),
            // Probelauf und Übertragen anbieten: noch nicht übertragene Dokumente (ohne Art und Anzahl, Auflage 632)
            'pending' => $pending,
            'transfers' => $transfers->map(fn (EscolaTransfer $t): array => [
                'id' => $t->id,
                'label' => EscolaTransfers::KIND_LABELS[$t->document_kind] ?? $t->document_kind,
                'escola_student_id' => $t->escola_student_id,
                'dry_run' => $t->dry_run,
                'status' => $t->status,
                'status_label' => EscolaTransfer::STATUS_LABELS[$t->status] ?? $t->status,
                'error' => $t->error_code !== null ? (EscolaTransfers::ERROR_LABELS[$t->error_code] ?? null) : null,
                'performed_at' => $t->performed_at->toIso8601String(),
                'undone_at' => $t->undone_at?->toIso8601String(),
                // auch nicht vermerkte Dateien (not_recorded) lassen sich in Escola entfernen (#67, Auflage 193)
                'undoable' => $t->isRemovable(),
            ])->values()->all(),
            'candidates' => $candidates !== null ? array_map(fn (EscolaStudent $c): array => $c->toArray(), $candidates) : null,
            'searched' => $searched,
            'plan' => $plan,
            'dry_run_ready' => $this->marker->has($request, $student),
        ]);
    }

    /**
     * Dokumentarten, die die Person sehen darf: die Rückseite nur mit transition_students.read_special_needs (Z7, #202,
     * Auflage 632; admin hat das Recht nie, U15).
     *
     * @return list<string>
     */
    public static function visibleKinds(Request $request): array
    {
        $withSpecialNeeds = AccountRights::granted($request->user(), 'transition_students.read_special_needs');

        return $withSpecialNeeds ? SignatureRequest::KINDS : [SignatureRequest::KIND_FORM, SignatureRequest::KIND_SECOND_DECISION];
    }

    /**
     * Probelauf ohne Zeilen der Rückseite für Personen ohne das Recht dafür; Ergebnis und Meldung (ohne Dokumentart)
     * bleiben je Kind.
     *
     * @param  array{ok: bool, partial: bool, error: string|null, items: list<array<string, mixed>>}  $result
     * @return array{ok: bool, partial: bool, error: string|null, message: string|null, items: list<array<string, mixed>>}
     */
    private static function visiblePlan(Request $request, array $result): array
    {
        $visible = self::visibleKinds($request);

        return [
            'ok' => $result['ok'],
            'partial' => $result['partial'],
            'error' => $result['error'],
            'message' => $result['error'] !== null ? (EscolaTransfers::ERROR_LABELS[$result['error']] ?? EscolaTransfers::ERROR_LABELS['provider_error']) : null,
            'items' => array_values(array_filter($result['items'], fn (array $item): bool => in_array($item['kind'], $visible, true))),
        ];
    }

    private function pendingToken(Request $request): string
    {
        $token = $this->session->token($request, false);
        if ($token === null) {
            throw ValidationException::withMessages(['username' => EscolaTransfers::ERROR_LABELS['session_expired']]);
        }

        return $token;
    }

    private function needsLogin(): RedirectResponse
    {
        return back()->withErrors(['username' => 'Bitte zuerst bei Escola anmelden (höchstens '.EscolaSession::minutes().' Minuten).']);
    }

    private static function message(EscolaException $e): string
    {
        return EscolaTransfers::ERROR_LABELS[$e->code()] ?? EscolaTransfers::ERROR_LABELS['provider_error'];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
