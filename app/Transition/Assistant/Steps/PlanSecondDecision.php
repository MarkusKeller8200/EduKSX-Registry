<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use Illuminate\Support\Carbon;

/**
 * Schritt 9: ZE2 mit Sek-LP planen – Planung folgt (#114). Heute nur die Zahl der ZE2-Fälle, und nur mit
 * placement_decisions.read_sensitive (Auflage 242); der Stand hängt nicht von Daten ab (immer «folgt»).
 */
final class PlanSecondDecision extends BaseStep
{
    public function key(): string
    {
        return 'plan_second_decision';
    }

    public function order(): int
    {
        return 90;
    }

    public function label(): string
    {
        return 'ZE2 mit Sek-Lehrpersonen planen';
    }

    public function office(): string
    {
        return 'Verwaltung Sek, Sek-Lehrpersonen';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        return StepState::Planned;
    }

    public function progress(RoundSnapshot $snapshot): ?string
    {
        $counts = $snapshot->sensitiveCounts();

        return $counts === null ? null : $counts['ze2'].' ZE2-Fälle (Eltern im ZE1 nicht einverstanden)';
    }

    public function deadline(RoundSnapshot $snapshot): ?Carbon
    {
        return $snapshot->round->second_submission_due_on;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        return 'Die Planung mit den Sek-Lehrpersonen folgt (#114).';
    }
}
