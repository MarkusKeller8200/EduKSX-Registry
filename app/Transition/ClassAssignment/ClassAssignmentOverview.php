<?php

namespace App\Transition\ClassAssignment;

use App\Access\HouseSight;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\ExitOutcome;
use App\Transition\Process\EffectivePlacement;
use App\Transition\SchoolModel;
use Illuminate\Database\Eloquent\Collection;

/**
 * Zahlen und Listen der Klasseneinteilung (#31, K2, K4, K5). Feste Zahl Abfragen unabhängig von der Zahl der Kinder;
 * die Abteilung ist verschlüsselt und wird in PHP über EffectivePlacement bestimmt (kein GROUP BY). Kinder «nicht
 * eintretend» zählen nirgends.
 *
 * Methoden mit Abteilung bzw. «Zuteilung offen» lesen verschlüsselte Zuteilungen: nur mit
 * placement_decisions.read_sensitive verwenden und protokollieren (ReadLog, Auflagen 524, 527, 529). basicCounts()
 * kommt ohne Zuteilung und ohne Gesamtzahl aus (für alle mit transition_rounds.read).
 */
final class ClassAssignmentOverview
{
    /**
     * Eintretende Kinder der Einschulung mit Einteilung und Zuteilung, ohne Kinder mit Eintritt an eine andere Schule
     * (#324, «nicht einzuteilen»); nur Kinder, die das Konto sieht (#439).
     *
     * @param  array<int|string, mixed>  $with  weitere Beziehungen (auch mit Einschränkung: Name → Closure)
     * @return Collection<int, TransitionStudent>
     */
    public static function students(TransitionRound $round, HouseSight $sight, array $with = []): Collection
    {
        return $sight->students(TransitionStudent::query())->where('transition_round_id', $round->id)->placeable()
            ->with(['classAssignment', 'placementDecisions', 'form', ...$with])
            ->orderBy('family_name')->orderBy('given_name')->orderBy('id')->get();
    }

    /**
     * Kinder «nicht einzuteilen» (#324, U66): eintretend, aber mit Resultat «Eintritt Gymnasium, Sportschule oder
     * Privatschule». Nur Name und Klasse, nie das Resultat (Auflage 1233).
     *
     * @return list<array{id: string, family_name: string, given_name: string, primary_class: string}>
     */
    public static function notPlaced(TransitionRound $round, HouseSight $sight): array
    {
        return array_values($sight->students(TransitionStudent::query())->where('transition_round_id', $round->id)->entering()
            ->whereIn('exit_outcome', ExitOutcome::leavingValues())->with('transitionClass')
            ->orderBy('family_name')->orderBy('given_name')->orderBy('id')->get()
            ->map(fn (TransitionStudent $s): array => [
                'id' => $s->id, 'family_name' => $s->family_name, 'given_name' => $s->given_name, 'primary_class' => $s->className(),
            ])->all());
    }

    /**
     * Ohne Zuteilung (keine Entschlüsselung): eintretende Kinder mit Klasse und nur mit Schulhaus. Bewusst ohne Gesamtzahl
     * der eintretenden Kinder: Zusammen mit ihr liesse sich «nicht eingeteilt» bzw. «Zuteilung offen» errechnen
     * (Auflage 527).
     *
     * @return array{with_class: int, house_only: int}
     */
    public static function basicCounts(TransitionRound $round, HouseSight $sight): array
    {
        $row = SecondaryClassAssignment::query()->where('secondary_class_assignments.transition_round_id', $round->id)
            ->join('transition_students', fn ($j) => $j->on('transition_students.organization_id', '=', 'secondary_class_assignments.organization_id')
                ->on('transition_students.id', '=', 'secondary_class_assignments.transition_student_id'))
            ->whereNull('transition_students.not_entering_at')
            ->when($sight->houses !== null, fn ($q) => $q->whereIn('secondary_class_assignments.secondary_school_house_id', $sight->houses ?? []))
            ->selectRaw(implode(', ', [
                'sum(case when secondary_class_assignments.secondary_class_id is not null then 1 else 0 end) as with_class',
                'sum(case when secondary_class_assignments.secondary_class_id is null then 1 else 0 end) as house_only',
            ]))->toBase()->first();

        return [
            'with_class' => (int) ($row->with_class ?? 0),
            'house_only' => (int) ($row->house_only ?? 0),
        ];
    }

    /**
     * Mit Zuteilung (nur mit read_sensitive): einteilbar (massgebende Zuteilung), davon mit Klasse; nur Schulhaus; nicht
     * eingeteilt; Zuteilung noch offen (ohne massgebende Zuteilung und ohne Einteilung). Summe aus with_class_total,
     * house_only, unassigned und placement_open = entering.
     *
     * @param  Collection<int, TransitionStudent>  $students  aus students()
     * @return array{entering: int, eligible: int, with_class: int, with_class_total: int, house_only: int, unassigned: int, placement_open: int}
     */
    public static function counts(Collection $students): array
    {
        $counts = ['entering' => $students->count(), 'eligible' => 0, 'with_class' => 0, 'with_class_total' => 0, 'house_only' => 0, 'unassigned' => 0, 'placement_open' => 0];
        foreach ($students as $student) {
            $eligible = EffectivePlacement::of($student) !== null;
            $assignment = $student->classAssignment;
            if ($eligible) {
                $counts['eligible']++;
            }
            if ($assignment?->secondary_class_id !== null) {
                $counts['with_class_total']++;
                if ($eligible) {
                    $counts['with_class']++;
                }
            } elseif ($assignment !== null) {
                $counts['house_only']++;
            } elseif ($eligible) {
                $counts['unassigned']++;
            } else {
                $counts['placement_open']++;
            }
        }

        return $counts;
    }

