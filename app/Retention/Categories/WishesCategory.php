<?php

namespace App\Retention\Categories;

use App\Models\PlacementWish;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Retention\RetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Zuteilungswünsche, C + 30 Tage (Story 22-6, Auflagen 268, 644, 909): nach der Klasseneinteilung und der Rekursfrist.
 * Zurückgestellt, solange beim Kind oder beim genannten Kind ein Rekurs hängig ist bzw. die Rekursfrist läuft (915).
 * Erfasst werden nur Wünsche der Kinder dieser Einschulung (`transition_student_id`); ein genanntes Kind sperrt nur
 * über seinen Rekurs. Gezählt: Wünsche.
 */
final class WishesCategory implements RetentionCategory
{
    public function key(): string
    {
        return 'wishes';
    }

    public function process(TransitionRound $round, CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        if ($asOf->lt(RetentionDates::roundDue($round))) {
            return $count;
        }
        $held = Holds::appealHeld($round, $asOf);
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->select('id');
        $wishes = PlacementWish::query()
            ->whereIn('transition_student_id', $students)
            ->orderBy('id')->get(['id', 'transition_student_id', 'target_student_id']);
        foreach ($wishes as $wish) {
            if (isset($held[$wish->transition_student_id]) || ($wish->target_student_id !== null && isset($held[$wish->target_student_id]))) {
                $count->deferredAppeal++;

                continue;
            }
            if (! $apply) {
                $count->deleted++;

                continue;
            }
            try {
                $deleted = DB::transaction(function () use ($wish, $asOf): bool {
                    $fresh = PlacementWish::query()->whereKey($wish->id)->lockForUpdate()->first();
                    if ($fresh === null || Holds::appealPending($fresh->transition_student_id, $asOf)
                        || ($fresh->target_student_id !== null && Holds::appealPending($fresh->target_student_id, $asOf))) {
                        return false;
                    }
                    // Eloquent: Historie «deleted» ohne Werte
                    $fresh->delete();

                    return true;
                });
                $count->deleted += $deleted ? 1 : 0;
            } catch (Throwable $e) {
                $count->failed++;
                $count->errors[class_basename($e)] = true;
            }
        }

        return $count;
    }
}
