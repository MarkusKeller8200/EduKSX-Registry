<?php

namespace App\Statistics;

use App\Access\HouseSight;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Division;
use App\Transition\MunicipalityCounts;
use App\Transition\Process\AppealOutcome;
use App\Transition\Process\EffectivePlacement;
use App\Transition\SchoolModel;

/**
 * Statistik einer Einschulung (#64, KONZEPT-ADMIN AD17, AD18; #55; Auflage 88): nur Aggregate, keine Namen, kein K3/K4
 * und keine daraus abgeleiteten Zählungen (U15). Feste Dimensionen nach Auflage 88: Einschulung × Gemeinde × Abteilung;
 * Zuteilungsentscheide, Formular und Anmeldungen Gymnasium/Privatschule nur als Total der Sek je Einschulung. Alle
 * Kennzahlen laufen durch ein gemeinsames {@see SuppressionModel}; Rohwerte unter der Schwelle verlassen den Server nie.
 * Die Verteilung A/B/C wird immer mitgerechnet (gleiches Muster für alle), aber nur mit `statistics.read_sensitive`
 * ausgeliefert. Ohne das Recht (#564, Auflage 1564) verlassen auch die Totale zu den Zuteilungsentscheiden den Server nicht,
 * und die Unterdrückung rechnet nur mit den ausgelieferten Werten. Führt die Einschulung Niveaufächer (#124), kommt mit `statistics.read_sensitive` die Tabelle «Stufen je
 * Niveaufach» dazu: nur Total der Sek (keine Gemeinde, keine Kreuzung mit der Abteilung), Quelle die massgebende
 * Zuteilung (EffectivePlacement: Rekurs → Schulpflege → ZE2 → ZE1, Auflage 321), Kleinzahlregel über dasselbe Modell.
 *
 * @phpstan-import-type StatValue from SmallCounts
 *
 * @phpstan-type StatTable array{key: string, caption: string, row_header: string, columns: list<array{key: string, label: string}>,
 *     rows: list<array{label: string, cells: array<string, StatValue>, total: StatValue|null}>,
 *     totals: array<string, StatValue>|null, grand_total: StatValue|null}
 */
final class RoundStatistics
{
    /** Totale der Sek je Einschulung (Auflage 88: nicht je Gemeinde). */
    public const ROUND_TOTALS = [
        'decided' => 'Zuteilungsentscheid eingereicht',
        'ze2' => 'davon ZE2',
        'completed' => 'Formular abgeschlossen',
        'gymnasium' => 'Gymnasium angemeldet',
        'private_school' => 'Privatschule angemeldet',
        // #67 (U31): eigene Zahl, Kleinzahlregel wie alle Zellen (Datenschutz-Auflage 201)
        'not_entering' => 'Kein Eintritt in die Sek',
    ];

    /**
     * @return array{tables: list<StatTable>, round_totals: list<array{key: string, label: string, value: StatValue}>,
     *     classes_count: int, students_total: StatValue}
     */
    public static function for(TransitionRound $round, bool $sensitive, HouseSight $sight): array
    {
        ['classes' => $classes, 'students' => $students] = MunicipalityCounts::forRound($round, $sight);
        // archivierte Schulgemeinden nur, solange sie in dieser Einschulung Kinder haben
        $municipalities = SendingMunicipality::query()->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn (SendingMunicipality $m): bool => $m->archived_at === null || ($students[$m->id] ?? 0) > 0)->values();
        $schoolModel = SchoolModel::fromRound($round);
        $raw = self::rawCounts($round, $schoolModel, $sensitive, $sight);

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

        // Abteilung je Gemeinde: A + B + C + ohne = Kinder der Gemeinde. Ohne das Recht gar nicht im Modell (Auflage 1564).
        $divisions = $sensitive ? [...array_map(fn (Division $d): string => $d->value, Division::cases()), 'none'] : [];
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
        foreach ($sensitive ? [...$ids, 'total'] : [] as $id) {
            $model->line(array_map(fn (string $column): string => "division.$column.$id", $divisions), ["students.$id"]);
        }

