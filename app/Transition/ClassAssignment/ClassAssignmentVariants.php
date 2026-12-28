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
 * - Sicherheitsprotokoll nur mit IDs und Anzahl.
 */
final class ClassAssignmentVariants
{
    public const STALE = 'Die Variante wurde inzwischen geändert. Bitte die Seite neu laden.';

    public function __construct(private readonly ClassAssignmentService $service) {}

    /** @throws ValidationException */
    public function create(TransitionRound $round, string $origin, User $user): ClassAssignmentVariant
    {
        return DB::transaction(function () use ($round, $origin, $user): ClassAssignmentVariant {
            $fresh = $this->lockRound($round);
            $used = ClassAssignmentVariant::query()->where('transition_round_id', $round->id)->pluck('label')->all();
            $label = array_values(array_diff(ClassAssignmentVariant::LABELS, $used))[0] ?? null;
            if ($label === null) {
                throw ValidationException::withMessages(['variant' => 'Es gibt schon fünf Varianten. Bitte zuerst eine löschen.']);
            }
            $variant = new ClassAssignmentVariant;
            $variant->forceFill(['transition_round_id' => $round->id, 'label' => $label, 'origin' => $origin, 'created_by_id' => $user->id])->save();
            // kein Platz für ein Kind, das gleichzeitig als «nicht eintretend» vermerkt wird (Auflage 2054)
            self::lockStudents($round);
            self::lockTargets($round);
            $details = [];
            if ($origin === ClassAssignmentVariant::FROM_SUGGESTION) {
                $suggestion = AssignmentSuggestion::for($fresh);
                $places = $suggestion['places'];
                $details = ['suggested' => $suggestion['suggested'], 'gender_used' => $suggestion['gender_used']];
            } else {
                $places = $origin === ClassAssignmentVariant::FROM_CURRENT ? $this->currentPlaces($round) : [];
            }
            $this->insert($variant, $places);
            SecurityLog::record('class_assignment.variant_created', Organization::id(), [
                'round_id' => $round->id, 'variant_id' => $variant->id, 'origin' => $origin, 'count' => count($places),
            ] + $details);

            return $variant;
        }, 3);
    }

    /**
     * @param  array<string, array{house_id: string|null, class_id: string|null}>  $targets  Kind-ID → Ziel, house_id null = nicht eingeteilt
     *
     * @throws ValidationException
     */
    public function move(ClassAssignmentVariant $variant, int $lockVersion, array $targets): int
    {
        return $this->guarded(function () use ($variant, $lockVersion, $targets): int {
            $round = $this->lockRound($variant->round);
            $placing = array_filter($targets, fn (array $t): bool => $t['house_id'] !== null);
            $this->service->lockStudents($round, array_keys($targets), array_keys($placing), HouseSight::everyone());
            foreach (array_unique($placing, SORT_REGULAR) as $target) {
                $this->service->target($round, (string) $target['house_id'], $target['class_id']);
            }
            $fresh = $this->lock($variant, $lockVersion);
            ClassAssignmentVariantPlace::query()->where('class_assignment_variant_id', $fresh->id)
                ->whereIn('transition_student_id', array_keys($targets))->delete();
            $this->insert($fresh, $placing);
            self::touch($fresh);
            SecurityLog::record('class_assignment.variant_changed', Organization::id(), [
                'round_id' => $round->id, 'variant_id' => $fresh->id, 'count' => count($targets),
            ]);

            return count($targets);
        });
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
            $students = ClassAssignmentOverview::students($round, HouseSight::everyone())->filter(fn (TransitionStudent $s): bool => EffectivePlacement::of($s) !== null);
            // Seit der Vorschau ist eine Zuteilung massgebend geworden oder weggefallen: Bestätigt ist nur, was die Seite gezeigt hat
            $now = $students->modelKeys();
            if (array_diff($now, $eligible) !== [] || array_diff($eligible, $now) !== []) {
                throw ValidationException::withMessages(['versions' => ClassAssignmentService::STALE]);
            }
            foreach ($students as $student) {
                $current = $student->classAssignment;
                $target = $places[$student->id] ?? ['house_id' => null, 'class_id' => null];
                if ($current?->secondary_school_house_id !== $target['house_id'] || $current?->secondary_class_id !== $target['class_id']) {
                    $targets[$student->id] = $target;
                }
            }
            $result = ['assigned' => 0, 'changed' => 0, 'removed' => 0, 'division_mismatch' => 0];
            if ($targets !== []) {
                $result = $this->service->apply($round, $targets, $versions, $user);
            }
            SecurityLog::record('class_assignment.variant_adopted', Organization::id(), [
                'round_id' => $round->id, 'variant_id' => $fresh->id, 'count' => $result['changed'], 'removed' => $result['removed'],
            ]);

            return $result;
        });
    }

    public function delete(ClassAssignmentVariant $variant): void
    {
        $variant->delete();
        SecurityLog::record('class_assignment.variant_deleted', Organization::id(), ['round_id' => $variant->transition_round_id, 'variant_id' => $variant->id]);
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

    /** @return array<string, array{house_id: string, class_id: string|null}> Kind-ID → Platz */
    public static function places(ClassAssignmentVariant $variant): array
    {
        $places = [];
        foreach (ClassAssignmentVariantPlace::query()->where('class_assignment_variant_id', $variant->id)->with('secondaryClass')->get() as $place) {
            $places[$place->transition_student_id] = [
                'house_id' => (string) ($place->secondaryClass->secondary_school_house_id ?? $place->secondary_school_house_id),
                'class_id' => $place->secondary_class_id,
            ];
        }

        return $places;
    }

    /** @return array<string, array{house_id: string, class_id: string|null}> */
    private function currentPlaces(TransitionRound $round): array
    {
        $places = [];
        $assignments = SecondaryClassAssignment::query()->where('transition_round_id', $round->id)->whereHas('student', fn ($q) => $q->placeable())->get();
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
