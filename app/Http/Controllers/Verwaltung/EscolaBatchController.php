<?php

namespace App\Http\Controllers\Verwaltung;

use App\Auth\TwoFactor;
use App\Escola\DryRunMarker;
use App\Escola\EscolaBatch;
use App\Escola\EscolaClient;
use App\Escola\EscolaRoundProgress;
use App\Escola\EscolaSession;
use App\Escola\EscolaSetup;
use App\Escola\EscolaTransfers;
use App\Escola\FormRightMissingException;
use App\Http\Controllers\Controller;
use App\Models\SignedDocument;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Throwable;

/**
 * Sammellauf je Einschulung (#116, Plan P4 Variante A, Datenschutz-Auflagen 270–273): Probelauf über alle bereiten
 * Kinder, Sammelbestätigung, Übertragung – mit EINER Escola-Anmeldung. Der Browser ruft je Kind einen Schritt auf
 * (JSON); der Server prüft je Kind neu (im Plan, gleiche Einschulung, eintretend, bestätigte Zuordnung, frischer
 * Probelauf, Sperre je Kind) und führt den Planstand (EscolaBatch). Antworten nur mit festen Feldern, ohne Ordner,
 * Dateinamen, Grössen und Tokens, nie zwischengespeichert (no-store). Nach dem letzten Kind der Übertragung, beim
 * Abbrechen und bei schweren Fehlern meldet der Server bei Escola ab.
 */
class EscolaBatchController extends Controller
{
    public function __construct(
        private readonly EscolaClient $client,
        private readonly EscolaSession $session,
        private readonly EscolaTransfers $transfers,
        private readonly DryRunMarker $marker,
    ) {}

    /** Übersicht der Einschulung: bereit, ohne Zuordnung, ohne signierte Dokumente, schon übertragen. */
    public function show(Request $request, TransitionRound $round): Response
    {
        $groups = [
            EscolaRoundProgress::STATE_READY => [],
            EscolaRoundProgress::STATE_WITHOUT_LINK => [],
            EscolaRoundProgress::STATE_WITHOUT_DOCUMENTS => [],
            EscolaRoundProgress::STATE_TRANSFERRED => [],
        ];
        $notEntering = 0;
        foreach (self::ordered(EscolaRoundProgress::students($round)->all()) as $student) {
            $state = EscolaRoundProgress::state($student);
            if ($state === EscolaRoundProgress::STATE_NOT_ENTERING) {
                $notEntering++;

                continue;
            }
            $groups[$state === EscolaRoundProgress::STATE_PARTIAL ? EscolaRoundProgress::STATE_READY : $state][] = [
                'id' => $student->id,
                'name' => $student->family_name.' '.$student->given_name,
                'class_name' => $student->className(),
            ];
        }
        // zuerst die Anmeldung prüfen: ist sie abgelaufen, endet damit auch der Lauf (Review #116)
        $escola = $this->session->summary($request);
        $batch = EscolaBatch::current($request);
        $other = $batch !== null && $batch['round_id'] !== $round->id
            ? TransitionRound::query()->find($batch['round_id'])
            : null;

        return Inertia::render('verwaltung/escola/sammellauf', [
            'escola' => $escola,
            'setup' => EscolaSetup::for($this->client),
            'round' => [
                'id' => $round->id,
                'name' => $round->name,
                'school_year' => $round->schoolYearLabel('lang'),
            ],
            'rounds' => EscolaPagesController::roundChoice(TransitionRound::query()->orderByDesc('school_year_start')->orderByDesc('created_at')->limit(10)->get()->all()),
            'ready' => $groups[EscolaRoundProgress::STATE_READY],
            'without_link' => $groups[EscolaRoundProgress::STATE_WITHOUT_LINK],
            'without_documents' => $groups[EscolaRoundProgress::STATE_WITHOUT_DOCUMENTS],
            'transferred' => $groups[EscolaRoundProgress::STATE_TRANSFERRED],
            'not_entering_count' => $notEntering,
            'progress' => EscolaRoundProgress::forRound($round)->toArray(),
            // Protokoll eines Laufs nur mit Recht für die Beilage (Auflage 2581)
            'batch_log' => EscolaPagesController::batchFilter($request),
            // laufender Lauf dieser Sitzung (z. B. nach dem Neuladen): nur Phase und Zahlen
            'batch' => $batch !== null && $batch['round_id'] === $round->id ? [
                'id' => $batch['id'],
                'phase' => $batch['phase'],
                'total' => count($batch['planned']),
                'done' => count($batch['done']),
            ] : null,
            // offener Lauf dieser Sitzung in einer anderen Einschulung: Link und Beenden anbieten
            'other_batch' => $batch !== null && $batch['round_id'] !== $round->id ? [
                'id' => $batch['id'],
                'round_id' => $batch['round_id'],
                'round_name' => $other?->name,
            ] : null,
        ]);
    }

