<?php

namespace App\Transition\ClassAssignment;

use App\Access\HouseSight;
use App\Models\ClassAssignmentVariant;
use App\Models\ClassAssignmentVariantPlace;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\RestrictionHold;
use App\Support\Organization;
use App\Transition\Process\EffectivePlacement;
use Closure;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Varianten der Klasseneinteilung (#757, U98, Auflagen 2054–2064): anlegen, bearbeiten, übernehmen, löschen.
 *
 * - Jede Änderung sperrt zuerst die Einschulung, dann Kinder, Schulhäuser und Klassen, zuletzt die Variante (gleiche Reihenfolge wie
 *   «nicht eintretend» und das Löschen einer Klasse). So kommt der Abschluss, der alle Varianten löscht, nie dazwischen.
 * - Der Stand (lock_version) steigt mit jeder Änderung eines Platzes, auch wenn eine Klasse oder ein Kind wegfällt. Eine Seite mit altem
 *   Stand kann darum nichts übernehmen.
 * - Übernehmen macht die gültige Einteilung gleich der Variante, auch «nicht eingeteilt». Kinder ohne massgebende Zuteilung bleiben unberührt.
 * - Eine Variante gilt für die ganze Schule oder für genau ein Schulhaus (#801, U161, Auflagen 2464–2469). Für ein Schulhaus gilt, wer
 *   auch immer sie bearbeitet: nur seine Kinder ({@see self::learners()}), nur seine Klassen als Ziel, und die Übernahme entfernt nie
 *   eine Einteilung. Wer das Schulhaus wechselt, fällt heraus ({@see self::releaseMoved()}).
 * - Sicherheitsprotokoll nur mit IDs und Anzahl.
 */
final class ClassAssignmentVariants
{
    public const STALE = 'Die Variante wurde inzwischen geändert. Bitte die Seite neu laden.';

    public const ELSEWHERE = 'In einer Variante eines Schulhauses sind nur dieses Schulhaus und seine Klassen möglich.';

    public function __construct(private readonly ClassAssignmentService $service) {}

    /** Kinder, die eine Variante umfasst; null = ganze Schule */
    public static function sight(?string $houseId, bool $remember = false): HouseSight
    {
        return $houseId === null ? HouseSight::everyone() : new HouseSight([$houseId], $remember);
    }

    /**
     * Kinder einer Variante: für ein Schulhaus ohne jene, die in ein anderes eingeteilt sind (möglich, wenn die Schullaufbahn schon
     * weiter ist als die Einteilung).
     *
     * @param  array<int|string, mixed>  $with
     * @return Collection<int, TransitionStudent>
     */
    public static function learners(TransitionRound $round, ?string $houseId, array $with = []): Collection
    {
        $students = ClassAssignmentOverview::students($round, self::sight($houseId), $with);

        return $houseId === null ? $students : $students->filter(fn (TransitionStudent $s): bool => self::belongs($s->classAssignment, $houseId))->values();
    }

    private static function belongs(?SecondaryClassAssignment $assignment, string $houseId): bool
    {
        return $assignment === null || $assignment->secondary_school_house_id === $houseId;
    }

    /** @throws ValidationException */
    public function create(TransitionRound $round, string $origin, User $user, ?string $houseId = null): ClassAssignmentVariant
    {
        return DB::transaction(function () use ($round, $origin, $user, $houseId): ClassAssignmentVariant {
            $fresh = $this->lockRound($round);
            $used = ClassAssignmentVariant::query()->where('transition_round_id', $round->id)->where('secondary_school_house_id', $houseId)->pluck('label')->all();
            $label = array_values(array_diff(ClassAssignmentVariant::LABELS, $used))[0] ?? null;
            if ($label === null) {
                throw ValidationException::withMessages(['variant' => 'Es gibt schon fünf Varianten. Bitte zuerst eine löschen.']);
            }
            $variant = new ClassAssignmentVariant;
            $variant->forceFill(['transition_round_id' => $round->id, 'label' => $label, 'origin' => $origin, 'created_by_id' => $user->id, 'secondary_school_house_id' => $houseId])->save();
            // kein Platz für ein Kind, das gleichzeitig als «nicht eintretend» vermerkt wird (Auflage 2054)
            self::lockStudents($round);
            self::lockTargets($round);
            $details = [];
            if ($origin === ClassAssignmentVariant::FROM_SUGGESTION) {
                $suggestion = AssignmentSuggestion::for($fresh, $houseId);
                $places = $suggestion['places'];
                $details = ['suggested' => $suggestion['suggested'], 'gender_used' => $suggestion['gender_used']];
            } else {
                $places = $origin === ClassAssignmentVariant::FROM_CURRENT ? $this->currentPlaces($round, $houseId) : [];
            }
            $this->insert($variant, $places);
            SecurityLog::record('class_assignment.variant_created', Organization::id(), [
                'round_id' => $round->id, 'variant_id' => $variant->id, 'house_id' => $houseId, 'origin' => $origin, 'count' => count($places),
            ] + $details);

            return $variant;
        }, 3);
    }

    /**
     * @param  array<string, array{house_id: string|null, class_id: string|null}>  $targets  Kind-ID → Ziel, house_id null = nicht eingeteilt
     *
     * @throws ValidationException
     */
    public function move(ClassAssignmentVariant $variant, int $lockVersion, array $targets, User $user): int
    {
        $move = fn (): int => $this->guarded(function () use ($variant, $lockVersion, $targets): int {
            $round = $this->lockRound($variant->round);
            $placing = array_filter($targets, fn (array $t): bool => $t['house_id'] !== null);
            $students = $this->service->lockStudents($round, array_keys($targets), array_keys($placing), self::sight($variant->secondary_school_house_id));
            $this->assertInHouse($variant, $students, $placing);
            foreach (array_unique($placing, SORT_REGULAR) as $target) {
                $this->service->target($round, (string) $target['house_id'], $target['class_id']);
            }
            $fresh = $this->lock($variant, $lockVersion);
            ClassAssignmentVariantPlace::query()->where('class_assignment_variant_id', $fresh->id)
                ->whereIn('transition_student_id', array_keys($targets))->delete();
            $this->insert($fresh, $placing);
            // gespeichert ist der Hinweis auf Wechsel gesehen; was noch dasteht, geht mit
            self::prune($fresh);
            $fresh->newQuery()->whereKey($fresh->id)->update(['left_count' => 0]);
            self::touch($fresh);
            SecurityLog::record('class_assignment.variant_changed', Organization::id(), [
                'round_id' => $round->id, 'variant_id' => $fresh->id, 'house_id' => $fresh->secondary_school_house_id, 'count' => count($targets),
            ]);

            return count($targets);
        });
        try {
            return $move();
        } catch (ValidationException $e) {
            // erst nach dem Zurückrollen, wie bei der gültigen Einteilung (#439 R8)
            ClassAssignmentService::logForeign($variant->round, array_keys($targets), ClassAssignmentService::sight($user));
            throw $e;
        }
    }

    /**
     * Variante verbindlich übernehmen.
     *
     * @param  array<string, int|null>  $versions  gelesener Stand der gültigen Einteilungen
     * @param  list<string>  $eligible  Kinder, die die Vorschau als einteilbar gezeigt hat
     * @return array{assigned: int, changed: int, removed: int, division_mismatch: int}
     *
     * @throws ValidationException
     */
    public function adopt(ClassAssignmentVariant $variant, int $lockVersion, array $versions, array $eligible, User $user): array
    {
        return $this->guarded(function () use ($variant, $lockVersion, $versions, $eligible, $user): array {
            $round = $this->lockRound($variant->round);
            self::lockStudents($round);
            self::lockTargets($round);
            $fresh = $this->lock($variant, $lockVersion);
            $places = self::places($fresh);
            $targets = [];
            $house = $fresh->secondary_school_house_id;
            $students = self::learners($round, $house)->filter(fn (TransitionStudent $s): bool => EffectivePlacement::of($s) !== null);
            // Seit der Vorschau ist eine Zuteilung massgebend geworden oder weggefallen: Bestätigt ist nur, was die Seite gezeigt hat
            $now = $students->modelKeys();
            if (array_diff($now, $eligible) !== [] || array_diff($eligible, $now) !== []) {
                throw ValidationException::withMessages(['versions' => ClassAssignmentService::STALE]);
            }
            foreach ($students as $student) {
                $current = $student->classAssignment;
                $target = $places[$student->id] ?? self::withoutPlace($current, $house);
                if ($current?->secondary_school_house_id !== $target['house_id'] || $current?->secondary_class_id !== $target['class_id']) {
                    $targets[$student->id] = $target;
                }
            }
            $result = ['assigned' => 0, 'changed' => 0, 'removed' => 0, 'division_mismatch' => 0];
            if ($targets !== []) {
                $result = $this->service->apply($round, $targets, $versions, $user);
            }
            SecurityLog::record('class_assignment.variant_adopted', Organization::id(), [
                'round_id' => $round->id, 'variant_id' => $fresh->id, 'house_id' => $house, 'count' => $result['changed'], 'removed' => $result['removed'],
            ]);

            return $result;
        });
    }

    public function delete(ClassAssignmentVariant $variant): void
    {
        $variant->delete();
        SecurityLog::record('class_assignment.variant_deleted', Organization::id(), ['round_id' => $variant->transition_round_id, 'variant_id' => $variant->id, 'house_id' => $variant->secondary_school_house_id]);
    }

    /**
     * Varianten der Einschulung löschen: Abschluss, Löschfrist, «Übertrittsdaten löschen». Plätze gehaltener Kinder (#506) bleiben mit ihrer
     * Variante, alle anderen Plätze gehen.
     *
     * @param  array<string, true>  $held  Kind-ID → gehalten ({@see RestrictionHold::held()})
     */
    public static function clear(TransitionRound $round, array $held = []): int
    {
        $keep = self::withPlacesOf($round, $held);
        if ($keep !== []) {
            ClassAssignmentVariantPlace::query()->whereIn('class_assignment_variant_id', $keep)->whereNotIn('transition_student_id', array_keys($held))->delete();
        }

        return (int) ClassAssignmentVariant::query()->where('transition_round_id', $round->id)->whereNotIn('id', $keep)->delete();
    }

    /**
     * @param  array<string, true>  $held
     * @return list<string> Varianten mit Plätzen dieser Kinder
     */
    public static function withPlacesOf(TransitionRound $round, array $held): array
    {
        return $held === [] ? [] : array_values(ClassAssignmentVariantPlace::query()->where('transition_round_id', $round->id)
            ->whereIn('transition_student_id', array_keys($held))->distinct()->pluck('class_assignment_variant_id')->all());
    }

    /** Kind aus allen Varianten nehmen («nicht eintretend», Eintritt an eine andere Schule). */
    public static function forget(TransitionStudent $student): int
    {
        return self::removePlaces('transition_student_id', $student->id);
    }

    /**
     * Plätze löschen und den Stand der betroffenen Varianten erhöhen. Vor dem Löschen einer Klasse oder eines Schulhauses aufrufen: Die
     * Kaskade allein liesse eine offene Seite mit altem Stand gelten.
     *
     * @param  'transition_student_id'|'secondary_class_id'|'secondary_school_house_id'  $column
     */
    public static function removePlaces(string $column, string $id): int
    {
        $places = ClassAssignmentVariantPlace::query()->where($column, $id);
        $variants = ClassAssignmentVariant::query()->whereIn('id', (clone $places)->select('class_assignment_variant_id'))->orderBy('id')->lockForUpdate()->get();
        $removed = (int) $places->delete();
        $variants->each(fn (ClassAssignmentVariant $v) => self::touch($v));

        return $removed;
    }

    /**
     * Ohne Platz in der Variante: nicht eingeteilt. In der Variante eines Schulhauses bleibt, wer dort eingeteilt ist, im Schulhaus und
     * verliert nur die Klasse (Auflage 2466).
     *
     * @return array{house_id: string|null, class_id: null}
     */
    public static function withoutPlace(?SecondaryClassAssignment $assignment, ?string $houseId): array
    {
        return ['house_id' => $houseId !== null && $assignment?->secondary_school_house_id === $houseId ? $houseId : null, 'class_id' => null];
    }

    /**
     * Kinder aus den Varianten der Schulhäuser nehmen, zu denen sie nicht mehr gehören: in der Transaktion, die Einteilung oder Regel
     * ändert (Auflage 2469). Die Variante merkt sich nur die Anzahl.
     */
    public static function releaseMoved(TransitionRound $round): void
    {
        $variants = ClassAssignmentVariant::query()->where('transition_round_id', $round->id)->whereNotNull('secondary_school_house_id')->orderBy('id')->lockForUpdate()->get();
        foreach ($variants as $variant) {
            $left = self::prune($variant);
            if ($left > 0) {
                ClassAssignmentVariant::query()->whereKey($variant->id)->increment('left_count', $left);
                self::touch($variant);
            }
        }
    }

    /** Wechsel, die noch nicht aus der Variante genommen sind (z. B. über die Schullaufbahn), und jene seit dem letzten Speichern */
    public static function left(ClassAssignmentVariant $variant): int
    {
        return $variant->left_count + (self::outside($variant)?->count() ?? 0);
    }

    private static function prune(ClassAssignmentVariant $variant): int
    {
        return (int) self::outside($variant)?->delete();
    }

    /** @return Builder<ClassAssignmentVariantPlace>|null Plätze von Kindern, die nicht mehr zum Schulhaus der Variante gehören */
    private static function outside(ClassAssignmentVariant $variant): ?Builder
    {
        $house = $variant->secondary_school_house_id;

        return $house === null ? null : ClassAssignmentVariantPlace::query()->where('class_assignment_variant_id', $variant->id)
            ->where(fn (Builder $q) => $q->whereNotIn('transition_student_id', self::sight($house)->idsIn($variant->transition_round_id))
                ->orWhereIn('transition_student_id', SecondaryClassAssignment::query()->where('transition_round_id', $variant->transition_round_id)
                    ->where('secondary_school_house_id', '<>', $house)->select('transition_student_id')));
    }

    /**
     * @param  Collection<int, TransitionStudent>  $students
     * @param  array<string, array{house_id: string|null, class_id: string|null}>  $placing
     *
     * @throws ValidationException
     */
    private function assertInHouse(ClassAssignmentVariant $variant, Collection $students, array $placing): void
    {
        $house = $variant->secondary_school_house_id;
        if ($house === null) {
            return;
        }
        foreach ($students as $student) {
            if (! self::belongs($student->classAssignment, $house)) {
                throw ValidationException::withMessages(['student_ids' => 'Eine gewählte Person gehört nicht mehr zu diesem Schulhaus. Bitte die Seite neu laden.']);
            }
        }
        if (array_any($placing, fn (array $target): bool => $target['house_id'] !== $house)) {
            throw ValidationException::withMessages(['house_id' => self::ELSEWHERE]);
        }
    }

    /** @return array<string, array{house_id: string, class_id: string|null}> Kind-ID → Platz */
    public static function places(ClassAssignmentVariant $variant): array
    {
        $places = [];
        foreach (ClassAssignmentVariantPlace::query()->where('class_assignment_variant_id', $variant->id)->with('secondaryClass')->get() as $place) {
            $house = (string) ($place->secondaryClass->secondary_school_house_id ?? $place->secondary_school_house_id);
            if ($variant->secondary_school_house_id === null || $variant->secondary_school_house_id === $house) {
                $places[$place->transition_student_id] = ['house_id' => $house, 'class_id' => $place->secondary_class_id];
            }
        }

        return $places;
    }

    /** @return array<string, array{house_id: string, class_id: string|null}> */
    private function currentPlaces(TransitionRound $round, ?string $houseId): array
    {
        $places = [];
        $assignments = SecondaryClassAssignment::query()->where('transition_round_id', $round->id)->whereHas('student', fn ($q) => $q->placeable())
            ->when($houseId !== null, fn ($q) => $q->where('secondary_school_house_id', $houseId)->whereIn('transition_student_id', self::sight($houseId)->idsIn($round->id)))->get();
        foreach ($assignments as $assignment) {
            $places[$assignment->transition_student_id] = ['house_id' => $assignment->secondary_school_house_id, 'class_id' => $assignment->secondary_class_id];
        }

        return $places;
    }

    /** @param  array<string, array{house_id: string|null, class_id: string|null}>  $places */
    private function insert(ClassAssignmentVariant $variant, array $places): void
    {
        $now = now();
        foreach (array_chunk($places, 200, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $student => $place) {
                $rows[] = [
                    'id' => (string) Str::uuid7(),
                    'organization_id' => $variant->organization_id,
                    'transition_round_id' => $variant->transition_round_id,
                    'class_assignment_variant_id' => $variant->id,
                    'transition_student_id' => $student,
                    'secondary_school_house_id' => $place['class_id'] === null ? $place['house_id'] : null,
                    'secondary_class_id' => $place['class_id'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            ClassAssignmentVariantPlace::query()->insert($rows);
        }
    }

    private static function lockStudents(TransitionRound $round): void
    {
        TransitionStudent::query()->where('transition_round_id', $round->id)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /** Schulhäuser und Klassen gegen gleichzeitiges Löschen sperren, in derselben Reihenfolge wie ClassAssignmentService::target() */
    private static function lockTargets(TransitionRound $round): void
    {
        SecondarySchoolHouse::query()->orderBy('id')->sharedLock()->pluck('id');
        SecondaryClass::query()->where('transition_round_id', $round->id)->orderBy('id')->sharedLock()->pluck('id');
    }

    private static function touch(ClassAssignmentVariant $variant): void
    {
        ClassAssignmentVariant::query()->whereKey($variant->id)->increment('lock_version');
    }

    private function lock(ClassAssignmentVariant $variant, int $lockVersion): ClassAssignmentVariant
    {
        /** @var ClassAssignmentVariant|null $fresh */
        $fresh = ClassAssignmentVariant::query()->whereKey($variant->id)->lockForUpdate()->first();
        if ($fresh === null) {
            throw new StaleModel($variant);
        }
        $fresh->assertLockVersion($lockVersion);

        return $fresh;
    }

    /** @throws ValidationException Einteilung schon abgeschlossen */
    private function lockRound(TransitionRound $round): TransitionRound
    {
        /** @var TransitionRound $fresh */
        $fresh = TransitionRound::query()->whereKey($round->id)->lockForUpdate()->firstOrFail();
        if ($fresh->placement_completed_at !== null) {
            throw ValidationException::withMessages(['variant' => 'Die Einteilung ist abgeschlossen. Varianten sind nicht mehr möglich.']);
        }

        return $fresh;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function guarded(Closure $work): mixed
    {
        try {
            return DB::transaction($work, 3);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['variant' => self::STALE]);
        }
    }
}
