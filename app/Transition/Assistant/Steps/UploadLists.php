<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use App\Transition\Delivery\DeliveryCounts;
use Illuminate\Support\Carbon;

/**
 * Schritt 3: Listen hochladen (#110, #111) – durch die Primar-Verwaltung (Upload unter /primar) oder ersatzweise durch
 * die Sek (Import). Eine Gemeinde gilt als geliefert mit gemeldeter Lieferung oder übernommenem Import.
 */
final class UploadLists extends BaseStep
{
    public function key(): string
    {
        return 'upload_lists';
    }

    public function order(): int
    {
        return 30;
    }

    public function label(): string
    {
        return 'Klassenlisten hochladen';
    }

    public function office(): string
    {
        return 'Verwaltung Primar';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        $counts = DeliveryCounts::for($snapshot);

        return self::fromCounts($counts['delivered'], $counts['active']);
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        $counts = DeliveryCounts::for($snapshot);

        return $counts['delivered'].' von '.$counts['active'].' Schulgemeinden geliefert';
    }

    /** Nächste Frist eines noch offenen Lieferauftrags. */
    public function deadline(RoundSnapshot $snapshot): ?Carbon
    {
        return DeliveryCounts::for($snapshot)['next_due'] ?? $snapshot->round->data_delivery_due_on;
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->can('imports.write') && ! $snapshot->closed()
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/import', 'label' => 'Liste selbst einlesen']
            : null;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        return 'Die Primar-Verwaltungen laden ihre Liste selbst hoch; fehlt eine, kann die Verwaltung Sek sie wie bisher einlesen.';
    }
}
