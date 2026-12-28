<?php

namespace App\Transition\Process;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Models\SecondaryClassAssignment;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\ClassAssignment\ClassAssignmentService;
use App\Transition\ClassAssignment\ClassAssignmentVariants;
use App\Transition\ExitOutcome;
use App\Transition\ReadLog;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Resultat nach dem Abschluss (#324, U65/U66, Auflagen 1230–1233): Gymiprüfung, Sportschule, Privatschule.
 *
 * - Erfassen nur mit transition_rounds.write (Route), ohne das Formular wieder zu öffnen: Formular, Zuteilungsentscheide
 *   und Unterschriften bleiben unverändert und gültig.
 * - Ein Wert, der einen Eintritt an eine andere Schule bedeutet, nimmt das Kind aus der Klasseneinteilung (Einteilung
 *   wird gelöscht wie bei «nicht eintretend», Auflage 535). Die Personaldaten bleiben bis «nicht eintretend» bzw. zur
 *   ordentlichen Frist; die Seite weist auf «nicht eintretend» hin (Auflage 1232).
 * - Den Wert sehen nur transition_rounds.write oder placement_decisions.read_sensitive; Lesen mit Wert im Leseprotokoll
 *   (Kontext detail), sonst nur «nicht einzuteilen» (Auflage 1233). Historie ohne Wert (Klasse S, Auflage 1231),
 *   Sicherheitsprotokoll nur mit IDs.
 * - Gesperrt für Kinder «nicht eintretend», nach der Übernahme in die Schullaufbahn und in abgeschlossenen Einschulungen.
 */
final class ExitOutcomes
{
    /** Darf die Person den Wert sehen (Auflage 1233)? */
    public static function mayRead(User $user, TransitionStudent $student): bool
    {
        return AccountRights::granted($user, 'transition_rounds.write') || HouseScope::granted($user, $student, 'placement_decisions.read_sensitive');
    }

    /**
     * Angaben für die Seite des Kindes; null ohne Resultat und ohne Recht zum Erfassen.
     *
     * @return array{value: string|null, label: string|null, recorded_at: string|null, recorded_by: string|null, editable: bool, not_placed: bool}|null
     */
    public static function props(User $user, TransitionStudent $student): ?array
    {
        $outcome = $student->exitOutcome();
        $editable = AccountRights::granted($user, 'transition_rounds.write') && self::lockReason($student) === null;
        if ($outcome === null && ! $editable) {
            return null;
        }
        $read = self::mayRead($user, $student);
        if ($read && $outcome !== null) {
            ReadLog::placementDecisions('detail', [$student->id], $student->transition_round_id);
        }

        return [
            'value' => $read ? $outcome?->value : null,
            'label' => $outcome === null ? null : ($read ? $outcome->label() : ($outcome->leaves() ? ExitOutcome::NOT_PLACED_LABEL : null)),
            'recorded_at' => $read ? $student->exit_outcome_at?->toIso8601String() : null,
            'recorded_by' => $read && $student->exit_outcome_by_id !== null ? User::query()->whereKey($student->exit_outcome_by_id)->value('name') : null,
            'editable' => $editable,
            'not_placed' => $outcome?->leaves() ?? false,
        ];
    }

    /** Warum nicht erfasst werden kann; null = erlaubt. */
    public static function lockReason(TransitionStudent $student): ?string
    {
        return match (true) {
            $student->not_entering_at !== null => 'Das Kind ist als nicht eintretend markiert.',
            $student->career_transferred_at !== null => 'Das Kind ist bereits in die Schullaufbahn übernommen.',
            $student->round->isClosed() => 'Die Einschulung ist abgeschlossen.',
            default => null,
        };
    }

    /**
     * Resultat setzen oder (null) entfernen.
     *
     * @return array{class_assignments: int}
     *
     * @throws InvalidArgumentException mit Meldung für die Oberfläche
     */
    public static function record(TransitionStudent $student, ?ExitOutcome $outcome, User $user): array
    {
        return DB::transaction(function () use ($student, $outcome, $user): array {
            /** @var TransitionStudent|null $fresh */
            $fresh = TransitionStudent::query()->with('round')->whereKey($student->id)->lockForUpdate()->first();
            if ($fresh === null) {
                throw new InvalidArgumentException('Das Kind gibt es nicht mehr.');
            }
            $locked = self::lockReason($fresh);
            if ($locked !== null) {
                throw new InvalidArgumentException($locked);
            }
            $fresh->forceFill([
                'exit_outcome' => $outcome?->value,
                'exit_outcome_at' => $outcome === null ? null : now(),
                'exit_outcome_by_id' => $outcome === null ? null : $user->id,
            ])->save();
            // Eintritt an eine andere Schule: aus der Klasseneinteilung nehmen (einzeln, Historie «deleted»)
            $removed = 0;
            if ($outcome?->leaves() ?? false) {
                foreach (SecondaryClassAssignment::query()->where('transition_student_id', $fresh->id)->get() as $assignment) {
                    $assignment->delete();
                    ClassAssignmentService::logLeft($assignment);
                    $removed++;
                }
                ClassAssignmentVariants::forget($fresh);
            }
            SecurityLog::record('student.exit_outcome', Organization::id(), [
                'student_id' => $fresh->id,
                'round_id' => $fresh->transition_round_id,
                'set' => $outcome !== null,
                'class_assignments_removed' => $removed,
            ]);
            $student->setRawAttributes($fresh->getAttributes(), true);

            return ['class_assignments' => $removed];
        });
    }

    /** Spalten, die «nicht eintretend» zurücksetzt (Auflage 1230). */
    public const COLUMNS = ['exit_outcome', 'exit_outcome_at', 'exit_outcome_by_id'];
}
