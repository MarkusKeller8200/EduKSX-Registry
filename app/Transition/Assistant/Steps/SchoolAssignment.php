<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;

/** Schritt 11: Schulhauseinteilung – folgt mit der Klasseneinteilung (#31). */
final class SchoolAssignment extends BaseStep
{
    public function key(): string
    {
        return 'school_assignment';
    }

    public function order(): int
    {
        return 110;
    }

    public function label(): string
    {
        return 'Schulhauseinteilung';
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
        return 'Folgt mit der Klasseneinteilung (#31).';
    }
}
