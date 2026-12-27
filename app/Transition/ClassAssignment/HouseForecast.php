<?php

namespace App\Transition\ClassAssignment;

use App\Models\PlacementWish;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;
use App\Transition\SchoolModel;

/**
 * Grundlagen der Verteilungsprognose je Einschulung (#709): nur Anzahlen je Primarschulhaus, keine Namen, keine Abteilung
 * eines Kindes. Gezählt werden dieselben Kinder wie in der Klasseneinteilung (eintretend, nicht an eine andere Schule),
 * auch solche ohne massgebende Zuteilung. Die Seite rechnet daraus je Sek-Schulhaus, damit die Prognose jeder Änderung der
 * Regeln sofort folgt: eingeteilte Kinder nach ihrer Einteilung, übrige nach der Regel.
 */
final class HouseForecast
{
    /** Schlüssel für Kinder ohne Primarklasse */
    public const NO_SCHOOL = '';

    /** Schlüssel der Klassengrösse für Klassen ohne Abteilung */
    public const MIXED = 'mixed';

    public const NO_CLASSES = ['count' => 0, 'own_seats' => 0, 'by_size' => []];

    /**
     * Je Primarschulhaus: Kinder ohne Einteilung (`open`), eingeteilte je Sek-Schulhaus (`assigned`) und offene
     * Schulhauswünsche der Kinder ohne Einteilung je gewünschtem Sek-Schulhaus (`wishes`).
     *
     * @return array<string, array{open: int, assigned: array<string, int>, wishes: array<string, int>}>
     */
    public static function bySchool(TransitionRound $round): array
    {
        $schoolOfClass = TransitionClass::query()->where('transition_round_id', $round->id)->pluck('sending_school_id', 'id');
        $houseOf = SecondaryClassAssignment::query()->where('transition_round_id', $round->id)
            ->pluck('secondary_school_house_id', 'transition_student_id');
        $schoolOf = [];
        /** @var array<string, array{open: int, assigned: array<string, int>, wishes: array<string, int>}> $result */
        $result = [];
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->placeable()->toBase()
            ->get(['transition_students.id', 'transition_students.transition_class_id']);
        foreach ($students as $student) {
            $school = (string) ($schoolOfClass[(string) $student->transition_class_id] ?? self::NO_SCHOOL);
            $result[$school] ??= ['open' => 0, 'assigned' => [], 'wishes' => []];
            /** @var string|null $house */
            $house = $houseOf[$student->id] ?? null;
            if ($house === null) {
                $result[$school]['open']++;
                $schoolOf[$student->id] = $school;
            } else {
                $result[$school]['assigned'][$house] = ($result[$school]['assigned'][$house] ?? 0) + 1;
            }
        }
        // je Kind und Schulhaus höchstens einmal, auch wenn der Wunsch doppelt erfasst ist
        $wishes = PlacementWish::query()->where('transition_round_id', $round->id)
            ->where('kind', WishKind::SchoolHouse->value)->where('outcome', WishOutcome::Open->value)
            ->whereNotNull('secondary_school_house_id')->toBase()->distinct()
            ->get(['transition_student_id', 'secondary_school_house_id']);
        foreach ($wishes as $wish) {
            $school = $schoolOf[$wish->transition_student_id] ?? null;
            if ($school !== null && isset($result[$school])) {
                $house = (string) $wish->secondary_school_house_id;
                $result[$school]['wishes'][$house] = ($result[$school]['wishes'][$house] ?? 0) + 1;
            }
        }

        return $result;
    }

    /**
     * Geplante Klassen je Sek-Schulhaus: Anzahl, Summe der eigenen Kapazitäten (#710) und Klassen ohne eigene Kapazität je
     * Abteilung (ohne Abteilung unter MIXED); für diese gilt die geplante Klassengrösse.
     *
     * @return array<string, array{count: int, own_seats: int, by_size: array<string, int>}>
     */
    public static function classes(TransitionRound $round): array
    {
        $result = [];
        foreach (SecondaryClass::query()->where('transition_round_id', $round->id)->get(['secondary_school_house_id', 'division', 'capacity']) as $class) {
            $house = $class->secondary_school_house_id;
            $result[$house] ??= self::NO_CLASSES;
            $result[$house]['count']++;
            if ($class->capacity !== null) {
                $result[$house]['own_seats'] += $class->capacity;
            } else {
                $division = $class->division ?? self::MIXED;
                $result[$house]['by_size'][$division] = ($result[$house]['by_size'][$division] ?? 0) + 1;
            }
        }

        return $result;
    }

    /**
     * Abteilungen, für die eine geplante Klassengrösse gilt: jene der Einschulung und dazu solche, die nur noch eine
     * übernommene Klasse ohne eigene Kapazität trägt; sonst liesse sich deren Grösse nicht erfassen.
     *
     * @param  array<string, array{count: int, own_seats: int, by_size: array<string, int>}>  $classes  aus classes()
     * @return list<string>
     */
    public static function divisions(TransitionRound $round, array $classes): array
    {
        $planned = array_map('strval', array_merge(...array_map(array_keys(...), array_column($classes, 'by_size'))));

        return array_values(array_unique([
            ...SchoolModel::fromRound($round)->divisionValues(),
            ...array_diff($planned, [self::MIXED]),
        ]));
    }
}
