<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;

/** Schritt 12: Import in Escola/CMI inkl. Formulare – heute je Kind, Sammellauf folgt (#116). */
final class EscolaImport extends BaseStep
{
    public function key(): string
    {
        return 'escola_import';
    }

    public function order(): int
    {
        return 120;
    }

    public function label(): string
    {
        return 'Import in Escola/CMI inkl. Formulare';
    }

    public function office(): string
    {
        return 'Verwaltung Sek (Administration)';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        return StepState::Planned;
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->can('escola_transfers.write') ? ['href' => '/verwaltung/escola', 'label' => 'Escola'] : null;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        return 'Heute je Kind; der Sammellauf folgt (#116).';
    }
}
