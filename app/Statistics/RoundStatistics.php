<?php

namespace App\Statistics;

use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Transition\Division;
use App\Transition\MunicipalityCounts;

/**
 * Statistik einer Einschulung (#64, KONZEPT-ADMIN AD17, AD18; #55; Auflage 88): nur Aggregate, keine Namen, kein K3/K4
 * und keine daraus abgeleiteten Zählungen (U15). Feste Dimensionen nach Auflage 88: Einschulung × Gemeinde × Abteilung;
 * Zuteilungsentscheide, Formular und Anmeldungen Gymnasium/Privatschule nur als Total der Sek je Einschulung. Alle
 * Kennzahlen laufen durch ein gemeinsames {@see SuppressionModel}; Rohwerte unter der Schwelle verlassen den Server nie.
 * Die Verteilung A/B/C wird immer mitgerechnet (gleiches Muster für alle), aber nur mit `statistics.read_sensitive`
 * ausgeliefert.
 *
 * @phpstan-import-type StatValue from SmallCounts
 *
 * @phpstan-type StatTable array{key: string, caption: string, columns: list<array{key: string, label: string}>,
 *     rows: list<array{label: string, cells: array<string, StatValue>, total: StatValue|null}>,
 *     totals: array<string, StatValue>, grand_total: StatValue|null}
 */
final class RoundStatistics
{
    /** Totale der Sek je Einschulung (Auflage 88: nicht je Gemeinde). */
    public const ROUND_TOTALS = [
        'decided' => 'Kinder mit eingereichtem Zuteilungsentscheid (ZE1 oder ZE2)',
        'ze2' => 'davon mit ZE2',
        'completed' => 'Formular abgeschlossen',
        'gymnasium' => 'Gymnasium angemeldet',
        'private_school' => 'Privatschule angemeldet',
        // #67 (U31): eigene Zahl, Kleinzahlregel wie alle Zellen (Datenschutz-Auflage 201)
        'not_entering' => 'Treten nicht in die Sek Bülach ein',
    ];

    /**
     * @return array{tables: list<StatTable>, round_totals: list<array{key: string, label: string, value: StatValue}>,
     *     classes_count: int, students_total: StatValue}
     */
    public static function for(TransitionRound $round, bool $sensitive): array
    {
        $municipalities = SendingMunicipality::query()->orderBy('sort_order')->orderBy('name')->get();
        ['classes' => $classes, 'students' => $students] = MunicipalityCounts::forRound($round);
        $raw = self::rawCounts($round);

        $ids = array_values($municipalities->pluck('id')->map(fn (mixed $id): string => (string) $id)->all());
        $model = new SuppressionModel;

        // Kinder je Gemeinde: so, wie Übersicht und Primarschulgemeinden sie zeigen (fest)
        $studentCounts = [];
        foreach ($ids as $id) {
            $studentCounts[$id] = $students[$id] ?? 0;
        }
        $published = SmallCounts::column($studentCounts);
        foreach ($ids as $id) {
            $model->addFixed("students.$id", $studentCounts[$id], $published['cells'][$id]);
        }
        $model->addFixed('students.total', array_sum($studentCounts), $published['total']);
        $model->line(array_map(fn (string $id): string => "students.$id", $ids), ['students.total']);

        // Abteilung je Gemeinde: A + B + C + ohne = Kinder der Gemeinde
        $divisions = [...array_map(fn (Division $d): string => $d->value, Division::cases()), 'none'];
        foreach ($divisions as $column) {
            $sum = 0;
            foreach ($ids as $id) {
                $value = $raw['division'][$id][$column] ?? 0;
                $model->add("division.$column.$id", $value);
                $sum += $value;
            }
            $model->add("division.$column.total", $sum);
            $model->line(array_map(fn (string $id): string => "division.$column.$id", $ids), ["division.$column.total"]);
        }
        foreach ([...$ids, 'total'] as $id) {
            $model->line(array_map(fn (string $column): string => "division.$column.$id", $divisions), ["students.$id"]);
        }

        // Totale der Sek: mit Entscheid ≈ A + B + C (Entscheide ohne Abteilung machen die Gleichung nur unschärfer)
        foreach (array_keys(self::ROUND_TOTALS) as $key) {
            $model->add("round.$key", $raw['round'][$key] ?? 0);
        }
        $model->line(['division.A.total', 'division.B.total', 'division.C.total'], ['round.decided']);

        $values = $model->solve();
        $names = $municipalities->pluck('name', 'id')->all();

        $tables = [self::table('students', 'Kinder je Gemeinde (Anzahl)', ['students' => 'Kinder'], $ids, $names, $values, fn (string $column, string $id): string => "students.$id", false)];
        if ($sensitive) {
            $columns = [];
            foreach (Division::cases() as $division) {
                $columns[$division->value] = 'Abteilung '.$division->value;
            }
            $columns['none'] = 'Noch ohne Abteilung';
            $tables[] = self::table('division', 'Verteilung der Abteilungen je Gemeinde (Anzahl Kinder)', $columns, $ids, $names, $values, fn (string $column, string $id): string => "division.$column.$id", true);
        }

        $roundTotals = [];
        foreach (self::ROUND_TOTALS as $key => $label) {
            $roundTotals[] = ['key' => $key, 'label' => $label, 'value' => $values["round.$key"]];
        }

        return [
            'tables' => $tables,
            'round_totals' => $roundTotals,
            'classes_count' => array_sum($classes),
            'students_total' => $values['students.total'],
        ];
    }

