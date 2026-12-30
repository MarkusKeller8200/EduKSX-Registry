<?php

namespace App\Transition\ClassAssignment;

use App\Models\PlacementWish;
use App\Models\SecondaryClassAssignment;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Transition\Process\EffectivePlacement;
use App\Transition\Process\WishKind;
use App\Transition\Process\WishOutcome;

/**
 * Vorschlag für die Verteilung auf die Sek-Klassen (#742, U98, Auflagen 2050–2060). Berechnet nur einen Entwurf; wirksam wird er erst,
 * wenn eine berechtigte Person die Variante übernimmt. Ohne externen Dienst, gleiche Daten ergeben das gleiche Ergebnis.
 *
 * Fest: Abteilung der Klasse, Plätze, bestehende Klasse bzw. bestehendes Schulhaus. Danach entscheiden die Gewichte in dieser Reihenfolge:
 * Trennungswunsch, als «Berücksichtigt» vermerkter Schulhauswunsch (#861), Schulhausregel, übrige Wünsche, gleiche Klassengrösse, Mischung nach Geschlecht.
 *
 * Das Geschlecht wird nur hier gelesen und verlässt diese Klasse nie (Auflage 2053). Freitexte und besondere Angaben werden nicht gelesen.
 * Für ein Schulhaus (#801, Auflage 2467) zählen nur seine Klassen, seine Kinder und deren Wünsche. Verteilt wird, wessen Schulhaus
 * feststeht; ohne Schulhaus oder mit bewilligtem Wunsch in ein anderes bleibt ein Kind offen.
 *
 * Ob ein Wunsch in der Oberfläche als erfüllt gilt, sagt allein resources/js/lib/wish-check.ts.
 */
final class AssignmentSuggestion
{
    private const SEPARATION = 10_000_000.0;

    /** Die Schule hat dem Schulhauswunsch schon zugestimmt: Er geht der Regel vor (#861) */
    private const GRANTED_HOUSE = 1_000_000.0;

    private const HOUSE_RULE = 100_000.0;

    private const WISH = 1_000.0;

    private const SIZE = 1.0;

    /** So klein, dass die Mischung nur bei gleicher Klassengrösse entscheidet (Auflage 2059) */
    private const MIX = 0.001;

    private const MAX_ROUNDS = 8;

    /** @var array<string, array{house: string, seats: int|null, division: string|null}> */
    private array $classes = [];

    /** @var array<string, string> Kind → Klasse */
    private array $placed = [];

    /** @var array<string, int> Klasse → Anzahl Kinder */
    private array $size = [];

    /** @var array<string, int> Klasse → Überhang in der Mischung */
    private array $balance = [];

    /** @var array<string, int> Kind → 1 oder -1, ohne Angabe nicht enthalten */
    private array $gender = [];

    /** @var array<string, string> Kind → Schulhaus nach der Regel */
    private array $rule = [];

    /** @var array<string, list<array{kind: string, other: string|null, house: string|null, weight: float, classes: list<string>}>> Wünsche, die ein Kind betreffen */
    private array $wishes = [];

    /** @var array<string, list<string>> verschiebbares Kind → mögliche Klassen */
    private array $options = [];

    private function __construct() {}

    /**
     * @return array{places: array<string, array{house_id: string, class_id: string|null}>, suggested: int, gender_used: bool}
     */
    public static function for(TransitionRound $round, ?string $houseId = null): array
    {
        return (new self)->run($round, $houseId);
    }