    /** Lauf beginnen: Plan aus den bereiten Kindern, Sperre je Einschulung. */
    public function start(Request $request, TransitionRound $round): JsonResponse
    {
        if ($this->session->token($request) === null) {
            return self::problem('login_required', 409);
        }
        $running = EscolaBatch::current($request);
        if ($running !== null) {
            return $running['round_id'] === $round->id
                ? self::problem('batch_running', 409)
                : self::json(['error_code' => 'batch_running_other', 'error' => EscolaBatch::label('batch_running_other'), 'round_id' => $running['round_id']], 409);
        }
        // Auflage 278: der Lauf gilt bis zur kürzeren Frist (Escola-Anmeldung bzw. frischer zweiter Faktor, siehe
        // deadline()); der Browser startet kein Kind mehr kurz davor. Start nur mit mindestens 2 Minuten Frische.
        if ($this->freshUntil($request) - now()->getTimestamp() < 120) {
            return self::problem('two_factor_short', 423);
        }
        $planned = [];
        foreach (self::ordered(EscolaRoundProgress::students($round)->all()) as $student) {
            if (in_array(EscolaRoundProgress::state($student), [EscolaRoundProgress::STATE_READY, EscolaRoundProgress::STATE_PARTIAL], true)) {
                $planned[] = $student->id;
            }
        }
        if ($planned === []) {
            return self::problem('nothing_planned', 422);
        }
        $state = EscolaBatch::start($request, $round, $planned);
        if ($state === null) {
            return self::problem('batch_running', 409);
        }
        SecurityLog::record('escola.batch_started', Organization::id(), [
            'round_id' => $round->id,
            'batch_id' => $state['id'],
            'count' => count($planned),
        ]);

        return self::json([
            'batch_id' => $state['id'],
            'phase' => $state['phase'],
            'planned' => $planned,
            'expires_at' => $this->deadline($request),
        ]);
    }

    public function dryRun(Request $request, string $batch, TransitionStudent $student): JsonResponse
    {
        return $this->step($request, $batch, $student, EscolaBatch::PHASE_DRY_RUN);
    }

    /** Sammelbestätigung nach dem Probelauf über alle Kinder; an diesen Lauf gebunden (Auflage 271). */
    public function confirm(Request $request, string $batch): JsonResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bitte bestätigen, dass Sie den Probelauf geprüft haben.']);
        $state = EscolaBatch::current($request);
        if ($state === null || $state['id'] !== $batch) {
            return self::problem('batch_unknown', 409);
        }
        if ($state['phase'] !== EscolaBatch::PHASE_DRY_RUN) {
            return self::problem('wrong_phase', 409);
        }
        if (count($state['done']) < count($state['planned'])) {
            return self::problem('not_finished', 409);
        }
        $passed = array_values(array_filter($state['planned'], fn (string $id): bool => in_array($id, $state['passed'], true)));
        if ($passed === []) {
            return self::problem('nothing_to_transfer', 422);
        }
        SecurityLog::record('escola.batch_confirmed', Organization::id(), [
            'round_id' => $state['round_id'],
            'batch_id' => $state['id'],
            'count' => count($passed),
        ] + EscolaBatch::counts($state));
        $state['phase'] = EscolaBatch::PHASE_TRANSFER;
        $state['confirmed'] = true;
        $state['planned'] = $passed;
        $state['done'] = [];
        $state['counts'] = array_fill_keys(EscolaBatch::OUTCOMES, 0);
        $state['streak'] = ['code' => null, 'count' => 0];
        EscolaBatch::save($request, $state);

