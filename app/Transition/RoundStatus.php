<?php

namespace App\Transition;

/** Status einer Übertrittsrunde (Story B1): vorbereitet, offen, abgeschlossen. */
enum RoundStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Vorbereitet',
            self::Open => 'Offen',
            self::Closed => 'Abgeschlossen',
        };
    }
}