    /**
     * Rohzahlen; verlassen diese Klasse nie.
     *
     * @return array{division: array<string, array<string, int>>, round: array<string, int>}
     */
    private static function rawCounts(TransitionRound $round): array
    {
        $division = [];
        $totals = [];

        // Gemeinde je Kind; nur eintretende Kinder (#67, U31)
        $municipalityOf = $round->students()->entering()
            ->join('transition_classes', 'transition_classes.id', '=', 'transition_students.transition_class_id')
            ->join('sending_schools', 'sending_schools.id', '=', 'transition_classes.sending_school_id')
            ->pluck('sending_schools.sending_municipality_id', 'transition_students.id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        // jüngster eingereichter Entscheid je Kind (Abteilung verschlüsselt, daher in PHP)
        $latest = [];
        PlacementDecision::query()
            ->whereIn('transition_student_id', array_keys($municipalityOf))
            ->where('status', '!=', 'draft')
            ->orderBy('stage')
            ->orderBy('id')
            ->get(['id', 'organization_id', 'transition_student_id', 'stage', 'division'])
            ->each(function (PlacementDecision $decision) use (&$latest): void {
                $latest[$decision->transition_student_id] = $decision;
            });

        foreach ($municipalityOf as $studentId => $municipalityId) {
            $decision = $latest[$studentId] ?? null;
            $value = $decision !== null ? (Division::tryFrom((string) $decision->division)->value ?? 'none') : 'none';
            $division[$municipalityId][$value] = ($division[$municipalityId][$value] ?? 0) + 1;
            if ($decision !== null) {
                $totals['decided'] = ($totals['decided'] ?? 0) + 1;
                if ($decision->stage >= 2) {
                    $totals['ze2'] = ($totals['ze2'] ?? 0) + 1;
                }
            }
        }

        TransitionForm::query()
            ->whereIn('transition_student_id', array_keys($municipalityOf))
            ->get(['id', 'organization_id', 'transition_student_id', 'submitted_at', 'is_registered_gymnasium', 'is_registered_private_school'])
            ->each(function (TransitionForm $form) use (&$totals): void {
                $flags = [
                    'completed' => $form->submitted_at !== null,
                    'gymnasium' => (bool) $form->is_registered_gymnasium,
                    'private_school' => (bool) $form->is_registered_private_school,
                ];
                foreach ($flags as $key => $set) {
                    if ($set) {
                        $totals[$key] = ($totals[$key] ?? 0) + 1;
                    }
                }
            });

        $totals['not_entering'] = $round->students()->notEntering()->count();

        return ['division' => $division, 'round' => $totals];
    }

    /**
     * @param  array<string, string>  $columns
     * @param  list<string>  $ids
     * @param  array<array-key, mixed>  $names
     * @param  array<string, StatValue>  $values
     * @param  callable(string, string): string  $key
     * @return StatTable
     */
    private static function table(string $tableKey, string $caption, array $columns, array $ids, array $names, array $values, callable $key, bool $rowTotals): array
    {
        $rows = [];
        foreach ($ids as $id) {
            $cells = [];
            foreach (array_keys($columns) as $column) {
                $cells[$column] = $values[$key($column, $id)];
            }
            $rows[] = [
                'label' => (string) ($names[$id] ?? ''),
                'cells' => $cells,
                'total' => $rowTotals ? $values["students.$id"] : null,
            ];
        }
        $totals = [];
        foreach (array_keys($columns) as $column) {
            $totals[$column] = $values[$key($column, 'total')];
        }
        $columnList = [];
        foreach ($columns as $column => $label) {
            $columnList[] = ['key' => $column, 'label' => $label];
        }

        return [
            'key' => $tableKey,
            'caption' => $caption,
            'columns' => $columnList,
            'rows' => $rows,
            'totals' => $totals,
            'grand_total' => $rowTotals ? $values['students.total'] : null,
        ];
    }
}
