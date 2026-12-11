<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondTalkRequest;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Process\SecondTalkRequests;
use App\Transition\ReadLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Anfragen für Zweitgespräche (#229, Kontrollpunkte 22 und 23, Auflagen 715–722): Übersicht je Einschulung für die
 * zuständige Schulleitung bzw. die Verwaltung Sek, «erledigt» setzen. Routen verlangen second_talks.write und
 * placement_decisions.read_sensitive (eine Anfrage verrät die Uneinigkeit der Eltern); Schulleitungen sehen nur ihr
 * Schulhaus und Anfragen ohne zuständige Schulleitung (Auflage 718). Liste mit Leseprotokoll.
 */
class SecondTalkRequestController extends Controller
{
    public function index(Request $request, TransitionRound $round): Response
    {
        /** @var User $user */
        $user = $request->user();
        $context = SecondTalkRequests::context($round);
        $requests = SecondTalkRequests::forUser($user, $round, $context);
        ReadLog::placementDecisions('list', $requests->pluck('transition_student_id')->values()->all(), $round->id);

        return Inertia::render('verwaltung/runden/ze2-anfragen', [
            'round' => [
                'id' => $round->id,
                'name' => $round->name,
                'status' => $round->status->value,
            ],
            'requests' => $requests->map(fn (SecondTalkRequest $r): array => $this->row($r, $context))->values()->all(),
        ]);
    }

    public function done(Request $request, SecondTalkRequest $secondTalkRequest, SecondTalkRequests $requests): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $secondTalkRequest->loadMissing('student.placementDecisions');
        if (! SecondTalkRequests::visibleTo($user, $secondTalkRequest->student)) {
            abort(404);
        }
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
            'done' => ['required', 'boolean'],
        ]);
        $requests->markDone($secondTalkRequest, (bool) $data['done'], (int) $data['lock_version']);

        return back()->with('status', $data['done'] ? 'Anfrage als erledigt markiert.' : 'Anfrage wieder geöffnet.');
    }

    /**
     * @param  array{assign: array<string, string>, rules: array<string, string>, houses: array<string, SecondarySchoolHouse>, heads: array<string, Collection<int, User>>}  $context
     * @return array<string, mixed>
     */
    private function row(SecondTalkRequest $request, array $context): array
    {
        $student = $request->student;
        // Schulhaus je Anfrage nur einmal bestimmen
        $house = SecondTalkRequests::houseOf($student, $context);
        $heads = SecondTalkRequests::headsOfHouse($house, $context);
        $plan = $student->secondTalkPlan;

        return [
            'id' => $request->id,
            'lock_version' => $request->lock_version,
            'student_id' => $student->id,
            'name' => $student->family_name.', '.$student->given_name,
            'class' => $student->className(),
            'school' => $student->schoolName(),
            'class_teachers' => ($student->transitionClass->teachers ?? collect())
                ->map(fn (TransitionTeacher $t): string => trim($t->given_name.' '.$t->family_name))->values()->all(),
            'message' => $request->message,
            'requested_at' => $request->requested_at->toIso8601String(),
            'status' => SecondTalkRequests::status($request),
            'house' => $house?->name,
            'responsible' => $heads->isNotEmpty() ? $heads->pluck('name')->values()->all() : [],
            'plan' => $plan === null ? null : [
                'secondary_teacher_name' => $plan->secondary_teacher_name,
                'scheduled_at' => $plan->scheduled_at?->toIso8601String(),
                'place' => $plan->place,
            ],
        ];
    }
}
