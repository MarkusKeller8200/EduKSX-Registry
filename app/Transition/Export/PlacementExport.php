<?php

namespace App\Transition\Export;

use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\SchoolYear;
use App\Transition\Process\EffectivePlacement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Export der eingeteilten Lernenden einer Einschulung (#116, Plan P4, Entscheid 08.12.2026: neutrales CSV, Escola-Vorlage
 * später, kein CMI). Nur Kinder, die eintreten und eine massgebende Abteilung haben (EffectivePlacement). Spalten fest:
 * Registry-ID (eindeutige Kennung des Kindes, #142), Escola-ID (nur mit bestätigter Zuordnung), Name, Vorname,
 * Geburtsdatum, Abteilung, Primarschule und Klasse der Primar; Schulhaus und Klasse der Sek aus der Klasseneinteilung (#31, K6), leer für nicht eingeteilte Kinder bzw. bei
 * offener Klasse. Keine AHV-Nummer, keine Rückseite, keine Quelle der Zuteilung, keine Abteilung der Klasse, kein
 * Geschlecht und keine Wünsche (Auflage 533). Liest verschlüsselte Zuteilungen: nur mit
 * placement_decisions.read_sensitive und mit Leseprotokoll (Controller).
 */
final class PlacementExport
{
    public const COLUMNS = [
        'Registry-ID', 'Escola-ID', 'Nachname', 'Vorname', 'Geburtsdatum', 'Abteilung', 'Primarschule', 'Klasse Primar',
        'Schulhaus Sek', 'Klasse Sek',
    ];

    /**
     * Zeilen des Exports, sortiert nach Abteilung, Nachname, Vorname.
     *
     * @return list<array{student: TransitionStudent, row: list<string>}>
     */
    public static function rows(TransitionRound $round): array
    {
        $rows = [];
        foreach (self::students($round) as $student) {
            // «nicht eintretend» (#67) hat keine massgebende Abteilung
            $placement = ! $student->isNotPlaced() ? EffectivePlacement::of($student) : null;
            if ($placement === null) {
                continue;
            }
            $rows[] = [
                'student' => $student,
                'sort' => [$placement->division->value, self::sortKey($student->family_name), self::sortKey($student->given_name), $student->id],
                'row' => [
                    $student->id,
                    $student->escola_link_confirmed_at !== null && $student->escola_student_id !== null ? (string) $student->escola_student_id : '',
                    $student->family_name,
                    $student->given_name,
                    $student->born_on->format('Y-m-d'),
                    $placement->division->value,
                    $student->schoolName(),
                    $student->className(),
                    $student->classAssignment?->house->name ?? '',
                    $student->classAssignment?->secondaryClass->name ?? '',
                ],
            ];
        }
        usort($rows, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_map(fn (array $r): array => ['student' => $r['student'], 'row' => $r['row']], $rows);
    }

    /**
     * Zahlen für die Anzeige: exportierbar (davon ohne Sek-Schulhaus bzw. ohne Sek-Klasse), «nicht eintretend», eintretend
     * ohne massgebende Abteilung.
     *
     * @return array{exportable: int, not_entering: int, without_placement: int, without_house: int, without_class: int}
     */
    public static function count(TransitionRound $round): array
    {
        $counts = ['exportable' => 0, 'not_entering' => 0, 'without_placement' => 0, 'without_house' => 0, 'without_class' => 0];
        foreach (self::students($round) as $student) {
            if ($student->isNotPlaced()) {
                $counts['not_entering']++;
            } elseif (EffectivePlacement::of($student) === null) {
                $counts['without_placement']++;
            } else {
                $counts['exportable']++;
                $counts['without_house'] += $student->classAssignment === null ? 1 : 0;
                $counts['without_class'] += $student->classAssignment?->secondary_class_id === null ? 1 : 0;
            }
        }

        return $counts;
    }

    /** Dateiname ohne Namen, z. B. «einteilung-sj-27-28.csv». */
    public static function fileName(TransitionRound $round): string
    {
        return 'einteilung-'.Str::slug(str_replace(['/', "\u{00A0}"], ['-', ' '], SchoolYear::format($round->school_year_start))).'.csv';
    }

    /** @return Collection<int, TransitionStudent> */
    private static function students(TransitionRound $round): Collection
    {
        return TransitionStudent::query()
            // Einschulung direkt am Kind, auch ohne Klasse (#159 Teil B)
            ->where('transition_round_id', $round->id)
            ->with(['transitionClass.school', 'placementDecisions', 'form', 'classAssignment.house', 'classAssignment.secondaryClass'])
            ->get();
    }

    private static function sortKey(string $value): string
    {
        return Str::lower(Str::ascii($value));
    }
}