        // Totale der Sek: mit Entscheid ≈ A + B + C (Entscheide ohne Abteilung machen die Gleichung nur unschärfer)
        $roundTotalLabels = self::roundTotals($schoolModel);
        if (! $sensitive) {
            unset($roundTotalLabels['decided'], $roundTotalLabels['ze2']);
        }
        foreach (array_keys($roundTotalLabels) as $key) {
            $model->add("round.$key", $raw['round'][$key] ?? 0);
        }
        // Ist das Total verborgen, grenzte ein Wert über der Summe der sichtbaren Gemeinden die kleine Gemeinde ein (Auflage 1790)
        $visibleSum = array_sum(array_filter($published['cells'], is_int(...)));
        foreach (is_array($published['total']) ? array_intersect(['decided', 'completed'], array_keys($roundTotalLabels)) : [] as $key) {
            $value = $raw['round'][$key] ?? 0;
            if ($value > $visibleSum && $value >= SmallCounts::threshold()) {
                $model->addFixed("round.$key", $value, ['suppressed' => 'secondary']);
            }
        }
        // Rest («noch nicht abgeschlossen», «noch ohne Entscheid»): nie ausgeliefert, aber mit Kleinzahlregel, sonst zeigte
        // «118 von 120» die Zahl 2 (#662, Auflage 1790)
        foreach (array_intersect(['decided', 'completed'], array_keys($roundTotalLabels)) as $key) {
            $rest = array_sum($studentCounts) - ($raw['round'][$key] ?? 0);
            if (is_array($published['total'])) {
                // mit dem Total ist auch der Rest verborgen, der Wert selbst darf darum stehen bleiben
                $model->addFixed("rest.$key", $rest, ['suppressed' => 'secondary']);
            } else {
                $model->add("rest.$key", $rest);
            }
            $model->line(["round.$key", "rest.$key"], ['students.total']);
        }
        if ($sensitive) {
            $model->line(['division.A.total', 'division.B.total', 'division.C.total'], ['round.decided']);
        }

        // Stufen je Niveaufach (#124, Auflagen 321, 322): je Fach Stufen + ohne = Kinder total; nur Total der Sek
        $levelColumns = [...$schoolModel->levelValues(), 'none'];
        foreach ($sensitive ? $schoolModel->subjectValues() : [] as $subject) {
            foreach ($levelColumns as $column) {
                $model->add("levels.$subject.$column", $raw['levels'][$subject][$column] ?? 0);
            }
            $model->line(array_map(fn (string $column): string => "levels.$subject.$column", $levelColumns), ['students.total']);
        }

        $values = $model->solve();
        $names = $municipalities->pluck('name', 'id')->all();

        $tables = [self::table('students', 'Kinder je Schulgemeinde (Anzahl)', ['students' => 'Kinder'], $ids, $names, $values, fn (string $column, string $id): string => "students.$id", false)];
        if ($sensitive) {
            $columns = [];
            foreach (Division::cases() as $division) {
                $columns[$division->value] = 'Abteilung '.$division->value;
            }
            $columns['none'] = 'Noch ohne Abteilung';
            $tables[] = self::table('division', 'Verteilung der Abteilungen je Schulgemeinde (Anzahl Kinder)', $columns, $ids, $names, $values, fn (string $column, string $id): string => "division.$column.$id", true);
            if ($schoolModel->hasLevels()) {
                $tables[] = self::levelTable($schoolModel, $levelColumns, $values);
            }
        }

