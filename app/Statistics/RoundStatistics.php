<?php

namespace App\Statistics;

use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Transition\Division;
use App\Transition\MunicipalityCounts;

/**
 * Statistik einer Einschulung je Primarschulgemeinde (#64, KONZEPT-ADMIN AD17, AD18; #55): nur Aggregate, keine Namen,
 * kein K3/K4 und keine daraus abgeleiteten Zählungen (U15). Alle Kennzahlen laufen durch ein gemeinsames
 * {@see SuppressionModel}, damit sich keine unterdrückte Zahl über eine andere Tabelle oder eine andere Seite
 * zurückrechnen lässt. Rohwerte verlassen den Server nie; die Verteilung A/B/C wird immer mitgerechnet (gleiches Muster
 * für alle), aber nur mit `statistics.read_sensitive` ausgeliefert.
 *
 * Kennzahlen (Entscheid Markus 2026-12-06):
 * - Kinder je Gemeinde: wie Übersicht (Zellen nur Kleinzahlregel, Total sekundär) – feste Werte im Modell.
 * - Stand Zuteilungsentscheid: jüngster eingereichter Entscheid je Kind (ohne, ZE1, ZE2); Zeilen summieren zu «Kinder».
 *   Der Stand «Schulpflege» folgt mit dem Prozess VSA (#66, #67).
 * - Formular abgeschlossen, Gymnasium bzw. Privatschule angemeldet (Formular der Klassenlehrperson).
 * - Abteilung A/B/C aus dem jüngsten eingereichten Entscheid; summiert zu ZE1 + ZE2 der Gemeinde.
 *
 * @phpstan-import-type StatValue from SmallCounts
 *
 * @phpstan-type StatTable array{key: string, caption: string, columns: list<array{key: string, label: string}>,
 *     rows: list<array{label: string, cells: array<string, StatValue>, total: StatValue|null}>,
 *     totals: array<string, StatValue>, grand_total: StatValue|null}
 */
final class RoundStatistics
{
    public const STAGE_COLUMNS = ['none' => 'Noch ohne Entscheid', 'ze1' => 'ZE1 eingereicht', 'ze2' => 'ZE2 eingereicht'];

    public const FORM_COLUMNS = ['completed' => 'Formular abgeschlossen', 'gymnasium' => 'Gymnasium angemeldet', 'private_school' => 'Privatschule angemeldet'];

    /**
     * @return array{tables: list<StatTable>, classes_count: int, students_total: StatValue}
     */
    public static function for(TransitionRound $round, bool $sensitive): array
    {
        $municipalities = SendingMunicipality::query()->orderBy('sort_order')->orderBy('name')->get();
        ['classes' => $classes, 'students' => $students] = MunicipalityCounts::forRound($round);
        $raw = self::rawCounts($round);

        $ids = $municipalities->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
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
        $model->line([...array_map(fn (string $id): string => "students.$id", $ids), 'students.total']);

        // Teiltabellen: Zellen, Spaltentotale und Linien
        $groups = [
            'stage' => array_keys(self::STAGE_COLUMNS),
            'form' => array_keys(self::FORM_COLUMNS),
            'division' => array_map(fn (Division $d): string => $d->value, Division::cases()),
        ];
        foreach ($groups as $group => $columns) {
            foreach ($columns as $column) {
                $cellIds = [];
                $sum = 0;
                foreach ($ids as $id) {
                    $value = $raw[$group][$id][$column] ?? 0;
                    $model->add("$group.$column.$id", $value);
                    $cellIds[] = "$group.$column.$id";
                    $sum += $value;
                }
                $model->add("$group.$column.total", $sum);
                $model->line([...$cellIds, "$group.$column.total"]);
            }
        }
        foreach ([...$ids, 'total'] as $id) {
            // Stand: ohne + ZE1 + ZE2 = Kinder der Gemeinde
            $model->line(['stage.none.'.$id, 'stage.ze1.'.$id, 'stage.ze2.'.$id, 'students.'.$id]);
            // Abteilung: A + B + C = ZE1 + ZE2 (Entscheide ohne Abteilung machen die Gleichung nur unschärfer)
            $model->line(['division.A.'.$id, 'division.B.'.$id, 'division.C.'.$id, 'stage.ze1.'.$id, 'stage.ze2.'.$id]);
        }

        $values = $model->solve();
        $names = $municipalities->pluck('name', 'id')->all();

        $tables = [
            self::table('students', 'Kinder je Gemeinde (Anzahl)', ['students' => 'Kinder'], $ids, $names, $values, fn (string $column, string $id): string => "students.$id", false),
            self::table('stage', 'Stand Zuteilungsentscheid je Gemeinde (Anzahl Kinder)', self::STAGE_COLUMNS, $ids, $names, $values, fn (string $column, string $id): string => "stage.$column.$id", true),
            self::table('form', 'Formular und Anmeldungen je Gemeinde (Anzahl Kinder)', self::FORM_COLUMNS, $ids, $names, $values, fn (string $column, string $id): string => "form.$column.$id", false),
        ];
        if ($sensitive) {
            $divisionColumns = [];
            foreach (Division::cases() as $division) {
                $divisionColumns[$division->value] = 'Abteilung '.$division->value;
            }
            $tables[] = self::table('division', 'Verteilung der Abteilungen je Gemeinde (Anzahl Kinder mit Entscheid)', $divisionColumns, $ids, $names, $values, fn (string $column, string $id): string => "division.$column.$id", false);
        }

        return [
            'tables' => $tables,
            'classes_count' => array_sum($classes),
            'students_total' => $values['students.total'],
        ];
    }

    /**
     * Rohzahlen je Gruppe, Gemeinde und Spalte; verlassen diese Klasse nie.
     *
     * @return array<string, array<string, array<string, int>>>
     */
    private static function rawCounts(TransitionRound $round): array
    {
        $raw = ['stage' => [], 'form' => [], 'division' => []];

        // Gemeinde je Kind
        $municipalityOf = $round->students()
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
            $stage = $decision === null ? 'none' : ($decision->stage >= 2 ? 'ze2' : 'ze1');
            $raw['stage'][$municipalityId][$stage] = ($raw['stage'][$municipalityId][$stage] ?? 0) + 1;
            $division = $decision !== null ? Division::tryFrom((string) $decision->division) : null;
            if ($division !== null) {
                $raw['division'][$municipalityId][$division->value] = ($raw['division'][$municipalityId][$division->value] ?? 0) + 1;
            }
        }

        TransitionForm::query()
            ->whereIn('transition_student_id', array_keys($municipalityOf))
            ->get(['id', 'organization_id', 'transition_student_id', 'submitted_at', 'is_registered_gymnasium', 'is_registered_private_school'])
            ->each(function (TransitionForm $form) use (&$raw, $municipalityOf): void {
                $municipalityId = $municipalityOf[$form->transition_student_id];
                $flags = [
                    'completed' => $form->submitted_at !== null,
                    'gymnasium' => (bool) $form->is_registered_gymnasium,
                    'private_school' => (bool) $form->is_registered_private_school,
                ];
                foreach ($flags as $column => $set) {
                    if ($set) {
                        $raw['form'][$municipalityId][$column] = ($raw['form'][$municipalityId][$column] ?? 0) + 1;
                    }
                }
            });

        return $raw;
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
