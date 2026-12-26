<?php

namespace App\Statistics;

use App\Models\MunicipalityDelivery;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\MunicipalityCounts;

/**
 * Zahlen der Schulverwaltung Primar (#564, Auflage 1565): nur die eigene Gemeinde, gleiche Bezugsmenge wie die eigene
 * Kinderliste. Darum zählen Kinder «nicht eintretend» mit, sonst wäre ihre Zahl aus der Differenz erkennbar (Auflage
 * 1435). Keine Kennzahl zum Stand der Formulare: «n von m» liefe am Ende auf die Zahl der nicht eintretenden hinaus.
 * Keine Kleinzahlregel: Die Person sieht dieselben Kinder mit Namen in ihrer Liste.
 */
final class PrimaryStatistics
{
    /** @return list<array{label: string, value: int}> */
    public static function for(MunicipalityDelivery $delivery): array
    {
        $counts = self::counts($delivery);

        return [
            ['label' => 'Klassen', 'value' => $counts['classes']],
            ['label' => 'Kinder', 'value' => $counts['students']],
            ['label' => 'Kinder ohne Klasse', 'value' => $counts['unassigned']],
            ['label' => 'Kinder mit Lücken in den Angaben', 'value' => $counts['bista_incomplete']],
        ];
    }

    /**
     * Dieselben Zahlen für die Startseite der Primar; nicht {@see MunicipalityCounts}, das nur eintretende
     * Kinder zählt (Sicht der Sekundarschule).
     *
     * @return array{classes: int, students: int, unassigned: int, bista_incomplete: int}
     */
    public static function counts(MunicipalityDelivery $delivery): array
    {
        $students = fn () => TransitionStudent::query()->where('transition_round_id', $delivery->transition_round_id)
            ->where('sending_municipality_id', $delivery->sending_municipality_id);

        return [
            'classes' => TransitionClass::query()->where('transition_round_id', $delivery->transition_round_id)
                ->where('sending_municipality_id', $delivery->sending_municipality_id)->count(),
            'students' => $students()->count(),
            'unassigned' => $students()->withoutClass()->count(),
            'bista_incomplete' => MunicipalityDeliveries::bistaIncomplete($delivery),
        ];
    }
}