    /**
     * Eingeteilte Kinder, deren Abteilung sich seit der Einteilung geändert hat (Entscheid der Schulpflege, Rekurs, K2.9): Sie sitzen
     * in einer Klasse der früheren Abteilung. Nur mit placement_decisions.read_sensitive verwenden.
     *
     * @param  Collection<int, TransitionStudent>  $students
     */
    public static function divisionChanged(Collection $students): int
    {
        return $students->filter(function (TransitionStudent $student): bool {
            $before = $student->classAssignment?->division_at_assignment;
            $now = $before !== null ? EffectivePlacement::of($student)?->division->value : null;

            return $before !== null && $now !== null && $before !== $now;
        })->count();
    }

    /**
     * Schulhäuser mit Klassen der Einschulung für Auswahl und Übersicht: aktive Schulhäuser und archivierte mit Klassen
     * in dieser Einschulung.
     *
     * @return Collection<int, SecondarySchoolHouse>
     */
    public static function houses(TransitionRound $round): Collection
    {
        $houses = SecondarySchoolHouse::query()->ordered()->get();
        $classes = SecondaryClass::query()->where('transition_round_id', $round->id)->ordered()->get()->groupBy('secondary_school_house_id');

        return $houses->filter(fn (SecondarySchoolHouse $h): bool => $h->archived_at === null || $classes->has($h->id))
            ->each(fn (SecondarySchoolHouse $h) => $h->setRelation('classes', $classes->get($h->id, new Collection)))
            ->values();
    }

    /**
     * Übersicht je Schulhaus und Klasse (K4): Anzahl Kinder; Verteilung nach Abteilung nur mit $students (nur mit
     * read_sensitive, aus students(), damit die Kinder nur einmal geladen und entschlüsselt werden). Ohne $students wird
     * keine Zuteilung gelesen (Auflagen 524, 527). Fremde Schulhäuser nur mit der Gesamtzahl, ohne Klassen (#439).
     *
     * @param  Collection<int, TransitionStudent>|null  $students
     * @return array{houses: list<array<string, mixed>>, divisions: list<string>|null}
     */
    public static function byClass(TransitionRound $round, HouseSight $sight, ?Collection $students = null): array
    {
        $sensitive = $students !== null;
        $assignments = SecondaryClassAssignment::query()->where('transition_round_id', $round->id)
            ->whereHas('student', fn ($q) => $q->whereNull('not_entering_at'))->get();
        $divisions = $sensitive ? SchoolModel::fromRound($round)->divisionValues() : null;
        $byStudent = [];
        foreach ($students ?? [] as $student) {
            $byStudent[$student->id] = EffectivePlacement::of($student)?->division->value;
        }

        $houses = [];
        foreach (self::houses($round) as $house) {
            $inHouse = $assignments->where('secondary_school_house_id', $house->id);
            if (! $sight->includesHouse($house->id)) {
                $houses[] = [
                    'id' => $house->id, 'name' => $house->name, 'archived' => $house->archived_at !== null, 'elsewhere' => $inHouse->count(),
                    'classes' => [], 'class_count' => 0, 'with_class' => 0, 'house_only' => 0, 'by_division' => null,
                ];

                continue;
            }
            $classes = [];
            foreach ($house->classes as $class) {
                $members = $inHouse->where('secondary_class_id', $class->id);
                $classes[] = [
                    'id' => $class->id,
                    'name' => $class->name,
                    // Abteilung der Klasse verrät die Abteilung der Kinder (Auflage 524)
                    'division' => $sensitive ? $class->division : null,
                    'count' => $members->count(),
                    // Plätze verraten die Abteilung (Auflagen 1960, 2065)
                    'seats' => $sensitive ? $class->seats($round->planned_class_sizes) : null,
                    'by_division' => $divisions !== null ? self::distribution($members, $byStudent, $divisions) : null,
                ];
            }
            $houseOnly = $inHouse->whereNull('secondary_class_id');
            $houses[] = [
                'id' => $house->id,
                'name' => $house->name,
                'archived' => $house->archived_at !== null,
                'elsewhere' => null,
                'classes' => $classes,
                'class_count' => count($classes),
                'with_class' => $inHouse->whereNotNull('secondary_class_id')->count(),
                'house_only' => $houseOnly->count(),
                'by_division' => $divisions !== null ? self::distribution($inHouse, $byStudent, $divisions) : null,
            ];
        }

        return ['houses' => $houses, 'divisions' => $divisions];
    }

    /**
     * Eingeteilte, eintretende Kinder je Schulhaus, ohne weitere Angaben: für fremde Schulhäuser (#439).
     *
     * @return array<string, int> Schulhaus-ID → Anzahl
     */
    public static function totals(TransitionRound $round): array
    {
        return SecondaryClassAssignment::query()->where('transition_round_id', $round->id)->whereHas('student', fn ($q) => $q->whereNull('not_entering_at'))
            ->groupBy('secondary_school_house_id')->selectRaw('secondary_school_house_id, count(*) as total')->toBase()->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->secondary_school_house_id => (int) $row->total])->all();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SecondaryClassAssignment>  $assignments
     * @param  array<string, string|null>  $byStudent
     * @param  list<string>  $divisions
     * @return array<string, int>
     */
    private static function distribution(\Illuminate\Support\Collection $assignments, array $byStudent, array $divisions): array
    {
        $counts = array_fill_keys($divisions, 0);
        foreach ($assignments as $assignment) {
            $division = $byStudent[$assignment->transition_student_id] ?? null;
            if ($division !== null && array_key_exists($division, $counts)) {
                $counts[$division]++;
            }
        }

        return $counts;
    }
}
