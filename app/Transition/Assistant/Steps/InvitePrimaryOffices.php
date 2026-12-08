<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;

/** Schritt 2: Einladung an die Primar-Verwaltungen – folgt mit #111 (P2 ersetzt diese Datei). */
final class InvitePrimaryOffices extends BaseStep
{
    public function key(): string
    {
        return 'invite_primary_offices';
    }

    public function order(): int
    {
        return 20;
    }

    public function label(): string
    {
        return 'Einladung an die Primar-Verwaltungen';
    }

    public function office(): string
    {
        return 'Verwaltung Sek';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        return StepState::Planned;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        return 'Folgt mit dem Zugang der Primar-Verwaltungen (#111).';
    }
}
