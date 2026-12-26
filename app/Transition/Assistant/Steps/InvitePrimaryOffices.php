<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use App\Transition\Delivery\DeliveryCounts;

/** Schritt 2: Einladung an die Primar-Verwaltungen (#111): Lieferauftrag je aktiver Gemeinde mit Einladung. */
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
        $counts = DeliveryCounts::for($snapshot);

        return self::fromCounts($counts['invited'], $counts['active']);
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        $counts = DeliveryCounts::for($snapshot);

        return $counts['invited'].' von '.$counts['active'].' Schulgemeinden eingeladen';
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        // organizations.write: Recht der Zielseite (#572)
        return $snapshot->can('primary_offices.invite') && $snapshot->can('organizations.write') && ! $snapshot->closed()
            ? ['href' => '/verwaltung/schulen?einschulung='.$snapshot->round->id.'#schulgemeinden', 'label' => 'Schulgemeinden einladen']
            : null;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        return 'Die Einladung geht an die Funktionsadresse der Schulgemeinde; die Person erhält ein eigenes Konto mit Zugang nur zur eigenen Schulgemeinde.';
    }
}
