<?php

namespace App\Access;

use App\Models\CareerClassAssignment;
use App\Models\Learner;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Welche Kinder und Personen der Schullaufbahn ein Konto mit einem bestimmten Recht sieht (#439 R1 bis R3, R6, R7): alle, oder nur jene
 * der eigenen Schulhäuser und solche ohne Schulhaus. Schulhaus ist der massgebende Zeitraum der Schullaufbahn, sonst die Einteilung,
 * sonst die Regel des Primarschulhauses; ein archiviertes zählt wie jedes andere (Auflage 1553). Abfrage und einzelnes Kind nutzen
 * dieselbe Bedingung.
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
     * Abfrage über Personen der Schullaufbahn einschränken (R2).
     *
     * @param  Builder<Learner>  $learners
     * @param  bool  $known  nur Personen mit bekanntem eigenem Schulhaus: für sonderpädagogische Massnahmen (H5)
     * @return Builder<Learner>
     */
    public function learners(Builder $learners, bool $known = false): Builder
    {
        if ($this->houses !== null) {
            $learners->where(fn (Builder $q) => $q
                ->where(fn (Builder $own) => $this->ownPeriod($own))
                ->orWhere(fn (Builder $open) => $open->whereNotExists(fn (QueryBuilder $any) => $this->periods($any, 'learners.id'))
                    // ohne Zeitraum gilt das verknüpfte Kind; bei mehreren muss das Konto jedes sehen
                    ->whereDoesntHave('students', fn (Builder $students) => $students->whereNot(fn (Builder $child) => $this->placed($child, $known)))
                    ->when($known, fn (Builder $linked) => $linked->whereHas('students'))));
        }

        return $learners;
    }

    /** Sieht das Konto diese Person der Schullaufbahn? */
    public function includesLearner(Learner $learner, bool $known = false): bool
    {
        return $this->houses === null || $this->learners(Learner::query()->whereKey($learner->id), $known)->exists();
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
        // In der Schullaufbahn zählt ihr Schulhaus: Nach einem Wechsel verliert das frühere auch die Daten des Übertritts (Auflage 1560)
        $q->where(fn (Builder $career) => $this->ownPeriod($career))
            ->orWhere(fn (Builder $transition) => $transition
                ->whereNotExists(fn (QueryBuilder $any) => $this->periods($any, 'transition_students.learner_id'))
                ->where(fn (Builder $child) => $this->placed($child)));
    }

    /**
     * Massgebender Zeitraum im eigenen Schulhaus: der laufende (bei mehreren der spätere Beginn), sonst der nächste künftige, sonst der
     * letzte. Ohne Schulhaus am Zeitraum sieht die Person nur die Verwaltung (Auflage 1553).
     *
     * @param  Builder<TransitionStudent>|Builder<Learner>  $q
     */
    private function ownPeriod(Builder $q): void
    {
        if ($this->houses === null || $this->houses === []) {
            $q->whereRaw('1 = 0');

            return;
        }
        $today = CarbonImmutable::now('Europe/Zurich');
        // SQLite speichert Daten mit Uhrzeit: «vor morgen» statt «bis heute»
        [$from, $tomorrow] = [$today->toDateString(), $today->addDay()->toDateString()];
        $current = $this->periods($q->getQuery()->newQuery(), $q->getModel() instanceof Learner ? 'learners.id' : 'transition_students.learner_id')
            ->select('house_scope_period.secondary_school_house_id')
            ->orderByRaw('case when house_scope_period.starts_on >= ? then 1 when house_scope_period.ends_on is null or house_scope_period.ends_on >= ? then 0 else 2 end', [$tomorrow, $from])
            ->orderByRaw('case when house_scope_period.starts_on >= ? then house_scope_period.starts_on end', [$tomorrow])
            ->orderByDesc('house_scope_period.starts_on')->limit(1);
        // Unterabfrage aus dem Query-Builder mit Bindungen, kein Benutzertext im SQL
        // @phpstan-ignore argument.type
        $q->whereRaw('('.$current->toSql().') in ('.implode(', ', array_fill(0, count($this->houses), '?')).')', [...$current->getBindings(), ...$this->houses]);
    }

    /** Zeiträume der Person aus der äusseren Abfrage; mit der Organisation, damit der Index greift */
    private function periods(QueryBuilder $periods, string $learnerColumn): QueryBuilder
    {
        return $periods->selectRaw('1')->from((new CareerClassAssignment)->getTable(), 'house_scope_period')
            ->whereColumn('house_scope_period.learner_id', $learnerColumn)
            ->whereColumn('house_scope_period.organization_id', explode('.', $learnerColumn)[0].'.organization_id');
    }

    /**
     * Schulhaus aus dem Übertritt (R1).
     *
     * @param  Builder<TransitionStudent>  $q
     * @param  bool  $known  ohne Kinder, die kein Schulhaus haben
     */
    private function placed(Builder $q, bool $known = false): void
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
                    ->whereColumn('secondary_house_rules.transition_round_id', 'transition_students.transition_round_id'))
                ->when($known, fn (Builder $ruled) => $ruled->whereExists(fn (QueryBuilder $rule) => $rule->selectRaw('1')->from((new SecondaryHouseRule)->getTable())
                    ->whereIn('secondary_house_rules.secondary_school_house_id', $this->houses ?? [])
                    ->join('transition_classes as house_scope_class', 'house_scope_class.sending_school_id', '=', 'secondary_house_rules.sending_school_id')
                    ->whereColumn('house_scope_class.id', 'transition_students.transition_class_id')
                    ->whereColumn('secondary_house_rules.transition_round_id', 'transition_students.transition_round_id'))));
    }

    private function foreignRule(QueryBuilder $rule): QueryBuilder
    {
        return $rule->selectRaw('1')->from((new SecondaryHouseRule)->getTable())
            ->whereNotIn('secondary_house_rules.secondary_school_house_id', $this->houses ?? []);
    }
}
