<?php

namespace App\Transition\Delivery;

use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\ImportStatus;
use Illuminate\Support\Carbon;

/**
 * Zahlen der Lieferaufträge einer Einschulung für die Assistent-Schritte 2 und 3 (#110, #111). Nur Mengen und die
 * nächste offene Frist, keine Namen (E8). Gezählt werden aktive (nicht archivierte) Gemeinden; als «geliefert» gilt eine
 * Gemeinde mit gemeldeter Lieferung oder mit übernommenem Import der Sek. Drei Abfragen fester Form, einmal je Snapshot.
 */
final class DeliveryCounts
{
    /** @return array{active: int, invited: int, delivered: int, next_due: Carbon|null} */
    public static function for(RoundSnapshot $snapshot): array
    {
        return $snapshot->remember('municipality_deliveries', function () use ($snapshot): array {
            $roundId = $snapshot->round->id;
            // Unterabfrage statt ID-Liste: feste Abfrageform, unabhängig von der Zahl der Gemeinden
            $active = fn () => SendingMunicipality::query()->whereNull('archived_at')->select('id');

            $deliveries = MunicipalityDelivery::query()->where('transition_round_id', $roundId)
                ->whereIn('sending_municipality_id', $active())
                ->get(['sending_municipality_id', 'invited_at', 'delivered_at', 'due_on']);

            $imported = ImportRun::query()->where('transition_round_id', $roundId)
                ->where('status', ImportStatus::Applied->value)->whereIn('sending_municipality_id', $active())
                ->distinct()->pluck('sending_municipality_id')->all();

            $delivered = $deliveries->whereNotNull('delivered_at')->pluck('sending_municipality_id')->merge($imported)->unique();
            $nextDue = $deliveries->whereNull('delivered_at')
                ->reject(fn (MunicipalityDelivery $d): bool => in_array($d->sending_municipality_id, $imported, true))
                ->min(fn (MunicipalityDelivery $d) => $d->due_on->toDateString());

            return [
                'active' => SendingMunicipality::query()->whereNull('archived_at')->count(),
                'invited' => $deliveries->whereNotNull('invited_at')->count(),
                'delivered' => $delivered->count(),
                'next_due' => is_string($nextDue) ? Carbon::parse($nextDue) : null,
            ];
        });
    }
}
