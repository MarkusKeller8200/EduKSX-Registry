<?php

namespace App\Transition\Assistant;

/**
 * Einheitlicher Stand einer Aufgabe im Cockpit «Zuteilung» (#758): Die Frist geht dem Handlungsbedarf vor, dieser dem Stand
 * der Bearbeitung. Nur berechnet, nie gespeichert.
 */
enum TaskStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Attention = 'attention';
    case Overdue = 'overdue';
    case Done = 'done';

    /** `$missing`: Angaben fehlen oder müssen geklärt werden */
    public static function of(StepState $state, bool $overdue, bool $dueSoon, bool $missing): self
    {
        return match (true) {
            $state === StepState::Done => self::Done,
            $overdue => self::Overdue,
            $dueSoon || $missing => self::Attention,
            $state === StepState::Running => self::Running,
            default => self::Pending,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Ausstehend',
            self::Running => 'In Bearbeitung',
            self::Attention => 'Handlungsbedarf',
            self::Overdue => 'Überfällig',
            self::Done => 'Abgeschlossen',
        };
    }
}
