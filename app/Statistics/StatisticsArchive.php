<?php

namespace App\Statistics;

use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStatistic;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Retention\RetentionDates;
use App\Support\Organization;
use App\Transition\ExitOutcome;
use App\Transition\LevelSubject;
use App\Transition\Process\EffectivePlacement;
use App\Transition\SchoolModel;
use Carbon\CarbonImmutable;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Statistik je Schuljahr, die nach der Löschung der Kinder bleibt (#615, Entscheid 26.12.2026, Auflage 1629). Festgehalten
 * werden nur Anzahlen und nur diese: Kinder, Mädchen und Knaben; Kinder je Schulgemeinde, Schulhaus und Klasse; Anmeldungen
 * Privatschule und Gymnasium, bestandene Gymiprüfungen; Kinder mit sonderpädagogischen Massnahmen; Zuteilungen je
 * Abteilung und je Anforderungsstufe. Keine Kreuzung dieser Merkmale, kein Verweis auf ein Kind, keine Namen von Personen.
 *
 * Einmal je Einschulung, unmittelbar bevor die ersten dieser Angaben gelöscht werden: im Lösch-Job vor der Rückseite
 * (31. Oktober), sonst vor «Übertrittsdaten löschen». Danach ändert sich nichts mehr. Ein Kind «nicht eintretend» zählt
 * wie in der laufenden Statistik nicht mit.
 *
 * @phpstan-import-type StatValue from SmallCounts
 * @phpstan-import-type StatTable from RoundStatistics
 *
 * @phpstan-type Row array{metric: string, value_key?: string, municipality_name?: string, school_name?: string, class_name?: string, students_count: int}
 */
final class StatisticsArchive
{
    /** Totale der Sek; die mit true gibt es nur mit `statistics.read_sensitive`. */
    private const TOTALS = [
        'girls' => ['Mädchen', false],
        'boys' => ['Knaben', false],
        'gender_unknown' => ['Geschlecht nicht erfasst', false],
        'private_school' => ['Privatschule', false],
        'gymnasium' => ['Gymnasium angemeldet', false],
        'gymnasium_passed' => ['Gymiprüfung bestanden', true],
        'special_needs' => ['Kinder mit sonderpädagogischen Massnahmen', true],
    ];

    /** Ab hier löscht der Lösch-Job Angaben, aus denen die Statistik rechnet. */
    public static function due(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::specialNeedsDue($round)->min(RetentionDates::personalDue($round));
    }

    public static function exists(TransitionRound $round): bool
    {
        return TransitionStatistic::query()->where('transition_round_id', $round->id)->exists();
    }

    /** Einmal festhalten; ohne Kinder oder wenn schon festgehalten: nichts. */
    public static function freeze(TransitionRound $round, CarbonImmutable $asOf): bool
    {
        return DB::transaction(function () use ($round, $asOf): bool {
            $locked = TransitionRound::query()->lockForUpdate()->find($round->id);
            if (! $locked instanceof TransitionRound || self::exists($locked)) {
                return false;
            }
            $rows = self::collect($locked, $asOf);
            if ($rows === []) {
                return false;
            }
            foreach ($rows as $row) {
                TransitionStatistic::query()->create(['transition_round_id' => $locked->id] + $row);
            }
            SecurityLog::record('statistics.archived', Organization::id(), ['round_id' => $locked->id, 'rows' => count($rows)]);

            return true;
        });
    }

    /** @return list<Row> */
    private static function collect(TransitionRound $round, CarbonImmutable $asOf): array
    {
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->entering()
            ->with(['details', 'form', 'measures', 'placementDecisions', 'transitionClass.school.municipality', 'municipality'])->get();
        if ($students->isEmpty()) {
            return [];
        }
        $model = SchoolModel::fromRound($round);
        $labels = self::classLabels($round);
        $places = [];
        $totals = array_fill_keys(array_keys(self::TOTALS), 0);
        $divisions = array_fill_keys([...$model->divisionValues(), 'none'], 0);
        $levels = [];
        foreach ($model->hasLevels() ? $model->subjectValues() : [] as $subject) {
            $levels[$subject] = array_fill_keys([...$model->levelValues(), 'none'], 0);
        }
        foreach ($students as $student) {
            $class = $student->transitionClass;
            $place = [$student->municipality->name, $class?->school->name, $class !== null ? $labels[$class->id] : null];
            $key = $class->id ?? 'm.'.$student->sending_municipality_id;
            $places[$key] ??= ['place' => $place, 'count' => 0];
            $places[$key]['count']++;

            $outcome = $student->exitOutcome();
            $form = $student->form;
            $totals[match ($student->details?->gender) {
                'female' => 'girls', 'male' => 'boys', default => 'gender_unknown',
            }]++;
            $totals['private_school'] += (int) ($form?->is_registered_private_school === true || $outcome === ExitOutcome::PrivateSchool);
            $totals['gymnasium'] += (int) ($form?->is_registered_gymnasium === true);
            $totals['gymnasium_passed'] += (int) ($outcome === ExitOutcome::GymnasiumPassed);
            $totals['special_needs'] += (int) ($form?->special_needs_required === true || $student->measures->isNotEmpty());

            $placement = EffectivePlacement::of($student);
            $division = $placement?->division->value;
            $divisions[$division !== null && isset($divisions[$division]) ? $division : 'none']++;
            foreach (array_keys($levels) as $subject) {
                $level = $placement->levels[$subject] ?? 'none';
                $levels[$subject][isset($levels[$subject][$level]) ? $level : 'none']++;
            }
        }
        if (! $model->schoolForm) {
            unset($totals['private_school'], $totals['gymnasium']);
        }
        // Rückseite schon gelöscht (erster Lauf nach dem 31. Oktober): keine Zahl statt einer falschen Null
        $erased = $totals['special_needs'] === 0 && $asOf->gte(RetentionDates::specialNeedsDue($round)->addDay());
        if (! $model->specialNeedsPage || $erased) {
            unset($totals['special_needs']);
        }

        $rows = [];
        foreach ($places as ['place' => [$municipality, $school, $class], 'count' => $count]) {
            $rows[] = array_filter(['metric' => 'class', 'municipality_name' => $municipality, 'school_name' => $school, 'class_name' => $class], fn (?string $v): bool => $v !== null) + ['students_count' => $count];
        }
        foreach ($totals as $metric => $count) {
            $rows[] = ['metric' => $metric, 'students_count' => $count];
        }
        foreach ($divisions as $division => $count) {
            $rows[] = ['metric' => 'division', 'value_key' => (string) $division, 'students_count' => $count];
        }
        foreach ($levels as $subject => $counts) {
            foreach ($counts as $level => $count) {
                $rows[] = ['metric' => 'level', 'value_key' => $subject.'.'.$level, 'students_count' => $count];
            }
        }

        return $rows;
    }

    /**
     * Bezeichnung je Klasse ohne Namen der Klassenlehrperson: Steht er im Namen der Klasse, wird sie nummeriert.
     *
     * @return array<string, string>
     */
    private static function classLabels(TransitionRound $round): array
    {
        $names = [];
        TransitionTeacher::query()->where('transition_round_id', $round->id)->get()
            ->each(function (TransitionTeacher $teacher) use (&$names): void {
                foreach (preg_split('/[\s\-]+/u', $teacher->family_name.' '.$teacher->given_name) ?: [] as $part) {
                    if (mb_strlen($part) >= 2) {
                        $names[] = $part;
                    }
                }
            });
        $labels = [];
        $numbers = [];
        /** @var Collection<int, TransitionClass> $classes */
        $classes = TransitionClass::query()->where('transition_round_id', $round->id)->orderBy('name')->orderBy('id')->get();
        foreach ($classes as $class) {
            $number = $numbers[$class->sending_school_id] = ($numbers[$class->sending_school_id] ?? 0) + 1;
            $named = array_filter($names, fn (string $name): bool => mb_strlen($name) >= 4
                ? mb_stripos($class->name, $name) !== false
                : preg_match('/(?<!\pL)'.preg_quote($name, '/').'(?!\pL)/iu', $class->name) === 1);
            $labels[$class->id] = $named === [] ? $class->name : 'Klasse '.$number;
        }

        return $labels;
    }

    /**
     * Ausgabe wie {@see RoundStatistics::for()}, mit derselben Kleinzahlregel. Abteilungen, Stufen, bestandene Prüfungen und
     * sonderpädagogische Massnahmen nur mit `statistics.read_sensitive`; ohne das Recht rechnet auch die Unterdrückung
     * nicht mit ihnen (Auflage 1564).
     *
     * @return array{tables: list<StatTable>, round_totals: list<array{key: string, label: string, value: StatValue}>,
     *     classes_count: int, students_total: StatValue, archived_on: string|null, missing: list<string>}
     */
    public static function for(TransitionRound $round, bool $sensitive): array
    {
        $rows = TransitionStatistic::query()->where('transition_round_id', $round->id)->get();
        $model = new SuppressionModel;

        $places = $rows->where('metric', 'class')
            ->sortBy(fn (TransitionStatistic $r): array => [$r->municipality_name, $r->school_name ?? "\u{FFFF}", $r->class_name ?? "\u{FFFF}"])->values();
        $model->add('total', (int) $places->sum('students_count'));
        $groups = ['municipality' => [], 'school' => [], 'class' => []];
        $children = [];
        foreach ($places as $i => $row) {
            $municipality = (string) $row->municipality_name;
            $school = $row->school_name ?? 'ohne Klasse';
            $ids = ["m.$municipality", "s.$municipality.$school", "c.$i"];
            $groups['municipality'][$ids[0]] = $municipality;
            $groups['school'][$ids[1]] = "$municipality, $school";
            $groups['class'][$ids[2]] = $row->class_name !== null ? "$municipality, $school, {$row->class_name}" : "$municipality, ohne Klasse";
            $children['total'][$ids[0]] = $row->students_count + ($children['total'][$ids[0]] ?? 0);
            $children[$ids[0]][$ids[1]] = $row->students_count + ($children[$ids[0]][$ids[1]] ?? 0);
            $children[$ids[1]][$ids[2]] = $row->students_count;
        }
        foreach ($children as $parent => $counts) {
            foreach ($counts as $id => $count) {
                $model->add($id, $count);
            }
            $model->line(array_keys($counts), [$parent]);
        }

        $labels = [];
        foreach (self::TOTALS as $metric => [$label, $restricted]) {
            $row = $rows->firstWhere('metric', $metric);
            if ($row !== null && ($sensitive || ! $restricted)) {
                $model->add("t.$metric", $row->students_count);
                $labels[$metric] = $label;
            }
        }
        $model->line(['t.girls', 't.boys', 't.gender_unknown'], ['total']);

        $divisions = [];
        $levels = [];
        foreach ($sensitive ? $rows->whereIn('metric', ['division', 'level']) : [] as $row) {
            $key = (string) $row->value_key;
            $model->add("{$row->metric}.$key", $row->students_count);
            if ($row->metric === 'division') {
                $divisions[] = $key;
            } else {
                [$subject, $level] = explode('.', $key, 2);
                $levels[$subject][] = $level;
            }
        }
        if ($divisions !== []) {
            $divisions = self::ordered($divisions);
            $model->line(array_map(fn (string $d): string => "division.$d", $divisions), ['total']);
        }
        foreach ($levels as $subject => $keys) {
            $levels[$subject] = self::ordered($keys);
            $model->line(array_map(fn (string $l): string => "level.$subject.$l", $keys), ['total']);
        }
        $values = $model->solve();

        $tables = [];
        foreach (['municipality' => ['students', 'Kinder je Schulgemeinde (Anzahl)', 'Schulgemeinde'], 'school' => ['schools', 'Kinder je Schulhaus (Anzahl)', 'Schulhaus'], 'class' => ['classes', 'Kinder je Klasse (Anzahl)', 'Klasse']] as $level => [$key, $caption, $header]) {
            $tables[] = [
                'key' => $key, 'caption' => $caption, 'row_header' => $header,
                'columns' => [['key' => 'students', 'label' => 'Kinder']],
                'rows' => array_map(fn (string $id, string $label): array => ['label' => $label, 'cells' => ['students' => $values[$id]], 'total' => null], array_keys($groups[$level]), array_values($groups[$level])),
                'totals' => ['students' => $values['total']], 'grand_total' => null,
            ];
        }
        if ($divisions !== []) {
            $tables[] = self::table('division', 'Zuteilungen je Abteilung (Total Sek, Anzahl Kinder)', 'Zuteilung', 'Abteilung ', 'Ohne massgebende Zuteilung',
                ['Total Sek' => 'division'], $divisions, $values);
        }
        if ($levels !== []) {
            $lines = [];
            foreach (array_keys($levels) as $subject) {
                $lines[LevelSubject::tryFrom($subject)?->label() ?? $subject] = "level.$subject";
            }
            $tables[] = self::table('levels', 'Stufen je Niveaufach (Total Sek, Anzahl Kinder)', 'Niveaufach', 'Stufe ', 'Ohne massgebende Stufe', $lines, array_values($levels)[0], $values);
        }

        return [
            'tables' => $tables,
            'round_totals' => array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label, 'value' => $values["t.$key"]], array_keys($labels), array_values($labels)),
            'classes_count' => $places->whereNotNull('class_name')->count(),
            'students_total' => $values['total'],
            'archived_on' => $rows->first()?->created_at?->timezone(RetentionDates::TIMEZONE)->toDateString(),
            'missing' => $sensitive && $rows->firstWhere('metric', 'special_needs') === null ? [self::TOTALS['special_needs'][0]] : [],
        ];
    }

    /**
     * @param  array<string, string>  $lines  Beschriftung → Anfang der Kennung
     * @param  list<string>  $columns
     * @param  array<string, StatValue>  $values
     * @return StatTable
     */
    private static function table(string $key, string $caption, string $header, string $prefix, string $none, array $lines, array $columns, array $values): array
    {
        $rows = [];
        foreach ($lines as $label => $id) {
            $cells = [];
            foreach ($columns as $column) {
                $cells[$column] = $values["$id.$column"];
            }
            $rows[] = ['label' => $label, 'cells' => $cells, 'total' => $values['total']];
        }

        return [
            'key' => $key, 'caption' => $caption, 'row_header' => $header,
            'columns' => array_map(fn (string $c): array => ['key' => $c, 'label' => $c === 'none' ? $none : $prefix.$c], $columns),
            'rows' => $rows, 'totals' => null, 'grand_total' => null,
        ];
    }

    /**
     * Reihenfolge A, B, C bzw. I, II, III, «ohne» am Schluss.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private static function ordered(array $keys): array
    {
        usort($keys, fn (string $a, string $b): int => [$a === 'none', $a] <=> [$b === 'none', $b]);

        return $keys;
    }
}
