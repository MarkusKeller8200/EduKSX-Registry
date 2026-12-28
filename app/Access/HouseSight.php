<?php

namespace App\Access;

use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Welche Kinder ein Konto mit einem bestimmten Recht sieht (#439 R1, R3, R6, R7): alle, oder nur Kinder der eigenen Schulhäuser und
 * solche ohne Schulhaus. Schulhaus ist die Einteilung, sonst die Regel des Primarschulhauses; ein archiviertes zählt wie jedes andere
 * (Auflage 1553). Abfrage und einzelnes Kind nutzen dieselbe Bedingung.
 */
final class HouseSight
{
    /** @var array<string, bool> */
    private array $known = [];

    /**
     * @param  list<string>|null  $houses  eigene Schulhäuser; null = keine Beschränkung
     * @param  bool  $remember  Antwort je Kind merken (nur beim Aufbau einer Seite)
     */
    public function __construct(public readonly ?array $houses, private readonly bool $remember = false) {}

    /** Ohne Beschränkung: für Hintergrundaufgaben und Rechte, die eine Schulleitung nicht hat */
    public static function everyone(): self
    {
        return new self(null);
    }

    public function limited(): bool
    {
        return $this->houses !== null;
    }

    /**
     * Abfrage über Kinder einschränken.
     *
     * @template T of Builder<TransitionStudent>|Relation<TransitionStudent, *, *>
     *
     * @param  T  $students
     * @return T
     */
    public function students(Builder|Relation $students): Builder|Relation
    {
        if ($this->houses !== null) {
            $students->where(fn (Builder $q) => $this->condition($q));
        }

        return $students;
    }

    /**
     * Unterabfrage der sichtbaren Kinder einer Einschulung, für `whereIn` auf andere Tabellen.
     *
     * @return Builder<TransitionStudent>
     */
    public function idsIn(string $roundId): Builder
    {
        return $this->students(TransitionStudent::query()->where('transition_students.transition_round_id', $roundId))->select('transition_students.id');
    }

    /**
     * Klassen der Primarschule: nur solche mit einem sichtbaren Kind. Leere Klassen zeigen keine Kinderdaten und bleiben, soweit
     * ihr Primarschulhaus nicht einem anderen Schulhaus gehört.
     *
     * @template T of Builder<TransitionClass>|Relation<TransitionClass, *, *>
     *
     * @param  T  $classes
     * @return T
     */
    public function classes(Builder|Relation $classes): Builder|Relation
    {
        if ($this->houses !== null) {
            $classes->where(fn (Builder $q) => $q
                ->whereHas('students', fn (Builder $students) => $this->students($students))
                ->orWhere(fn (Builder $empty) => $empty->whereDoesntHave('students')->whereNotExists(fn (QueryBuilder $rule) => $this->foreignRule($rule)
                    ->whereColumn('secondary_house_rules.sending_school_id', 'transition_classes.sending_school_id')
                    ->whereColumn('secondary_house_rules.transition_round_id', 'transition_classes.transition_round_id'))));
        }

        return $classes;
    }

    /**
     * Zahlen mit `withCount`: Klassen und Kinder, die das Konto sieht.
     *
     * @return array{classes: Closure(Builder<TransitionClass>): void, students: Closure(Builder<TransitionStudent>): void}
     */
    public function counts(): array
    {
        return [
            'classes' => function (Builder $classes): void {
                /** @var Builder<TransitionClass> $classes */
                $this->classes($classes);
            },
            'students' => function (Builder $students): void {
                /** @var Builder<TransitionStudent> $students */
                $this->students($students);
            },
        ];
    }

    public function includes(TransitionStudent $student): bool
    {
        return $this->includesId($student->id);
    }

    public function includesId(string $id): bool
    {
        if ($this->houses === null) {
            return true;
        }
        $sees = $this->known[$id] ?? $this->students(TransitionStudent::query()->whereKey($id))->exists();
        if ($this->remember) {
            $this->known[$id] = $sees;
        }

        return $sees;
    }

    /**
     * Sichtbare Kinder einer Liste mit einer Abfrage.
     *
     * @param  iterable<TransitionStudent>  $students
     * @return array<string, true> Kinder-ID → true
     */
    public function only(iterable $students): array
    {
        $ids = [];
        foreach ($students as $student) {
            $ids[] = $student->id;
        }
        if ($this->houses !== null && $ids !== []) {
            $ids = $this->students(TransitionStudent::query()->whereKey($ids))->pluck('id')->all();
        }

        return array_fill_keys($ids, true);
    }

    /** Eigenes Schulhaus oder keine Beschränkung */
    public function includesHouse(string $houseId): bool
    {
        return $this->houses === null || in_array($houseId, $this->houses, true);
    }

    public function includesClass(TransitionClass $class): bool
    {
        return $this->houses === null || $this->classes(TransitionClass::query()->whereKey($class->id))->exists();
    }

    /** @param Builder<TransitionStudent> $q */
    private function condition(Builder $q): void
    {
        // eingeteilt: nur das Schulhaus der Einteilung zählt
        $q->whereExists(fn (QueryBuilder $own) => $own->selectRaw('1')->from((new SecondaryClassAssignment)->getTable())
            ->whereColumn('secondary_class_assignments.transition_student_id', 'transition_students.id')
            ->whereIn('secondary_class_assignments.secondary_school_house_id', $this->houses ?? []))
            // sonst die Regel; ohne Regel hat das Kind kein Schulhaus und bleibt für alle sichtbar (H1)
            ->orWhere(fn (Builder $open) => $open
                ->whereNotExists(fn (QueryBuilder $any) => $any->selectRaw('1')->from((new SecondaryClassAssignment)->getTable())
                    ->whereColumn('secondary_class_assignments.transition_student_id', 'transition_students.id'))
                ->whereNotExists(fn (QueryBuilder $rule) => $this->foreignRule($rule)
                    ->join('transition_classes as house_scope_class', 'house_scope_class.sending_school_id', '=', 'secondary_house_rules.sending_school_id')
                    ->whereColumn('house_scope_class.id', 'transition_students.transition_class_id')
                    ->whereColumn('secondary_house_rules.transition_round_id', 'transition_students.transition_round_id')));
    }

    private function foreignRule(QueryBuilder $rule): QueryBuilder
    {
        return $rule->selectRaw('1')->from((new SecondaryHouseRule)->getTable())
            ->whereNotIn('secondary_house_rules.secondary_school_house_id', $this->houses ?? []);
    }
}
