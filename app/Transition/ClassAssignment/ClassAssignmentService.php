<?php

namespace App\Transition\ClassAssignment;

use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Career\TransitionTakeover;
use App\Http\Middleware\OwnSchoolHouse;
use App\Models\CareerClassAssignment;
use App\Models\ClassAssignmentVariant;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Process\EffectivePlacement;
use Carbon\CarbonImmutable;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lernende einteilen, Einteilung entfernen und abschliessen (#31, K2, K7, Entscheide F4–F6, F8).
 *
 * - Jeder Auftrag (einzeln oder Sammelauftrag) läuft in einer Transaktion mit gesperrten Kindern und Einteilungen. Der
 *   Stand je Kind (lock_version der Einteilung, null = noch nicht eingeteilt) muss zum gelesenen Stand passen; sonst wird
 *   der ganze Auftrag abgelehnt (kein teilweises Speichern, kein stilles Überschreiben).
 * - Einteilbar sind nur eintretende Kinder der Einschulung mit massgebender Zuteilung (EffectivePlacement, F4).
 * - Eine Schulleitung teilt nur Kinder ein, die sie sieht (#439, Auflage 1559): Geprüft wird jede ID nach dem Sperren. Wechseln darf ein
 *   Kind auch in ein anderes Schulhaus, dort ohne Klasse; entfernen kann die Einteilung nur die Verwaltung.
 * - Klasse optional (F5); sie muss zur Einschulung und zum Schulhaus passen (zusätzlich Fremdschlüssel). Archivierte
 *   Schulhäuser nehmen keine neuen Kinder auf.
 * - Passt die Abteilung des Kindes nicht zur Abteilung der Klasse, wird gespeichert und gewarnt (F6).
 * - Nach dem Abschlussvermerk bleiben Umteilungen erlaubt und werden markiert (F8).
 * - Ist ein Kind schon in die Schullaufbahn übernommen, wird die Klassenzuteilung dort nachgetragen (K8, F3).
 * - Sicherheitsprotokoll class_assignment.* nur mit IDs und Anzahl (Auflage 532); die Historie (data_changes) hält
 *   Schulhaus und Klasse je Kind als «changed» (Datenklasse P).
 */
final class ClassAssignmentService
{
    public const STALE = 'Die Einteilung wurde inzwischen geändert. Bitte die Seite neu laden und erneut zuteilen.';

    public const REMOVE = 'Die Einteilung entfernen kann nur die Administration. Möglich ist der Wechsel in ein anderes Schulhaus.';

    /** Kinder, die das Konto einteilen darf */
    public static function sight(User $user): HouseSight
    {
        return HouseScope::sight($user, 'class_assignments.write', 'placement_decisions.read_sensitive');
    }

    /** Erreicht das Konto diese Variante? Eine Schulleitung nur jene ihrer Schulhäuser, nie die der ganzen Schule (Auflage 2464). */
    public static function reaches(User $user, ClassAssignmentVariant $variant): bool
    {
        $sight = self::sight($user);

        return ! $sight->limited() || ($variant->secondary_school_house_id !== null && $sight->includesHouse($variant->secondary_school_house_id));
    }

    /**
     * Kinder einem Schulhaus und optional einer Klasse zuteilen.
     *
     * @param  array<string, int|null>  $versions  Kind-ID → gelesener Stand der Einteilung (null = nicht eingeteilt)
     * @return array{assigned: int, changed: int, removed: int, division_mismatch: int}
     *
     * @throws ValidationException
     */
    public function assign(TransitionRound $round, array $versions, string $houseId, ?string $classId, User $user): array
    {
        $result = $this->apply($round, array_map(fn (): array => ['house_id' => $houseId, 'class_id' => $classId], $versions), $versions, $user);
        if ($result['changed'] > 0) {
            SecurityLog::record('class_assignment.assigned', Organization::id(), [
                'round_id' => $round->id,
                'house_id' => $houseId,
                'class_id' => $classId,
                'count' => $result['changed'],
            ]);
        }

        return $result;
    }

    /**
     * Kinder in einem Auftrag je an ein eigenes Ziel verschieben (visuelle Einteilung, #756).
     *
     * @param  array<string, array{house_id: string|null, class_id: string|null}>  $targets  Kind-ID → Ziel, house_id null = nicht eingeteilt
     * @param  array<string, int|null>  $versions
     * @return array{assigned: int, changed: int, removed: int, division_mismatch: int}
     *
     * @throws ValidationException
     */
    public function move(TransitionRound $round, array $targets, array $versions, User $user): array
    {
        $result = $this->apply($round, $targets, $versions, $user);
        SecurityLog::record('class_assignment.moved', Organization::id(), [
            'round_id' => $round->id, 'count' => $result['changed'], 'removed' => $result['removed'],
        ]);

        return $result;
    }

    /**
     * Ziele je Kind in einer Transaktion schreiben: alles oder nichts. Ins Sicherheitsprotokoll schreibt der Aufrufer den
     * Vorgang, diese Methode nur die Wechsel des Schulhauses je Kind (#439, Auflage 1556).
     *
     * @param  array<string, array{house_id: string|null, class_id: string|null}>  $targets
     * @param  array<string, int|null>  $versions
     * @return array{assigned: int, changed: int, removed: int, division_mismatch: int}
     *
     * @throws ValidationException
     */
    public function apply(TransitionRound $round, array $targets, array $versions, User $user): array
    {
        $result = ['assigned' => 0, 'changed' => 0, 'removed' => 0, 'division_mismatch' => 0];
        try {
            DB::transaction(function () use ($round, $targets, $versions, $user, &$result): void {
                $sight = self::sight($user);
                $students = $this->lockStudents($round, array_keys($targets), array_keys(array_filter($targets, fn (array $t): bool => $t['house_id'] !== null)), $sight);
                // Schulhaus und Klasse gegen gleichzeitiges Löschen bzw. Archivieren sperren, je Ziel einmal
                $resolved = [];
                foreach ($targets as $target) {
                    if ($target['house_id'] !== null) {
                        if ($target['class_id'] !== null && ! $sight->includesHouse($target['house_id'])) {
                            throw ValidationException::withMessages(['class_id' => 'Die Klasse in einem anderen Schulhaus wählt dessen Schulleitung. Bitte nur das Schulhaus wählen.']);
                        }
                        $resolved[$target['house_id'].'|'.$target['class_id']] ??= $this->target($round, $target['house_id'], $target['class_id']);
                    }
                }
                $completed = TransitionRound::query()->whereKey($round->id)->value('placement_completed_at') !== null;
                $begin = TransitionTakeover::schoolYearBegin($round)->toDateString();
                $moves = [];
                foreach ($students as $student) {
                    $assignment = $student->classAssignment;
                    $from = $assignment?->secondary_school_house_id;
                    $this->assertVersion($assignment, $versions[$student->id] ?? null);
                    $target = $targets[$student->id];
                    if ($target['house_id'] === null) {
                        if ($assignment !== null) {
                            if ($sight->limited()) {
                                throw ValidationException::withMessages(['versions' => self::REMOVE]);
                            }
                            $assignment->delete();
                            $moves[$from.'|'][] = $student->id;
                            $result['removed']++;
                            $this->syncCareer($student, null, null, $begin, $user);
                        }

                        continue;
                    }
                    [$house, $class] = $resolved[$target['house_id'].'|'.$target['class_id']];
                    $result['assigned']++;
                    $placement = $this->placement($student);
                    if ($class?->division !== null && $class->division !== $placement->division->value) {
                        $result['division_mismatch']++;
                    }

                    if ($assignment === null) {
                        // Zufälliger Anfangsstand: Nach Entfernen und neuem Einteilen darf eine Seite mit altem Stand nicht wieder gelten (#756)
                        $assignment = (new SecondaryClassAssignment)->forceFill(['lock_version' => random_int(0, 1_000_000_000)]);
                    }
                    $changed = ! $assignment->exists
                        || $assignment->secondary_school_house_id !== $house->id
                        || $assignment->secondary_class_id !== $class?->id;
                    // gleiches Ziel und gleiche Abteilung: nichts schreiben (kein neuer Stand, keine Historie). Gleiches Ziel
                    // bei geänderter Abteilung bestätigt die Einteilung und löscht den Hinweis «Abteilung geändert».
                    if (! $changed && $assignment->division_at_assignment === $placement->division->value) {
                        continue;
                    }
                    $assignment->forceFill([
                        'transition_round_id' => $round->id,
                        'transition_student_id' => $student->id,
                        'secondary_school_house_id' => $house->id,
                        'secondary_class_id' => $class?->id,
                        'division_at_assignment' => $placement->division->value,
                        'assigned_at' => now(),
                        'assigned_by_id' => $user->id,
                    ]);
                    if ($completed && $changed) {
                        $assignment->changed_after_completion_at = now();
                    }
                    $assignment->save();
                    $result['changed']++;
                    if ($from !== $house->id) {
                        $moves[$from.'|'.$house->id][] = $student->id;
                    }
                    if ($changed) {
                        $this->syncCareer($student, $house, $class, $begin, $user);
                    }
                }
                foreach ($moves as $way => $ids) {
                    [$from, $to] = explode('|', $way);
                    SecurityLog::record('class_assignment.house_changed', Organization::id(), [
                        'round_id' => $round->id, 'from' => $from === '' ? null : $from, 'to' => $to === '' ? null : $to, 'student_ids' => $ids,
                    ]);
                }
                if ($moves !== []) {
                    ClassAssignmentVariants::releaseMoved($round);
                }
            });
        } catch (StaleModel|UniqueConstraintViolationException) {
            // gleichzeitig eingeteilt: die zweite Zeile je Kind scheitert am UNIQUE
            throw ValidationException::withMessages(['versions' => self::STALE]);
        } catch (ValidationException $e) {
            // erst nach dem Zurückrollen, sonst ginge der Eintrag verloren
            self::logForeign($round, array_keys($targets), self::sight($user));
            throw $e;
        }

        return $result;
    }

    /**
     * Versuch mit Kindern eines anderen Schulhauses, wie bei {@see OwnSchoolHouse} nur mit IDs (#439 R8).
     *
     * @param  list<string>  $ids
     */
    public static function logForeign(TransitionRound $round, array $ids, HouseSight $sight): void
    {
        if (! $sight->limited()) {
            return;
        }
        $students = TransitionStudent::query()->whereKey($ids)->get();
        $foreign = array_values(array_diff($students->modelKeys(), array_keys($sight->only($students))));
        if ($foreign !== []) {
            SecurityLog::record('access.foreign_house', Organization::id(), ['round_id' => $round->id, 'student_ids' => $foreign]);
        }
    }

    /**
     * Ziel der Einteilung: aktives Schulhaus der Organisation, Klasse derselben Einschulung und desselben Schulhauses.
     * In der Transaktion gesperrt (FOR SHARE), damit Löschen oder Archivieren nicht dazwischenkommt.
     *
     * @return array{0: SecondarySchoolHouse, 1: SecondaryClass|null}
     *
     * @throws ValidationException
     */
    public function target(TransitionRound $round, string $houseId, ?string $classId): array
    {
        $house = SecondarySchoolHouse::query()->whereKey($houseId)->sharedLock()->first();
        if (! $house instanceof SecondarySchoolHouse) {
            throw ValidationException::withMessages(['house_id' => 'Bitte ein Schulhaus wählen.']);
        }
        if ($house->archived_at !== null) {
            throw ValidationException::withMessages(['house_id' => 'Das Schulhaus «'.$house->name.'» ist archiviert und nimmt niemanden mehr auf. Bitte ein anderes Schulhaus wählen.']);
        }
        $class = null;
        if ($classId !== null) {
            $class = SecondaryClass::query()->where('transition_round_id', $round->id)->whereKey($classId)->sharedLock()->first();
            if (! $class instanceof SecondaryClass || $class->secondary_school_house_id !== $house->id) {
                throw ValidationException::withMessages(['class_id' => 'Die Klasse gehört nicht zu diesem Schulhaus bzw. zu dieser Einschulung. Bitte die Seite neu laden.']);
            }
        }

        return [$house, $class];
    }

    /**
     * Einteilung entfernen («nicht eingeteilt»), einzeln oder mehrfach.
     *
     * @param  array<string, int|null>  $versions  Kind-ID → gelesener Stand der Einteilung
     *
     * @throws ValidationException
     */
    public function remove(TransitionRound $round, array $versions, User $user): int
    {
        $removed = $this->apply($round, array_map(fn (): array => ['house_id' => null, 'class_id' => null], $versions), $versions, $user)['removed'];
        SecurityLog::record('class_assignment.removed', Organization::id(), ['round_id' => $round->id, 'count' => $removed]);

        return $removed;
    }

    /**
     * Abschlussvermerk «abgeschlossen am … durch …» (F8): nur, wenn alle einteilbaren Kinder eine Klasse haben.
     *
     * @throws ValidationException
     */
    public function complete(TransitionRound $round, int $lockVersion, User $user): void
    {
        try {
            DB::transaction(function () use ($round, $lockVersion, $user): void {
                /** @var TransitionRound $fresh */
                $fresh = TransitionRound::query()->whereKey($round->id)->lockForUpdate()->firstOrFail();
                $fresh->assertLockVersion($lockVersion);
                if ($fresh->placement_completed_at !== null) {
                    throw ValidationException::withMessages(['complete' => 'Die Einteilung ist bereits abgeschlossen.']);
                }
                $counts = ClassAssignmentOverview::counts(ClassAssignmentOverview::students($fresh, HouseSight::everyone()));
                $missing = $counts['eligible'] - $counts['with_class'];
                if ($missing > 0) {
                    throw ValidationException::withMessages(['complete' => $missing === 1
                        ? '1 Lernende:r hat noch keine Klasse. Bitte zuerst alle Lernenden in eine Klasse einteilen.'
                        : $missing.' Lernende haben noch keine Klasse. Bitte zuerst alle Lernenden in eine Klasse einteilen.']);
                }
                if ($counts['eligible'] === 0) {
                    throw ValidationException::withMessages(['complete' => 'Es sind noch keine Lernenden eingeteilt.']);
                }
                $fresh->forceFill(['placement_completed_at' => now(), 'placement_completed_by_id' => $user->id])->save();
                $round->setRawAttributes($fresh->getAttributes(), true);
                // Entwürfe haben mit dem Abschluss ihren Zweck erfüllt (#757, Auflage 2057)
                $variants = ClassAssignmentVariants::clear($round);
                SecurityLog::record('class_assignment.completed', Organization::id(), ['round_id' => $round->id, 'count' => $counts['with_class'], 'variants_deleted' => $variants]);
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['complete' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
    }

    /**
     * Kinder der Einschulung sperren und mit Einteilung und Zuteilung laden. Der ganze Auftrag wird abgelehnt, wenn
     * ein Kind fehlt oder das Konto es nicht sieht (dieselbe Meldung), es nicht eintritt oder beim Zuteilen keine massgebende Zuteilung hat.
     *
     * @param  list<string>  $ids
     * @param  list<string>  $placing  Kinder, die eine massgebende Zuteilung brauchen
     * @return Collection<int, TransitionStudent>
     */
    public function lockStudents(TransitionRound $round, array $ids, array $placing, HouseSight $sight): Collection
    {
        if ($ids === []) {
            throw ValidationException::withMessages(['student_ids' => 'Bitte mindestens eine Person wählen.']);
        }
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->whereIn('id', $ids)
            ->orderBy('id')->lockForUpdate()->get();
        SecondaryClassAssignment::query()->whereIn('transition_student_id', $ids)->orderBy('id')->lockForUpdate()->get();
        $students->load(['classAssignment', 'placementDecisions', 'form']);
        if (count($sight->only($students)) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['student_ids' => 'Eine gewählte Person gehört nicht zu dieser Einschulung. Bitte die Seite neu laden.']);
        }
        $placing = array_flip($placing);
        foreach ($students as $student) {
            if ($student->not_entering_at !== null) {
                throw ValidationException::withMessages(['student_ids' => 'Eine gewählte Person tritt nicht in die Sekundarschule ein. Bitte die Seite neu laden.']);
            }
            // Eintritt an eine andere Schule (#324, U66): nicht einzuteilen
            if ($student->isNotPlaced()) {
                throw ValidationException::withMessages(['student_ids' => 'Eine gewählte Person ist «nicht einzuteilen» (Eintritt an eine andere Schule). Bitte die Seite neu laden.']);
            }
            if (isset($placing[$student->id]) && EffectivePlacement::of($student) === null) {
                throw ValidationException::withMessages(['student_ids' => 'Eine gewählte Person hat noch keine massgebende Zuteilung und lässt sich nicht einteilen.']);
            }
        }

        return $students;
    }

    private function placement(TransitionStudent $student): EffectivePlacement
    {
        return EffectivePlacement::of($student) ?? throw new \LogicException('Kind ohne massgebende Zuteilung.');
    }

    private function assertVersion(?SecondaryClassAssignment $assignment, ?int $expected): void
    {
        if ($assignment === null ? $expected !== null : $expected === null || $expected !== $assignment->lock_version) {
            throw new StaleModel($assignment ?? new SecondaryClassAssignment);
        }
    }

    /**
     * Nachtrag in der Schullaufbahn (K8): Ist das Kind schon übernommen, folgt die Klassenzuteilung ab Beginn des
     * Schuljahres der Einteilung; entfernte Einteilung löscht sie.
     */
    private function syncCareer(TransitionStudent $student, ?SecondarySchoolHouse $house, ?SecondaryClass $class, string $begin, User $user): void
    {
        if ($student->career_transferred_at === null || $student->learner_id === null) {
            return;
        }
        self::writeCareer($student->learner_id, $begin, $house, $class, $user->id);
    }

    /** Kind fällt ausserhalb des Einteilens aus seinem Schulhaus: gleicher Eintrag wie beim Entfernen (Auflage 1556). */
    public static function logLeft(SecondaryClassAssignment $assignment): void
    {
        SecurityLog::record('class_assignment.house_changed', Organization::id(), [
            'round_id' => $assignment->transition_round_id, 'from' => $assignment->secondary_school_house_id, 'to' => null, 'student_ids' => [$assignment->transition_student_id],
        ]);
    }

    /**
     * Abschrift von Schulhaus- und Klassenname in der Schullaufbahn nachführen, wenn ein Schulhaus oder eine Klasse
     * umbenannt wird (Auflage 534): nur für Kinder, die schon übernommen sind und deren Zuteilung noch auf dieses
     * Schulhaus zeigt. In der Transaktion der Umbenennung aufrufen.
     *
     * @return int Anzahl nachgeführter Zuteilungen
     */
    public static function renameCareer(SecondarySchoolHouse $house, ?SecondaryClass $class = null): int
    {
        $query = SecondaryClassAssignment::query()->where('secondary_school_house_id', $house->id);
        if ($class !== null) {
            $query->where('transition_round_id', $class->transition_round_id)->where('secondary_class_id', $class->id);
        }
        $assignments = $query->whereHas('student', fn ($q) => $q->whereNotNull('career_transferred_at')->whereNotNull('learner_id'))
            ->with(['student.round', 'secondaryClass'])->get();
        if ($assignments->isEmpty()) {
            return 0;
        }
        $careers = CareerClassAssignment::query()->where('secondary_school_house_id', $house->id)
            ->whereIn('learner_id', $assignments->map(fn (SecondaryClassAssignment $a): ?string => $a->student->learner_id)->filter()->values()->all())
            ->get()->groupBy('learner_id');

        $updated = 0;
        foreach ($assignments as $assignment) {
            $student = $assignment->student;
            $begin = TransitionTakeover::schoolYearBegin($student->round)->toDateString();
            foreach ($careers->get((string) $student->learner_id, []) as $career) {
                /** @var CareerClassAssignment $career */
                if ($career->starts_on->toDateString() !== $begin) {
                    continue;
                }
                $career->forceFill(['school_house_name' => $house->name, 'class_name' => $assignment->secondaryClass?->name]);
                if ($career->isDirty()) {
                    $career->save();
                    $updated++;
                }
            }
        }

        return $updated;
    }

    /**
     * Vor dem Löschen eines übernommenen Kindes das Schulhaus aus Einteilung oder Regel in der Schullaufbahn festhalten, wenn dort keines
     * steht: Sonst gälte die Person als «ohne Schulhaus» und alle Schulleitungen sähen sie (#439, Auflage 2172). Auch archivierte.
     */
    public static function keepHouse(TransitionStudent $student): void
    {
        if ($student->learner_id === null || CareerClassAssignment::query()->where('learner_id', $student->learner_id)->exists()) {
            return;
        }
        $origin = self::houseOfTransition($student->learner_id);
        if ($origin !== null) {
            self::writeCareer($student->learner_id, $origin['begin'], $origin['house'], $origin['class'], null);
        }
    }

    /**
     * Schulhaus aus dem Übertritt, solange die Schullaufbahn keines kennt: aus der Einteilung, sonst aus der Regel.
     *
     * @return array{house: SecondarySchoolHouse, class: SecondaryClass|null, begin: string, assigned: bool}|null
     */
    public static function houseOfTransition(string $learnerId): ?array
    {
        // mehrere verknüpfte Kinder: die späteste Einschulung, die eines bestimmt, sonst öffnete das Löschen des früheren das spätere Kind
        $students = TransitionStudent::query()->where('learner_id', $learnerId)->with(['round', 'transitionClass'])->get()
            ->sortByDesc(fn (TransitionStudent $s): string => $s->round->school_year_start.$s->created_at?->toIso8601String().$s->id);
        foreach ($students as $linked) {
            $assignment = SecondaryClassAssignment::query()->where('transition_student_id', $linked->id)->with(['house', 'secondaryClass'])->first();
            $house = $assignment?->house;
            if ($house === null && $linked->transitionClass !== null) {
                $rule = SecondaryHouseRule::query()->where('transition_round_id', $linked->transition_round_id)->where('sending_school_id', $linked->transitionClass->sending_school_id);
                $house = SecondarySchoolHouse::query()->whereKey($rule->value('secondary_school_house_id'))->first();
            }
            if ($house !== null) {
                return ['house' => $house, 'class' => $assignment?->secondaryClass, 'begin' => TransitionTakeover::schoolYearBegin($linked->round)->toDateString(), 'assigned' => $assignment !== null];
            }
        }

        return null;
    }

    /**
     * Klassenzuteilung der Schullaufbahn ab $begin anlegen, nachführen oder (ohne Schulhaus) löschen (K8, Auflage 534):
     * Abschrift von Schulhaus- und Klassenname, keine Abteilung. Genutzt bei der Übernahme und beim Nachtrag.
     */
    public static function writeCareer(string $learnerId, string $begin, ?SecondarySchoolHouse $house, ?SecondaryClass $class, ?string $userId): void
    {
        $existing = CareerClassAssignment::query()->where('learner_id', $learnerId)->whereDate('starts_on', $begin)->first();
        if ($house === null) {
            $existing?->delete();

            return;
        }
        // ein früherer, von Hand erfasster Zeitraum ohne Ende (#805) endet am Vortag
        $open = CareerClassAssignment::query()->where('learner_id', $learnerId)->whereDate('starts_on', '<', $begin)->whereNull('ends_on')->orderByDesc('starts_on')->first();
        $open?->forceFill(['ends_on' => CarbonImmutable::parse($begin)->subDay()->toDateString()])->save();
        ($existing ?? new CareerClassAssignment)->forceFill([
            'learner_id' => $learnerId,
            'school_year_start' => (int) substr($begin, 0, 4),
            'starts_on' => $begin,
            'secondary_school_house_id' => $house->id,
            'school_house_name' => $house->name,
            'class_name' => $class?->name,
            'recorded_by_id' => $userId,
        ])->save();
    }
}
