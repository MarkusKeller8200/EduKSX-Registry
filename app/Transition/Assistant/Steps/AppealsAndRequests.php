<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use Illuminate\Support\Carbon;

/**
 * Schritt 10: Rekurse und Ein-/Umteilungswünsche auswerten – Auswertung folgt (#115). Heute nur Totale zu Schulpflege
 * und Rekurs, nur mit placement_decisions.read_sensitive (Auflage 242).
 */
final class AppealsAndRequests extends BaseStep
{
    public function key(): string
    {
        return 'appeals_and_requests';
    }

    public function order(): int
    {
        return 100;
    }

    public function label(): string
    {
        return 'Rekurse und Ein-/Umteilungswünsche auswerten';
    }

    public function office(): string
    {
        return 'Verwaltung Sek';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        return StepState::Planned;
    }

    public function progress(RoundSnapshot $snapshot): ?string
    {
        $counts = $snapshot->sensitiveCounts();

        return $counts === null ? null : $counts['board'].' an die Schulpflege überwiesen, '.$counts['appeals'].' Rekurse';
    }

    public function deadline(RoundSnapshot $snapshot): ?Carbon
    {
        return $snapshot->round->placement_requests_due_on;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        return 'Die Auswertung folgt (#115); Schulpflege und Rekurs erfassen Sie heute beim Kind.';
    }
}
