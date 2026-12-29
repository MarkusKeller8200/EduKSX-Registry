<?php

namespace App\Statistics;

use App\Models\MunicipalityDelivery;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Manual\ManualEntry;
use App\Transition\MunicipalityCounts;

/**
 * Zahlen der Schulverwaltung Primar (#564, Auflage 1565): nur die eigene Gemeinde, gleiche Bezugsmenge wie die eigene
 * Kinderliste. Darum zählen Kinder «nicht eintretend» mit, sonst wäre ihre Zahl aus der Differenz erkennbar (Auflage
 * 1435). Keine Kennzahl zum Stand der Formulare: «n von m» liefe am Ende auf die Zahl der nicht eintretenden hinaus.
 * Keine Kleinzahlregel: Die Person sieht dieselben Kinder mit Namen in ihrer Liste.
 *
 * @phpstan-type Summary array{classes: int, classes_with_teacher: int, students: int, unassigned: int, bista_incomplete: int, editable: bool, urls: array{students: string, unassigned: string, incomplete: string, complete: string, classes: string, teachers: string}}
 */
final class PrimaryStatistics
{
    /**
     * Zeilen der Tabelle im Stil «Klassisch», mit der passenden Liste.
     *
     * @param  Summary  $summary
     * @return list<array{label: string, value: int, href: string}>
     */
    public static function rows(array $summary): array
    {
        $urls = $summary['urls'];

        return [
            ['label' => 'Klassen', 'value' => $summary['classes'], 'href' => $urls['classes']],
            ['label' => 'Klassen mit Klassenlehrperson', 'value' => $summary['classes_with_teacher'], 'href' => $urls['teachers']],
            ['label' => 'Lernende', 'value' => $summary['students'], 'href' => $urls['students']],
            ['label' => 'Lernende ohne Klasse', 'value' => $summary['unassigned'], 'href' => $urls['unassigned']],
            ['label' => 'Lernende, bei denen nichts nachzutragen ist', 'value' => $summary['students'] - $summary['bista_incomplete'], 'href' => $urls['complete']],
            ['label' => 'Lernende mit Lücken in den Angaben', 'value' => $summary['bista_incomplete'], 'href' => $urls['incomplete']],
        ];
    }

    /**
     * Kennzahlen und Ring der Statistik (#900). Der Ring teilt alle Lernenden in «nachzutragen» und «nichts
     * nachzutragen», gleich wie die Liste: «nicht eintretend» zählt zu «nichts nachzutragen» und bleibt damit verborgen
     * (Auflage 1435).
     *
     * @return Summary
     */
    public static function summary(MunicipalityDelivery $delivery): array
    {
        $students = route('primar.kinder', $delivery->transition_round_id, false);
        $classes = route('primar.klassen', $delivery->transition_round_id, false);

        return [
            ...self::counts($delivery),
            'classes_with_teacher' => TransitionClass::query()->where('transition_round_id', $delivery->transition_round_id)
                ->where('sending_municipality_id', $delivery->sending_municipality_id)->whereHas('teachers')->count(),
            // nur dann teilt die Primar Klassen selbst zu
            'editable' => ManualEntry::editable($delivery),
            'urls' => [
                'students' => $students,
                'unassigned' => $students.'#ohne',
                'incomplete' => $students.'?angaben=offen',
                'complete' => $students.'?angaben=vollstaendig',
                'classes' => $classes,
                'teachers' => $classes.'#lehrpersonen',
            ],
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
