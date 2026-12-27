<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondTalkRequest;
use App\Models\SendingSchoolHead;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Process\SecondTalkRequests;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Anfragen für Zweitgespräche (#229, Kontrollpunkte 22 und 23, Auflagen 715–722): Register «Anfragen» für die
 * zuständige Schulleitung bzw. die Verwaltung Sek, «erledigt» setzen. Routen verlangen second_talks.write und
 * placement_decisions.read_sensitive (eine Anfrage verrät die Uneinigkeit der Eltern); Schulleitungen sehen nur ihr
 * Schulhaus und Anfragen ohne zuständige Schulleitung (Auflage 718). Die Seite zeigt SecondTalkController.
 */
class SecondTalkRequestController extends Controller
{
    /** Frühere eigene Seite; Lesezeichen und Mails führen zum Register «Anfragen» (#702). */
    public function index(TransitionRound $round): RedirectResponse
    {
        return redirect(SecondTalkController::url($round, 'anfragen'));
    }

    /**
     * Sichtbare Anfragen für die Seite «Zweitgespräche & ZE2».
     *
     * @param  Collection<int, SecondTalkRequest>  $requests
     * @param  array{assign: array<string, string>, rules: array<string, string>, houses: array<string, SecondarySchoolHouse>, heads: array<string, EloquentCollection<int, User>>}  $context
     * @return list<array<string, mixed>>
     */
    public static function rows(Collection $requests, TransitionRound $round, array $context): array
    {
        // Schulleitungen der Primarschulhäuser (#596): hier nur der Name (Auflage 1913)
        $heads = SendingSchoolHead::query()->where('transition_round_id', $round->id)
            ->orderBy('family_name')->orderBy('given_name')->get(['id', 'sending_school_id', 'given_name', 'family_name'])
            ->groupBy('sending_school_id')
            ->map(fn (EloquentCollection $rows): array => array_values($rows->map(fn (SendingSchoolHead $h): string => $h->given_name.' '.$h->family_name)->all()))->all();

        return array_values($requests->map(fn (SecondTalkRequest $r): array => self::row($r, $context, $heads))->all());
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
     * @param  array{assign: array<string, string>, rules: array<string, string>, houses: array<string, SecondarySchoolHouse>, heads: array<string, EloquentCollection<int, User>>}  $context
     * @param  array<array-key, list<string>>  $primaryHeads  Primarschulhaus → Namen
     * @return array<string, mixed>
     */
    private static function row(SecondTalkRequest $request, array $context, array $primaryHeads): array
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
            'primary_heads' => $primaryHeads[(string) $student->transitionClass?->sending_school_id] ?? [],
            'plan' => $plan === null ? null : [
                'secondary_teacher_name' => $plan->secondary_teacher_name,
                'date' => $plan->scheduled_at?->format('Y-m-d'),
                'time' => $plan->scheduled_at?->format('H:i'),
                'place' => $plan->place,
            ],
        ];
    }
}
