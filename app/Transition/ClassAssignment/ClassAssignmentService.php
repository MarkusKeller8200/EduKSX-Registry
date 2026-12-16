<?php

namespace App\Transition\ClassAssignment;

use App\Career\TransitionTakeover;
use App\Models\CareerClassAssignment;
use App\Models\SecondaryClass;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Process\EffectivePlacement;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kinder einteilen, Einteilung entfernen und abschliessen (#31, K2, K7, Entscheide F4–F6, F8).
 *
 * - Jeder Auftrag (einzeln oder Sammelauftrag) läuft in einer Transaktion mit gesperrten Kindern und Einteilungen. Der
 *   Stand je Kind (lock_version der Einteilung, null = noch nicht eingeteilt) muss zum gelesenen Stand passen; sonst wird
 *   der ganze Auftrag abgelehnt (kein teilweises Speichern, kein stilles Überschreiben).
 * - Einteilbar sind nur eintretende Kinder der Einschulung mit massgebender Zuteilung (EffectivePlacement, F4).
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

    /**
     * Kinder einem Schulhaus und optional einer Klasse zuteilen.
     *
     * @param  array<string, int|null>  $versions  Kind-ID → gelesener Stand der Einteilung (null = nicht eingeteilt)
     * @return array{assigned: int, changed: int, division_mismatch: int}
     *
     * @throws ValidationException
     */
    public function assign(TransitionRound $round, array $versions, string $houseId, ?string $classId, User $user): array
    {
        $this->target($round, $houseId, $classId);

        $mismatch = 0;
        $written = 0;
        try {
            DB::transaction(function () use ($round, $versions, $houseId, $classId, $user, &$mismatch, &$written): void {
                $students = $this->lockStudents($round, array_keys($versions));
                // Schulhaus und Klasse erneut prüfen und gegen gleichzeitiges Löschen bzw. Archivieren sperren
                [$house, $class] = $this->target($round, $houseId, $classId, lock: true);
                $completed = TransitionRound::query()->whereKey($round->id)->value('placement_completed_at') !== null;
                $begin = TransitionTakeover::schoolYearBegin($round)->toDateString();
                foreach ($students as $student) {
                    $placement = $this->placement($student);
                    /** @var SecondaryClassAssignment|null $assignment */
                    $assignment = $student->classAssignment;
                    $this->assertVersion($assignment, $versions[$student->id] ?? null);
                    if ($class?->division !== null && $class->division !== $placement->division->value) {
                        $mismatch++;
                    }

                    $assignment ??= new SecondaryClassAssignment;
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
                    $written++;
                    if ($changed) {
                        $this->syncCareer($student, $house, $class, $begin, $user);
                    }
                }
            });
        } catch (StaleModel|UniqueConstraintViolationException) {
            // gleichzeitig eingeteilt: die zweite Zeile je Kind scheitert am UNIQUE
            throw ValidationException::withMessages(['versions' => self::STALE]);
        }

        if ($written > 0) {
            SecurityLog::record('class_assignment.assigned', Organization::id(), [
                'round_id' => $round->id,
                'house_id' => $houseId,
                'class_id' => $classId,
                'count' => $written,
            ]);
        }

        return ['assigned' => count($versions), 'changed' => $written, 'division_mismatch' => $mismatch];
    }

    /**
     * Ziel der Einteilung: aktives Schulhaus der Organisation, Klasse derselben Einschulung und desselben Schulhauses.
     * Mit $lock in der Transaktion gesperrt (FOR SHARE), damit Löschen oder Archivieren nicht dazwischenkommt.
     *
     * @return array{0: SecondarySchoolHouse, 1: SecondaryClass|null}
     *
     * @throws ValidationException
     */
    private function target(TransitionRound $round, string $houseId, ?string $classId, bool $lock = false): array
    {
        $houses = SecondarySchoolHouse::query()->whereKey($houseId);
        $house = ($lock ? $houses->sharedLock() : $houses)->first();
        if (! $house instanceof SecondarySchoolHouse || $house->archived_at !== null) {
            throw ValidationException::withMessages(['house_id' => 'Bitte ein Schulhaus wählen.']);
        }
        $class = null;
        if ($classId !== null) {
            $classes = SecondaryClass::query()->where('transition_round_id', $round->id)->whereKey($classId);
            $class = ($lock ? $classes->sharedLock() : $classes)->first();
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
        $removed = 0;
        try {
            DB::transaction(function () use ($round, $versions, $user, &$removed): void {
                $students = $this->lockStudents($round, array_keys($versions), requirePlacement: false);
                $begin = TransitionTakeover::schoolYearBegin($round)->toDateString();
                foreach ($students as $student) {
                    $assignment = $student->classAssignment;
                    $this->assertVersion($assignment, $versions[$student->id] ?? null);
                    if ($assignment === null) {
                        continue;
                    }
                    $assignment->delete();
                    $removed++;
                    $this->syncCareer($student, null, null, $begin, $user);
                }
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['versions' => self::STALE]);
        }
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
                $counts = ClassAssignmentOverview::counts($fresh);
                $missing = $counts['eligible'] - $counts['with_class'];
                if ($missing > 0) {
                    throw ValidationException::withMessages(['complete' => $missing === 1
                        ? '1 Kind hat noch keine Klasse. Bitte zuerst alle Kinder einer Klasse zuteilen.'
                        : $missing.' Kinder haben noch keine Klasse. Bitte zuerst alle Kinder einer Klasse zuteilen.']);
                }
                if ($counts['eligible'] === 0) {
                    throw ValidationException::withMessages(['complete' => 'Es ist noch kein Kind eingeteilt.']);
                }
                $fresh->forceFill(['placement_completed_at' => now(), 'placement_completed_by_id' => $user->id])->save();
                $round->setRawAttributes($fresh->getAttributes(), true);
                SecurityLog::record('class_assignment.completed', Organization::id(), ['round_id' => $round->id, 'count' => $counts['with_class']]);
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['complete' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
    }

    /**
     * Kinder der Einschulung sperren und mit Einteilung und Zuteilung laden. Fehlt ein Kind, ist es nicht eintretend oder
     * (beim Zuteilen) ohne massgebende Zuteilung, wird der ganze Auftrag abgelehnt.
     *
     * @param  list<string>  $ids
     * @return Collection<int, TransitionStudent>
     */
    private function lockStudents(TransitionRound $round, array $ids, bool $requirePlacement = true): Collection
    {
        if ($ids === []) {
            throw ValidationException::withMessages(['student_ids' => 'Bitte mindestens ein Kind wählen.']);
        }
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->whereIn('id', $ids)
            ->orderBy('id')->lockForUpdate()->get();
        SecondaryClassAssignment::query()->whereIn('transition_student_id', $ids)->orderBy('id')->lockForUpdate()->get();
        $students->load(['classAssignment', 'placementDecisions', 'form']);
        if ($students->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['student_ids' => 'Ein gewähltes Kind gehört nicht zu dieser Einschulung. Bitte die Seite neu laden.']);
        }
        foreach ($students as $student) {
            if ($student->not_entering_at !== null) {
                throw ValidationException::withMessages(['student_ids' => 'Ein gewähltes Kind tritt nicht in die Sekundarschule ein. Bitte die Seite neu laden.']);
            }
            // Eintritt an eine andere Schule (#324, U66): nicht einzuteilen
            if ($student->isNotPlaced()) {
                throw ValidationException::withMessages(['student_ids' => 'Ein gewähltes Kind ist «nicht einzuteilen» (Eintritt an eine andere Schule). Bitte die Seite neu laden.']);
            }
            if ($requirePlacement && EffectivePlacement::of($student) === null) {
                throw ValidationException::withMessages(['student_ids' => 'Ein gewähltes Kind hat noch keine massgebende Zuteilung und lässt sich nicht einteilen.']);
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