    /** @return array{places: array<string, array{house_id: string, class_id: string|null}>, suggested: int, gender_used: bool} */
    private function run(TransitionRound $round, ?string $only): array
    {
        foreach (ClassAssignmentOverview::houses($round) as $house) {
            if ($only !== null && $house->id !== $only) {
                continue;
            }
            foreach ($house->classes as $class) {
                $this->classes[$class->id] = [
                    'house' => $house->id,
                    'seats' => $house->archived_at !== null ? 0 : $class->seats($round->planned_class_sizes),
                    'division' => $class->division,
                ];
                $this->size[$class->id] = 0;
                $this->balance[$class->id] = 0;
            }
        }
        $students = ClassAssignmentVariants::learners($round, $only, ['transitionClass'])
            ->filter(fn (TransitionStudent $s): bool => EffectivePlacement::of($s) !== null || $s->classAssignment?->secondary_class_id !== null)->sortBy('id')->values();
        $this->readWishes($round, $only === null ? null : array_fill_keys($students->modelKeys(), true));
        $this->readGender($students->modelKeys());
        if ($only !== null) {
            $this->reserveUnseen($round, $students->modelKeys());
        }

        $suggest = SecondaryHouseRules::suggester($round);
        $places = [];
        foreach ($students as $student) {
            $current = $student->classAssignment;
            if (EffectivePlacement::of($student) === null) {
                // Zuteilung nicht mehr massgebend: bleibt, wo sie ist, und belegt dort einen Platz
                $this->put($student->id, (string) $current?->secondary_class_id);

                continue;
            }
            if ($current?->secondary_class_id !== null) {
                $places[$student->id] = ['house_id' => $current->secondary_school_house_id, 'class_id' => $current->secondary_class_id];
                $this->put($student->id, $current->secondary_class_id);

                continue;
            }
            $house = $current?->secondary_school_house_id;
            $rule = $suggest($student->transitionClass?->sending_school_id);
            if ($house === null && $rule !== null) {
                $this->rule[$student->id] = $rule;
            }
            if ($only !== null && $house === null && ($this->grantedElsewhere($student->id, $only) ?? $rule !== $only)) {
                continue;
            }
            $division = EffectivePlacement::of($student)->division->value;
            $this->options[$student->id] = array_keys(array_filter(
                $this->classes,
                fn (array $c): bool => ($c['division'] === null || $c['division'] === $division) && ($house === null || $c['house'] === $house),
            ));
            $fallback = $house ?? $this->grantedHouse($student->id) ?? $rule;
            if ($fallback !== null) {
                // bleibt so, wenn keine Klasse passt
                $places[$student->id] = ['house_id' => $fallback, 'class_id' => null];
            }
        }

        $this->distribute();
        $suggested = 0;
        foreach (array_keys($this->options) as $id) {
            $class = $this->placed[$id] ?? null;
            if ($class !== null) {
                $places[$id] = ['house_id' => $this->classes[$class]['house'], 'class_id' => $class];
                $suggested++;
            }
        }

        return ['places' => $places, 'suggested' => $suggested, 'gender_used' => $this->gender !== []];
    }

    /**
     * Plätze, die Kinder belegen, welche die Variante nicht zeigt: nur als Zahl.
     *
     * @param  array<array-key, mixed>  $shown
     */
    private function reserveUnseen(TransitionRound $round, array $shown): void
    {
        $taken = SecondaryClassAssignment::query()->where('transition_round_id', $round->id)->whereIn('secondary_class_id', array_keys($this->classes))
            ->whereNotIn('transition_student_id', $shown)->whereHas('student', fn ($q) => $q->placeable())->pluck('secondary_class_id');
        foreach ($taken as $class) {
            $this->size[(string) $class]++;
        }
    }

    /** Bewilligter Schulhauswunsch: true = in ein anderes Schulhaus, false = in dieses, null = keiner */
    private function grantedElsewhere(string $student, string $only): ?bool
    {
        $granted = array_column(array_filter($this->wishes[$student] ?? [], fn (array $w): bool => $w['weight'] === self::GRANTED_HOUSE), 'house');

        return $granted === [] ? null : ! in_array($only, $granted, true);
    }

