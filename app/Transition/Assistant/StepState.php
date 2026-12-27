<?php

namespace App\Transition\Assistant;

/**
 * Stand eines Schritts im Assistenten (#110, Plan P1 E2): nur berechnet. «folgt» = Funktion noch nicht verfügbar.
 * «überfällig» ist kein eigener Stand, sondern ein Zusatz (Frist vorbei, nicht erledigt).
 */
enum StepState: string
{
    case Open = 'open';
    case Running = 'running';
    case Done = 'done';
    case Planned = 'planned';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Offen',
            self::Running => 'In Bearbeitung',
            self::Done => 'Abgeschlossen',
            self::Planned => 'Folgt',
        };
    }
}
