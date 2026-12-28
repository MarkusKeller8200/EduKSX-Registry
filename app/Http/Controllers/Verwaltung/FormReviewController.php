<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Form\FormReviewQueue;
use App\Transition\Form\FormReviewService;
use App\Transition\ReadLog;
use App\Transition\ReopenReason;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zuteilungsentscheid 1 als Prüfliste der Sek-Verwaltung (#113, Plan P1 E3, E4, E8; #691): eingereichte Formulare je
 * Einschulung mit Prüfstatus, ohne Inhalte. «Geprüft» setzen und zurücknehmen, «Rückfrage» (= wieder öffnen mit Grund
 * aus fester Auswahl, ohne Mail, Auflagen 240, 241); im Prüfmodus folgt danach das nächste Formular der Auswahl. Lesen
 * mit placement_decisions.read, setzen mit transition_rounds.write. Jeder Aufruf der Liste kommt ins Leseprotokoll
 * (Kontext «list», nur Anzahl).
 */
class FormReviewController extends Controller
{
    public function index(Request $request, TransitionRound $round): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        $queue = FormReviewQueue::first($user, $round);
        // Leseprotokoll wie bei der Klassenansicht: Liste mit Stand je Kind, nur Anzahl (Auflagen 14, 47; Review P1)
        ReadLog::placementDecisions('list', $queue->students()->pluck('id')->values()->all(), $round->id);

        return Inertia::render('verwaltung/runden/pruefstand', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'closed' => $round->isClosed()],
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->get()
                ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            'selection' => $queue->selection(['liste' => $queue->key()] + $request->query()),
            'students' => $queue->rows(),
        ]);
    }

    public function store(Request $request, TransitionStudent $student, FormReviewService $reviews): RedirectResponse
    {
        $data = $request->validate([
            'result' => ['required', Rule::in(['reviewed', 'unreviewed', 'query'])],
            'reason' => ['required_if:result,query', 'nullable', 'string', Rule::enum(ReopenReason::class)],
            // angezeigter Stand (Auflage 1904)
            'version' => ['required_unless:result,unreviewed', 'nullable', 'string', 'max:64'],
            // Prüfmodus (#691): Auswahl der Liste, nur IDs, Status und Sortierung
            'selection' => ['nullable', 'array:gemeinde,schulhaus,klasse,status,sortierung,liste'],
        ], [
            'reason.required_if' => 'Bitte einen Grund auswählen.',
            'version.required_unless' => 'Bitte die Seite neu laden.',
            'reason.enum' => 'Bitte einen Grund aus der Liste auswählen.',
        ]);
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        $student->loadMissing(['form', 'round']);
        $version = (string) ($data['version'] ?? '');
        // vor der Prüfung bestimmt: Danach hätte das Kind in der Reihenfolge schon einen anderen Platz
        $target = $data['result'] === 'unreviewed' ? null : $this->target($user, $student, $data['selection'] ?? null);

        switch ($data['result']) {
            case 'reviewed':
                $reviews->review($student, $user, $version);

                return $this->proceed($target, 'Formular als geprüft markiert.', 'Voriges Formular als geprüft markiert.');
            case 'unreviewed':
                $reviews->withdraw($student);

                return back()->with('status', 'Prüfung zurückgenommen. Das Formular gilt wieder als ungeprüft.');
            default:
                $reviews->query($student, ReopenReason::from((string) $data['reason']), $user, $version);

                // keine Mail an die Klassenlehrperson (Auflage 240); sie sieht die Rückfrage bei diesem Kind
                return $this->proceed($target,
                    'Rückfrage gestellt: Das Formular ist wieder offen. Die Klassenlehrperson sieht die Rückfrage beim Kind.',
                    'Rückfrage zum vorigen Formular gestellt. Die Klassenlehrperson sieht sie beim Kind.');
        }
    }

    /**
     * Ziel im Prüfmodus: das nächste Formular der Auswahl, nach dem letzten die Liste; null = Seite bleibt. Der Prüfstand
     * anderer Kinder braucht das Leserecht (Auflage 1903).
     *
     * @param  array<array-key, mixed>|null  $input
     * @return array{url: string, last: bool}|null
     */
    private function target(User $user, TransitionStudent $student, ?array $input): ?array
    {
        if ($input === null || ! AccountRights::has($user, 'placement_decisions.read')) {
            return null;
        }
        $queue = FormReviewQueue::forReview($user, $student->round, $input['liste'] ?? null);
        $selection = $queue->selection($input);
        $next = $queue->next($student, $selection);

        return $next !== null
            ? ['url' => FormReviewQueue::studentUrl($next, $selection), 'last' => false]
            : ['url' => $queue->listUrl(['status' => null] + $selection), 'last' => true];
    }

    /** @param  array{url: string, last: bool}|null  $target */
    private function proceed(?array $target, string $here, string $moved): RedirectResponse
    {
        if ($target === null) {
            return back()->with('status', $here);
        }

        return redirect($target['url'])
            ->with('status', $moved.($target['last'] ? ' In dieser Auswahl ist nichts mehr zu prüfen.' : ''));
    }
}
