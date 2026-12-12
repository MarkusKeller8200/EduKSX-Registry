<?php

namespace App\Retention\Categories;

use App\Models\PlacementDecision;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\RetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;

/**
 * Zuteilungsentscheide ZE1/ZE2, Stufe 3 und Rekurs (Story 22-5, Auflagen 198, 204, 324): Archivpflicht ZU PRÜFEN (A4).
 * Bis zum Entscheid nur zählen: Kinder mit Entscheid ab C + 30 Tage als «zurückgestellt (Archivpflicht)» (Auflagen
 * 904, 919). Löscht nie, auch nicht mit active=true. Gezählt: Kinder.
 */
final class PlacementCategory implements RetentionCategory
{
    public function key(): string
    {
        return 'placement';
    }

    public function process(TransitionRound $round, CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        if ($asOf->lt(RetentionDates::roundDue($round))) {
            return $count;
        }
        $count->deferredArchive = PlacementDecision::query()
            ->whereIn('transition_student_id', TransitionStudent::query()->where('transition_round_id', $round->id)->select('id'))
            ->distinct()->count('transition_student_id');

        return $count;
    }
}
