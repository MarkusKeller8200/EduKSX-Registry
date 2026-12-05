<?php

namespace App\Transition;

use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;

/** Anzahl Klassen und Kinder je Gemeinde in einer Einschulung (nur Zahlen, K1) für Übersicht und Organisationen. */
final class MunicipalityCounts
{
    /** @return array{classes: array<string, int>, students: array<string, int>} Gemeinde-ID → Anzahl */
    public static function forRound(TransitionRound $round): array
    {
        $classes = TransitionClass::query()
            ->where('transition_classes.transition_round_id', $round->id)
            ->join('sending_schools', 'sending_schools.id', '=', 'transition_classes.sending_school_id')
            ->groupBy('sending_schools.sending_municipality_id')
            ->selectRaw('sending_schools.sending_municipality_id as municipality_id, count(*) as aggregate')
            ->pluck('aggregate', 'municipality_id');

        $students = TransitionStudent::query()
            ->where('transition_students.transition_round_id', $round->id)
            ->join('transition_classes', 'transition_classes.id', '=', 'transition_students.transition_class_id')
            ->join('sending_schools', 'sending_schools.id', '=', 'transition_classes.sending_school_id')
            ->groupBy('sending_schools.sending_municipality_id')
            ->selectRaw('sending_schools.sending_municipality_id as municipality_id, count(*) as aggregate')
            ->pluck('aggregate', 'municipality_id');

        $toInts = function (iterable $values): array {
            $result = [];
            foreach ($values as $id => $count) {
                $result[(string) $id] = (int) $count;
            }

            return $result;
        };

        return ['classes' => $toInts($classes), 'students' => $toInts($students)];
    }
}
