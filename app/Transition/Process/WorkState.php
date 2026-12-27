<?php

namespace App\Transition\Process;

use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Transition\Deadline;

/**
 * Bearbeitungsstand eines Kindes bzw. einer Klasse für die Verwaltung (#633, #634): nur ob die Klassenlehrperson fertig ist,
 * nie das Ergebnis. Grundlage sind der neutrale Stand (Auflage 196) und die Frist der Klasse: Die Frist eines Kindes nach
 * ZE2 verriete die Elternerklärung (Auflagen 14, 26).
 */
enum WorkState: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Overdue = 'overdue';
    case NotEntering = 'not_entering';

    /** Erwartet die Relationen `form` und `placementDecisions`. */
    public static function ofStudent(TransitionStudent $student, bool $deadlinePassed): self
    {
        return match (StudentStage::of($student, false)) {
            StudentStage::NotEntering => self::NotEntering,
            StudentStage::Submitted => self::Done,
            StudentStage::Draft => $deadlinePassed ? self::Overdue : self::InProgress,
            default => $deadlinePassed ? self::Overdue : self::Open,
        };
    }

    /**
     * Stand der Klasse mit geladenen Kindern. Kinder «nicht eintretend» zählen nicht; ohne Kinder ist die Klasse offen.
     * `round` muss gesetzt sein.
     */
    public static function ofClass(TransitionClass $class): self
    {
        $passed = Deadline::passed(Deadline::forClass($class));
        $states = $class->students->map(fn (TransitionStudent $s): self => self::ofStudent($s, $passed))
            ->reject(fn (self $s): bool => $s === self::NotEntering);

        return match (true) {
            $states->isEmpty() => self::Open,
            $states->every(fn (self $s): bool => $s === self::Done) => self::Done,
            $passed => self::Overdue,
            $states->every(fn (self $s): bool => $s === self::Open) => self::Open,
            default => self::InProgress,
        };
    }
}
