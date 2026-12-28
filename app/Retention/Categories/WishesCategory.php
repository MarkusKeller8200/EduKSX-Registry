<?php

namespace App\Retention\Categories;

use App\Models\PlacementWish;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Retention\RetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Zuteilungswünsche, C + 30 Tage (Story 22-6, Auflagen 268, 644, 909): nach der Klasseneinteilung und der Rekursfrist.
 * Zurückgestellt, solange beim Kind oder beim genannten Kind ein Rekurs hängig ist bzw. die Rekursfrist läuft (915).
 * Erfasst werden nur Wünsche der Kinder dieser Einschulung (`transition_student_id`); ein genanntes Kind sperrt nur
 * über seinen Rekurs. Gezählt: Wünsche. Gesuche aus dem Elternzugang, deren Name keinem Kind zugeordnet ist, schon
 * {@see RetentionDates::unassignedWishesDue}, auch bei hängigem Rekurs (#746, Auflage 1998).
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
        $all = $asOf->gte(RetentionDates::roundDue($round));
        $unassigned = $asOf->gte(RetentionDates::unassignedWishesDue($round));
        if (! $all && ! $unassigned) {
            return $count;
        }
        $held = Holds::appealHeld($round, $asOf);
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->select('id');
        $wishes = PlacementWish::query()
            ->whereIn('transition_student_id', $students)
            ->when(! $all, fn (Builder $q) => $q->whereNotNull('named_person'))
            ->orderBy('id')->get(['id', 'transition_student_id', 'target_student_id', 'named_person']);
        $dueAll = RetentionDates::roundDue($round);
        $dueUnassigned = RetentionDates::unassignedWishesDue($round);
        $tracked = RestrictionHold::tracked(RestrictionHold::STUDENTS);
        foreach ($wishes as $wish) {
            // auch der Wunsch eines anderen Kindes nennt das eingeschränkte Kind (#506)
            $due = $wish->isUnassigned() ? $dueAll->min($dueUnassigned) : $dueAll;
            if ((isset($tracked[$wish->transition_student_id]) || isset($tracked[(string) $wish->target_student_id])) && self::restricted($wish, $asOf, $due)) {
                $count->deferredRestricted++;

                continue;
            }
            if (! ($unassigned && $wish->isUnassigned()) && (isset($held[$wish->transition_student_id]) || ($wish->target_student_id !== null && isset($held[$wish->target_student_id])))) {
                $count->deferredAppeal++;

                continue;
            }
            if (! $apply) {
                $count->deleted++;

                continue;
            }
            try {
                $deleted = DB::transaction(function () use ($wish, $asOf, $all, $unassigned, $due): bool {
                    $fresh = PlacementWish::query()->whereKey($wish->id)->lockForUpdate()->first();
                    if ($fresh !== null && self::restricted($fresh, $asOf, $due)) {
                        return false;
                    }
                    // inzwischen zugeordnet: gilt wieder die Frist der übrigen Wünsche
                    if ($fresh !== null && $unassigned && $fresh->isUnassigned()) {
                        $fresh->delete();

                        return true;
                    }
                    if ($fresh === null || ! $all || Holds::appealPending($fresh->transition_student_id, $asOf)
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

    private static function restricted(PlacementWish $wish, CarbonImmutable $asOf, CarbonImmutable $due): bool
    {
        return RestrictionHold::pending(RestrictionHold::STUDENTS, $wish->transition_student_id, $asOf, $due)
            || ($wish->target_student_id !== null && RestrictionHold::pending(RestrictionHold::STUDENTS, $wish->target_student_id, $asOf, $due));
    }
}