    /** @param  array<string, true>|null  $only  Kinder, deren Wünsche zählen; null = alle */
    private function readWishes(TransitionRound $round, ?array $only): void
    {
        $teachers = ClassTeachers::of($round);
        $wishes = PlacementWish::query()->visibleTo(true)->where('transition_round_id', $round->id)
            ->where('outcome', '<>', WishOutcome::NotConsidered->value)->orderBy('id')
            ->get(['id', 'transition_student_id', 'kind', 'secondary_school_house_id', 'target_student_id', 'teacher_name', 'outcome']);
        foreach ($wishes as $wish) {
            $kind = WishKind::tryFrom($wish->kind);
            if ($kind === null || $kind->isLegacy() || ($only !== null && ! isset($only[$wish->transition_student_id]))) {
                continue;
            }
            $entry = [
                'kind' => $wish->kind,
                'other' => $wish->target_student_id,
                'house' => $wish->secondary_school_house_id,
                'weight' => $kind === WishKind::SchoolHouse && $wish->outcome === WishOutcome::Considered->value ? self::GRANTED_HOUSE : self::WISH,
                'classes' => $kind === WishKind::WithTeacher ? $teachers->classesFor($wish->teacher_name) : [],
            ];
            $this->wishes[$wish->transition_student_id][] = $entry;
            // der Wunsch betrifft auch das genannte Kind
            if ($kind->needsStudent() && $wish->target_student_id !== null) {
                $this->wishes[$wish->target_student_id][] = ['other' => $wish->transition_student_id] + $entry;
            }
        }
    }

    /** Schulhaus aus einem bewilligten Wunsch, solange dort eine Klasse seiner Abteilung Plätze hat */
    private function grantedHouse(string $student): ?string
    {
        foreach ($this->wishes[$student] ?? [] as $wish) {
            if ($wish['weight'] === self::GRANTED_HOUSE && array_any($this->options[$student], fn (string $class): bool => $this->classes[$class]['house'] === $wish['house'] && $this->classes[$class]['seats'] !== 0)) {
                return $wish['house'];
            }
        }

        return null;
    }

