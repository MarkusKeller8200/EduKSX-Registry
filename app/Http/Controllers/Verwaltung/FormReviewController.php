<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Form\FormReviewService;
use App\Transition\Form\ReviewState;
use App\Transition\ReadLog;
use App\Transition\ReopenReason;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Prüfstand der Formulare durch die Sek-Verwaltung (#113, Plan P1 E3, E4, E8): Liste je Einschulung (Klasse, Name,
 * abgeschlossen am, Stand; wie die Klassenansicht, ohne Inhalte), «geprüft» setzen und zurücknehmen, «Rückfrage»
 * (= wieder öffnen mit Grund aus fester Auswahl, ohne Mail, Auflagen 240, 241). Lesen mit placement_decisions.read,
 * setzen mit transition_rounds.write. Jeder Aufruf der Liste kommt ins Leseprotokoll (Kontext «list», nur Anzahl).
 */
class FormReviewController extends Controller
{
    public function index(TransitionRound $round): Response
    {
        $students = TransitionStudent::query()->where('transition_students.transition_round_id', $round->id)->entering()
            ->whereHas('form', fn ($q) => $q->where(fn ($w) => $w->whereNotNull('submitted_at')->orWhereNotNull('reopened_at')))
            ->with(['form', 'transitionClass'])->orderBy('family_name')->orderBy('given_name')->get()
            ->sortBy(fn (TransitionStudent $s): string => $s->transitionClass->name)->values();
        // Leseprotokoll wie bei der Klassenansicht: Liste mit Stand je Kind, nur Anzahl (Auflagen 14, 47; Review P1)
        ReadLog::placementDecisions('list', $students->pluck('id')->values()->all(), $round->id);

        return Inertia::render('verwaltung/runden/pruefstand', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'closed' => $round->isClosed()],
            'students' => $students->map(function (TransitionStudent $s): array {
                $state = ReviewState::of($s->form);

                return [
                    'id' => $s->id,
                    'class' => $s->transitionClass->name,
                    'family_name' => $s->family_name,
                    'given_name' => $s->given_name,
                    'submitted_at' => $s->form?->submitted_at?->toIso8601String(),
                    'state' => $state->value,
                    'state_label' => $state->label(),
                ];
            })->all(),
        ]);
    }

    public function store(Request $request, TransitionStudent $student, FormReviewService $reviews): RedirectResponse
    {
        $data = $request->validate([
            'result' => ['required', Rule::in(['reviewed', 'unreviewed', 'query'])],
            'reason' => ['required_if:result,query', 'nullable', 'string', Rule::enum(ReopenReason::class)],
        ], [
            'reason.required_if' => 'Bitte einen Grund auswählen.',
            'reason.enum' => 'Bitte einen Grund aus der Liste auswählen.',
        ]);
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        $student->loadMissing(['form', 'transitionClass.round']);

        switch ($data['result']) {
            case 'reviewed':
                $reviews->review($student, $user);

                return back()->with('status', 'Formular als geprüft markiert.');
            case 'unreviewed':
                $reviews->withdraw($student);

                return back()->with('status', 'Prüfung zurückgenommen. Das Formular gilt wieder als ungeprüft.');
            default:
                $reviews->query($student, ReopenReason::from((string) $data['reason']), $user);

                // keine Mail an die Klassenlehrperson (Auflage 240); sie sieht die Rückfrage bei diesem Kind
                return back()->with('status', 'Rückfrage gestellt: Das Formular ist wieder offen. Die Klassenlehrperson sieht die Rückfrage beim Kind.');
        }
    }
}