        $roundTotals = [];
        foreach ($roundTotalLabels as $key => $label) {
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
     * Totale der Sek; ohne Formular der Sekundarschule (#124, M6, Auflage 328) ohne Gymnasium und Privatschule.
     *
     * @return array<string, string>
     */
    public static function roundTotals(SchoolModel $schoolModel): array
    {
        return $schoolModel->schoolForm ? self::ROUND_TOTALS : array_diff_key(self::ROUND_TOTALS, ['gymnasium' => true, 'private_school' => true]);
    }

    /**
     * Rohzahlen; verlassen diese Klasse nie.
     *
     * @return array{division: array<string, array<string, int>>, round: array<string, int>, levels: array<string, array<string, int>>}
     */
    private static function rawCounts(TransitionRound $round, SchoolModel $schoolModel, bool $sensitive, HouseSight $sight): array
    {
        $division = [];
        $totals = [];

        // Gemeinde je Kind direkt am Kind, auch ohne Klasse (#159 Teil B); nur eintretende Kinder (#67, U31)
        $municipalityOf = $sight->students($round->students())->entering()
            ->pluck('transition_students.sending_municipality_id', 'transition_students.id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        // jüngster eingereichter Entscheid je Kind (Abteilung verschlüsselt, daher in PHP)
        $latest = [];
        PlacementDecision::query()
            ->whereIn('transition_student_id', $sensitive ? array_keys($municipalityOf) : [])
            ->where('status', '!=', 'draft')
            ->orderBy('stage')
            ->orderBy('id')
            ->get(['id', 'organization_id', 'transition_student_id', 'stage', 'division', 'appeal_outcome', 'appeal_division', 'appeal_decided_on'])
            ->each(function (PlacementDecision $decision) use (&$latest): void {
                $latest[$decision->transition_student_id] = $decision;
            });

        foreach ($municipalityOf as $studentId => $municipalityId) {
            $decision = $latest[$studentId] ?? null;
            $value = $decision !== null ? (self::division($decision)->value ?? 'none') : 'none';
            $division[$municipalityId][$value] = ($division[$municipalityId][$value] ?? 0) + 1;
            if ($decision !== null) {
                $totals['decided'] = ($totals['decided'] ?? 0) + 1;
                if ($decision->stage >= 2) {
                    $totals['ze2'] = ($totals['ze2'] ?? 0) + 1;
                }
            }
        }

        // Gymnasium/Privatschule nur mit dem Formular der Sekundarschule (#124, M6): sonst gar nicht lesen
        $schoolForm = $schoolModel->schoolForm;
        TransitionForm::query()
            ->whereIn('transition_student_id', array_keys($municipalityOf))
            ->get($schoolForm
                ? ['id', 'organization_id', 'transition_student_id', 'submitted_at', 'is_registered_gymnasium', 'is_registered_private_school']
                : ['id', 'organization_id', 'transition_student_id', 'submitted_at'])
            ->each(function (TransitionForm $form) use (&$totals, $schoolForm): void {
                $flags = ['completed' => $form->submitted_at !== null] + ($schoolForm ? [
                    'gymnasium' => (bool) $form->is_registered_gymnasium,
                    'private_school' => (bool) $form->is_registered_private_school,
                ] : []);
                foreach ($flags as $key => $set) {
                    if ($set) {
                        $totals[$key] = ($totals[$key] ?? 0) + 1;
                    }
                }
            });

        $totals['not_entering'] = $sight->students($round->students())->notEntering()->count();

        return ['division' => $division, 'round' => $totals, 'levels' => $sensitive ? self::rawLevels($schoolModel, array_keys($municipalityOf)) : []];
    }

    /** Abteilung eines Entscheids; ein entschiedener Rekurs «geändert» zählt mit seiner Abteilung (#743), wie bei EffectivePlacement. */
    private static function division(PlacementDecision $decision): ?Division
    {
        $changed = $decision->stage === 3 && $decision->appeal_decided_on !== null && $decision->appeal_outcome === AppealOutcome::Changed->value
            ? Division::tryFrom((string) $decision->appeal_division) : null;

        return $changed ?? Division::tryFrom((string) $decision->division);
    }

    /**
     * Stufen je Niveaufach aus der massgebenden Zuteilung (#124, Auflage 321); Kinder ohne massgebende Stufe in «none».
     *
     * @param  list<int|string>  $studentIds  eintretende Kinder der Einschulung
     * @return array<string, array<string, int>>
     */
    private static function rawLevels(SchoolModel $schoolModel, array $studentIds): array
    {
        if (! $schoolModel->hasLevels()) {
            return [];
        }
        $counts = [];
        TransitionStudent::query()->whereIn('id', $studentIds)->with(['placementDecisions', 'form'])->get()
            ->each(function (TransitionStudent $student) use ($schoolModel, &$counts): void {
                $levels = EffectivePlacement::of($student)->levels ?? [];
                foreach ($schoolModel->subjectValues() as $subject) {
                    $value = $levels[$subject] ?? null;
                    $column = is_string($value) && in_array($value, $schoolModel->levelValues(), true) ? $value : 'none';
                    $counts[$subject][$column] = ($counts[$subject][$column] ?? 0) + 1;
                }
            });

        return $counts;
    }

    /**
     * Tabelle «Stufen je Niveaufach»: Zeilen = Fächer, Spalten = Stufen + ohne, Zeilentotal = Kinder total (kein
     * Spaltentotal: Fächer lassen sich nicht zusammenzählen).
     *
     * @param  list<string>  $levelColumns
     * @param  array<string, StatValue>  $values
     * @return StatTable
     */
    private static function levelTable(SchoolModel $schoolModel, array $levelColumns, array $values): array
    {
        $columns = [];
        foreach ($levelColumns as $column) {
            $columns[] = ['key' => $column, 'label' => $column === 'none' ? 'Ohne massgebende Stufe' : 'Stufe '.$column];
        }
        $rows = [];
        foreach ($schoolModel->subjects as $subject) {
            $cells = [];
            foreach ($levelColumns as $column) {
                $cells[$column] = $values["levels.{$subject->value}.$column"];
            }
            $rows[] = ['label' => $subject->label(), 'cells' => $cells, 'total' => $values['students.total']];
        }

        return [
            'key' => 'levels',
            'caption' => 'Stufen je Niveaufach (Total Sek, Anzahl Kinder)',
            'row_header' => 'Niveaufach',
            'columns' => $columns,
            'rows' => $rows,
            'totals' => null,
            'grand_total' => null,
        ];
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
            'row_header' => 'Schulgemeinde',
            'columns' => $columnList,
            'rows' => $rows,
            'totals' => $totals,
            'grand_total' => $rowTotals ? $values['students.total'] : null,
        ];
    }
}
