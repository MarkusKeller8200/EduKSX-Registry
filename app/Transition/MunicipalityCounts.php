<?php

namespace App\Transition;

use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;

/**
 * Anzahl Klassen und Kinder je Gemeinde in einer Einschulung (nur Zahlen, K1) für Übersicht und Organisationen. Kinder
 * «nicht eintretend» (#67, U31) zählen nicht zu den Kindern, sondern als eigene Zahl (not_entering).
 */
final class MunicipalityCounts
{
    /** @return array{classes: array<string, int>, students: array<string, int>, not_entering: array<string, int>} Gemeinde-ID → Anzahl */
    public static function forRound(TransitionRound $round): array
    {
        $classes = TransitionClass::query()
            ->where('transition_classes.transition_round_id', $round->id)
            ->join('sending_schools', 'sending_schools.id', '=', 'transition_classes.sending_school_id')
            ->groupBy('sending_schools.sending_municipality_id')
            ->selectRaw('sending_schools.sending_municipality_id as municipality_id, count(*) as aggregate')
            ->pluck('aggregate', 'municipality_id');

        $perMunicipality = fn (bool $entering) => TransitionStudent::query()
            ->where('transition_students.transition_round_id', $round->id)
            ->when($entering, fn ($q) => $q->entering(), fn ($q) => $q->notEntering())
            ->join('transition_classes', 'transition_classes.id', '=', 'transition_students.transition_class_id')
            ->join('sending_schools', 'sending_schools.id', '=', 'transition_classes.sending_school_id')
            ->groupBy('sending_schools.sending_municipality_id')
            ->selectRaw('sending_schools.sending_municipality_id as municipality_id, count(*) as aggregate')
            ->pluck('aggregate', 'municipality_id');
        $students = $perMunicipality(true);
        $notEntering = $perMunicipality(false);

        $toInts = function (iterable $values): array {
            $result = [];
            foreach ($values as $id => $count) {
                $result[(string) $id] = (int) $count;
            }

            return $result;
        };

        return ['classes' => $toInts($classes), 'students' => $toInts($students), 'not_entering' => $toInts($notEntering)];
    }
}
