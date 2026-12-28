<?php

namespace App\Transition;

use App\Access\HouseSight;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;

/**
 * Anzahl Klassen und Kinder je Gemeinde in einer Einschulung (nur Zahlen, K1) für Übersicht und Organisationen. Kinder
 * «nicht eintretend» (#67, U31) zählen nicht zu den Kindern, sondern als eigene Zahl (not_entering). Kinder ohne Klasse
 * (#159 Teil B) zählen zu den Kindern und zusätzlich als unassigned.
 */
final class MunicipalityCounts
{
    /**
     * @return array{classes: array<string, int>, students: array<string, int>, not_entering: array<string, int>, unassigned: array<string, int>, bista_incomplete: array<string, int>} Gemeinde-ID → Anzahl; unassigned = eintretend ohne Klasse, bista_incomplete = eintretend mit BISTA-Lücken
     */
    public static function forRound(TransitionRound $round, HouseSight $sight): array
    {
        // Gemeinde direkt an Klasse und Kind (#159 Teil B): Kinder ohne Klasse zählen mit
        $classes = $sight->classes(TransitionClass::query())
            ->where('transition_round_id', $round->id)
            ->groupBy('sending_municipality_id')
            ->selectRaw('sending_municipality_id as municipality_id, count(*) as aggregate')
            ->pluck('aggregate', 'municipality_id');

        $perMunicipality = fn (string $kind) => $sight->students(TransitionStudent::query())
            ->where('transition_round_id', $round->id)
            ->when($kind === 'entering', fn ($q) => $q->entering())
            ->when($kind === 'not_entering', fn ($q) => $q->notEntering())
            ->when($kind === 'unassigned', fn ($q) => $q->entering()->withoutClass())
            ->when($kind === 'bista_incomplete', fn ($q) => $q->entering()->where('bista_missing_mask', '!=', 0))
            ->groupBy('sending_municipality_id')
            ->selectRaw('sending_municipality_id as municipality_id, count(*) as aggregate')
            ->pluck('aggregate', 'municipality_id');
        $students = $perMunicipality('entering');
        $notEntering = $perMunicipality('not_entering');
        $unassigned = $perMunicipality('unassigned');
        $bistaIncomplete = $perMunicipality('bista_incomplete');

        $toInts = function (iterable $values): array {
            $result = [];
            foreach ($values as $id => $count) {
                $result[(string) $id] = (int) $count;
            }

            return $result;
        };

        return ['classes' => $toInts($classes), 'students' => $toInts($students), 'not_entering' => $toInts($notEntering), 'unassigned' => $toInts($unassigned), 'bista_incomplete' => $toInts($bistaIncomplete)];
    }
}