        return self::json([
            'batch_id' => $state['id'],
            'phase' => $state['phase'],
            'planned' => $passed,
            'expires_at' => $this->deadline($request),
        ]);
    }

    public function transfer(Request $request, string $batch, TransitionStudent $student): JsonResponse
    {
        return $this->step($request, $batch, $student, EscolaBatch::PHASE_TRANSFER);
    }

    /** Abbrechen bzw. Beenden: Escola-Anmeldung beenden, Planstand löschen, Sperre freigeben. */
    public function end(Request $request, string $batch): JsonResponse
    {
        $state = EscolaBatch::current($request);
        if ($state === null || $state['id'] !== $batch) {
            return self::json(['ended' => false]);
        }
        $complete = $state['phase'] === EscolaBatch::PHASE_TRANSFER && count($state['done']) >= count($state['planned']);
        $this->finish($request, $state, $complete ? 'finished' : 'aborted', $complete ? 'batch_finished' : 'batch_aborted');

        return self::json(['ended' => true]);
    }

    /**
     * Ein Kind im Lauf: Probelauf bzw. Übertragung. Prüft je Kind neu; kindbezogene Fehler überspringen das Kind,
     * schwere brechen ab (Auflage 272).
     */
    private function step(Request $request, string $batchId, TransitionStudent $student, string $phase): JsonResponse
    {
        $state = EscolaBatch::current($request);
        if ($state === null || $state['id'] !== $batchId) {
            return self::problem('batch_unknown', 409);
        }
        if ($state['phase'] !== $phase || ($phase === EscolaBatch::PHASE_TRANSFER && ! $state['confirmed'])) {
            return self::problem('wrong_phase', 409);
        }
        if (! in_array($student->id, $state['planned'], true)
            || $student->organization_id !== Organization::id()
            || $student->transition_round_id !== $state['round_id']) {
            return self::problem('not_in_plan', 409);
        }
        // doppelter Schritt (Neuladen, zweiter Klick): nichts mehr an Escola
        if (in_array($student->id, $state['done'], true)) {
            return $this->result($request, $student, 'already', null);
        }
        $token = $this->session->token($request);
        if ($token === null) {
            // Anmeldung abgelaufen (harte Frist, Auflage 270): Lauf endet (beim Ablauf meist schon mit end('expired'))
            if (EscolaBatch::pointer($request) !== null) {
                $this->finish($request, $state, 'expired', 'batch_error');
            }

            return $this->result($request, $student, 'failed', 'session_expired', fatal: true);
        }
        // «nicht eintretend» inzwischen gesetzt (#67): still überspringen, ohne Namen und Grund
        if ($student->not_entering_at !== null) {
            $this->advance($request, $state, $student, 'skipped', null);

            return $this->result($request, $student, 'skipped', null, anonymous: true, finished: $this->finishIfDone($request, $phase));
        }
        $skip = $this->precheck($request, $student, $phase);
        if ($skip !== null) {
            $outcome = $skip === 'already' ? 'already' : 'skipped';
            $code = $skip === 'already' ? null : $skip;

            return $this->outcome($request, $state, $student, $phase, $outcome, $code);
        }

        $lock = $phase === EscolaBatch::PHASE_TRANSFER ? Cache::lock('escola-transfer:'.$student->id, 300) : null;
        if ($lock !== null && ! $lock->get()) {
            // Einzelübertragung in einem anderen Fenster: nur dieses Kind überspringen
            return $this->outcome($request, $state, $student, $phase, 'skipped', 'busy');
        }
        try {
            $run = $this->transfers->run($token, $student, $this->user($request), $phase === EscolaBatch::PHASE_DRY_RUN, $state['id']);
        } catch (FormRightMissingException) {
            return $this->outcome($request, $state, $student, $phase, 'skipped', 'form_right_missing');
        } catch (InvalidArgumentException) {
            // Zuordnung oder Dokumente inzwischen geändert
            return $this->outcome($request, $state, $student, $phase, 'skipped', 'no_documents');
        } catch (Throwable $e) {
            $this->finish($request, $state, 'error', 'batch_error');

            throw $e;
        } finally {
            $lock?->release();
        }
        if ($run['ok']) {
            if ($phase === EscolaBatch::PHASE_DRY_RUN) {
                $this->marker->put($request, $student);
                $state['passed'][] = $student->id;
            } else {
                $this->marker->forget($request, $student);
            }

            return $this->outcome($request, $state, $student, $phase, 'ok', null);
        }
        $code = (string) $run['error'];

        return $this->outcome($request, $state, $student, $phase, $run['partial'] ? 'partial' : 'failed', $code);
    }

    /**
     * Neuprüfung vor dem Aufruf an Escola: null = weiter, sonst eigener Code bzw. «already».
     */
    private function precheck(Request $request, TransitionStudent $student, string $phase): ?string
    {
        if ($student->escola_student_id === null || $student->escola_link_confirmed_at === null) {
            return 'not_linked';
        }
        $documents = $this->transfers->documents($student);
        if ($documents === []) {
            return 'no_documents';
        }
        if (array_filter($documents, fn (SignedDocument $d): bool => $d->transferred_at === null) === []) {
            return 'already';
        }
        if ($phase === EscolaBatch::PHASE_TRANSFER && ! $this->marker->isFresh($request, $student)) {
            return 'dry_run_missing';
        }

        return null;
    }

    /**
     * Ergebnis eines Kindes verbuchen: schwerer Fehler → Abbruch und Abmelden; kindbezogen → Fehlerfolge zählen.
     *
     * @param  array<string, mixed>  $state
     */
    private function outcome(Request $request, array $state, TransitionStudent $student, string $phase, string $outcome, ?string $code): JsonResponse
    {
        if ($code !== null && EscolaBatch::isFatal($code)) {
            $state['counts'][$outcome] = (int) ($state['counts'][$outcome] ?? 0) + 1;
            $state['done'][] = $student->id;
            $this->finish($request, $state, 'error', 'batch_error');

            return $this->result($request, $student, $outcome, $code, fatal: true);
        }
        $state = $this->advance($request, $state, $student, $outcome, $code);
        if ($code !== null && $state['streak']['count'] >= EscolaBatch::STREAK_LIMIT) {
            $this->finish($request, $state, 'repeated_error', 'batch_error');

            return $this->result($request, $student, $outcome, $code, fatal: true);
        }

        return $this->result($request, $student, $outcome, $code, finished: $this->finishIfDone($request, $phase));
    }

    /**
     * Kind als erledigt vermerken, Zähler und Fehlerfolge nachführen.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function advance(Request $request, array $state, TransitionStudent $student, string $outcome, ?string $code): array
    {
        $state['done'][] = $student->id;
        $state['counts'][$outcome] = (int) ($state['counts'][$outcome] ?? 0) + 1;
        $streak = $state['streak'];
        $state['streak'] = $code === null
            ? ['code' => null, 'count' => 0]
            : ['code' => $code, 'count' => $streak['code'] === $code ? $streak['count'] + 1 : 1];
        EscolaBatch::save($request, $state);

        return $state;
    }

    /** Nach dem letzten Kind der Übertragung meldet der Server selbst bei Escola ab. */
    private function finishIfDone(Request $request, string $phase): bool
    {
        $state = EscolaBatch::current($request);
        if ($state === null || $phase !== EscolaBatch::PHASE_TRANSFER || count($state['done']) < count($state['planned'])) {
            return false;
        }
        $this->finish($request, $state, 'finished', 'batch_finished');

        return true;
    }

    /**
     * Lauf beenden: Ereignis nur mit Einschulung, Kennung, Zählern und festem Grund (Auflage 273), dann bei Escola
     * abmelden (löscht Planstand und gibt die Sperre frei).
     *
     * @param  array<string, mixed>  $state
     */
    private function finish(Request $request, array $state, string $reason, string $logoutReason): void
    {
        EscolaBatch::recordEnded($state, $reason);
        // zuerst den Lauf vergessen (kein zweites Ereignis), dann bei Escola abmelden
        EscolaBatch::forget($request);
        $this->session->end($request, $logoutReason);
    }

    /**
     * Antwort je Kind: nur feste Felder (Auflage 273). Abbruch wegen Fehlerfolge: Meldung des Codes mit Hinweis.
     */
    private function result(Request $request, TransitionStudent $student, string $outcome, ?string $code, bool $fatal = false, bool $anonymous = false, bool $finished = false): JsonResponse
    {
        return self::json([
            'student_id' => $student->id,
            'name' => $anonymous ? null : $student->family_name.' '.$student->given_name,
            'class_name' => $anonymous ? null : $student->className(),
            'outcome' => $outcome,
            'error_code' => $code,
            'error' => $fatal && $code !== null && ! EscolaBatch::isFatal($code)
                ? EscolaBatch::label($code).' '.EscolaBatch::LABELS['repeated_error']
                : EscolaBatch::label($code),
            'fatal' => $fatal,
            'finished' => $finished,
            'expires_at' => $this->deadline($request),
        ]);
    }

    /**
     * Reihenfolge: Klasse, Nachname, Vorname.
     *
     * @param  array<int, TransitionStudent>  $students
     * @return list<TransitionStudent>
     */
    private static function ordered(array $students): array
    {
        usort($students, fn (TransitionStudent $a, TransitionStudent $b): int => [$a->className(), $a->family_name, $a->given_name, $a->id]
            <=> [$b->className(), $b->family_name, $b->given_name, $b->id]);

        return $students;
    }

    private static function problem(string $code, int $status): JsonResponse
    {
        return self::json(['error_code' => $code, 'error' => EscolaBatch::label($code)], $status);
    }

    /** @param  array<string, mixed>  $data */
    private static function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-store, private']);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function freshUntil(Request $request): int
    {
        return TwoFactor::freshUntil($request, max(1, (int) config('registry.accounts.step_up_minutes', 10)));
    }

    /** Ende des Laufs (Auflage 278): die kürzere Frist von Escola-Anmeldung und frischem zweitem Faktor, ISO 8601. */
    private function deadline(Request $request): ?string
    {
        $escola = $this->session->expiresAt($request);
        if ($escola === null) {
            return null;
        }

        return date(DATE_ATOM, min($escola, $this->freshUntil($request)));
    }
}