    /** @param  array<array-key, mixed>  $ids */
    private function readGender(array $ids): void
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (TransitionStudentDetail::query()->whereIn('transition_student_id', $chunk)->get(['id', 'transition_student_id', 'gender']) as $detail) {
                if ($detail->gender === 'female' || $detail->gender === 'male') {
                    $this->gender[$detail->transition_student_id] = $detail->gender === 'female' ? 1 : -1;
                }
            }
        }
    }

    private function distribute(): void
    {
        $order = array_keys($this->options);
        // wer am wenigsten Auswahl und am meisten Wünsche hat, zuerst
        usort($order, fn (string $a, string $b): int => [count($this->options[$a]), -count($this->wishes[$a] ?? []), $a]
            <=> [count($this->options[$b]), -count($this->wishes[$b] ?? []), $b]);
        foreach ($order as $id) {
            $this->placeBest($id);
        }
        for ($i = 0; $i < self::MAX_ROUNDS; $i++) {
            $improved = false;
            foreach ($order as $id) {
                $improved = $this->placeBest($id) || (! isset($this->placed[$id]) && $this->makeRoom($id)) || $improved;
            }
            foreach ($order as $n => $a) {
                foreach (array_slice($order, $n + 1) as $b) {
                    $improved = $this->swap($a, $b) || $improved;
                }
            }
            if (! $improved) {
                return;
            }
        }
    }

    /** Kind in die günstigste Klasse mit freiem Platz; bei gleichem Aufwand bleibt es. */
    private function placeBest(string $id): bool
    {
        $from = $this->placed[$id] ?? null;
        $this->take($id);
        $best = $from;
        $cost = $from === null ? INF : $this->cost($id, $from);
        foreach ($this->options[$id] as $class) {
            $seats = $this->classes[$class]['seats'];
            if ($class === $from || ($seats !== null && $this->size[$class] >= $seats)) {
                continue;
            }
            $next = $this->cost($id, $class);
            if ($next < $cost) {
                [$best, $cost] = [$class, $next];
            }
        }
        if ($best !== null) {
            $this->put($id, $best);
        }

        return $best !== $from;
    }

    /** Ohne freien Platz: Rückt jemand aus einer vollen Klasse in eine andere mit freiem Platz, wird der Platz frei. */
    private function makeRoom(string $id): bool
    {
        $best = null;
        $cost = INF;
        foreach ($this->options[$id] as $class) {
            foreach (array_keys($this->placed, $class, true) as $other) {
                foreach ($this->options[$other] ?? [] as $to) {
                    $seats = $this->classes[$to]['seats'];
                    if ($to === $class || ($seats !== null && $this->size[$to] >= $seats)) {
                        continue;
                    }
                    $this->take($other);
                    // nur die Veränderung zählt, nicht was dieses Kind schon vorher kostete
                    $next = $this->pairCost($other, $to, $id, $class) - $this->cost($other, $class);
                    $this->put($other, $class);
                    // Archiviertes Schulhaus oder schon überbelegt: Der frei gewordene Platz muss reichen
                    $limit = $this->classes[$class]['seats'];
                    if ($next < $cost && ($limit === null || $this->size[$class] <= $limit)) {
                        [$best, $cost] = [[$other, $to, $class], $next];
                    }
                }
            }
        }
        if ($best === null) {
            return false;
        }
        [$other, $to, $class] = $best;
        $this->take($other);
        $this->put($other, $to);
        $this->put($id, $class);

        return true;
    }

    /** Zwei Kinder tauschen, wenn das besser ist; die Klassen bleiben gleich gross. */
    private function swap(string $a, string $b): bool
    {
        $x = $this->placed[$a] ?? null;
        $y = $this->placed[$b] ?? null;
        if ($x === null || $y === null || $x === $y || ! in_array($y, $this->options[$a], true) || ! in_array($x, $this->options[$b], true)) {
            return false;
        }
        $this->take($a);
        $this->take($b);
        $before = $this->pairCost($a, $x, $b, $y);
        $after = $this->pairCost($a, $y, $b, $x);
        $better = $after < $before;
        $this->put($a, $better ? $y : $x);
        $this->put($b, $better ? $x : $y);

        return $better;
    }

    private function pairCost(string $a, string $classA, string $b, string $classB): float
    {
        $cost = $this->cost($a, $classA);
        $this->put($a, $classA);
        $cost += $this->cost($b, $classB);
        $this->take($a);

        return $cost;
    }

    private function put(string $id, string $class): void
    {
        $this->placed[$id] = $class;
        $this->size[$class] = ($this->size[$class] ?? 0) + 1;
        $this->balance[$class] = ($this->balance[$class] ?? 0) + ($this->gender[$id] ?? 0);
    }

    private function take(string $id): void
    {
        $class = $this->placed[$id] ?? null;
        if ($class !== null) {
            unset($this->placed[$id]);
            $this->size[$class]--;
            $this->balance[$class] -= $this->gender[$id] ?? 0;
        }
    }

    /** Aufwand, wenn dieses (noch nicht eingeteilte) Kind in die Klasse kommt */
    private function cost(string $id, string $class): float
    {
        $house = $this->classes[$class]['house'];
        // Zunahme der Quadrate: kleine Klassen zuerst
        $cost = self::SIZE * (2 * $this->size[$class] + 1);
        if (isset($this->gender[$id])) {
            $cost += self::MIX * (2 * $this->balance[$class] * $this->gender[$id] + 1);
        }
        if (isset($this->rule[$id]) && $this->rule[$id] !== $house) {
            $cost += self::HOUSE_RULE;
        }
        foreach ($this->wishes[$id] ?? [] as $wish) {
            $other = $wish['other'] !== null ? ($this->placed[$wish['other']] ?? null) : null;
            $cost += match ($wish['kind']) {
                WishKind::NotWithStudent->value => $other === $class ? self::SEPARATION : 0.0,
                WishKind::WithStudent->value => $other !== null && $other !== $class ? self::WISH : 0.0,
                WishKind::SchoolHouse->value => $wish['house'] !== null && $wish['house'] !== $house ? $wish['weight'] : 0.0,
                WishKind::WithTeacher->value => $wish['classes'] !== [] && ! in_array($class, $wish['classes'], true) ? self::WISH : 0.0,
                default => 0.0,
            };
        }

        return $cost;
    }
}
