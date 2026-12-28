<?php

namespace App\Transition\Parents;

use App\Models\TransitionRound;

/**
 * Termine des Terminplans, die Eltern betreffen: gleich für alle Kinder der Einschulung, keine Angaben zu Personen. Im
 * Elternzugang immer, auf der öffentlichen Seite /info/eltern erst nach der Freigabe der Schulverwaltung (#724, U106).
 *
 * @phpstan-type ParentDate array{key: string, label: string, from: string, to: string|null, place: string|null}
 */
final class ParentDates
{
    /** @return list<ParentDate> */
    public static function of(TransitionRound $round): array
    {
        $dates = [
            ['info_event_on', 'Infoveranstaltung', $round->info_event_on, null, $round->info_event_place],
            ['placement_requests_due_on', 'Einteilungsgesuche bis', $round->placement_requests_due_on, null, null],
            ['transfer_talks_from_on', 'Übertrittsgespräche', $round->transfer_talks_from_on, $round->transfer_talks_to_on, null],
            ['signatures_due_on', 'Unterschrift der Eltern bis', $round->signatures_due_on, null, null],
        ];
        $result = [];
        foreach ($dates as [$key, $label, $from, $to, $place]) {
            if ($from !== null) {
                $result[] = ['key' => $key, 'label' => $label, 'from' => $from->toDateString(), 'to' => $to?->toDateString(), 'place' => $place];
            }
        }

        return $result;
    }

    /**
     * Freigegebene Termine der offenen Einschulungen, je Schuljahr. Nie Entwürfe, gesperrte oder abgeschlossene.
     *
     * @return list<array{school_year: string, dates: list<ParentDate>}>
     */
    public static function published(): array
    {
        return array_values(TransitionRound::query()->accessible()->whereNull('reopened_at')->whereNotNull('parent_dates_published_at')
            ->orderBy('school_year_start')->get()
            ->map(fn (TransitionRound $round): array => ['school_year' => $round->schoolYearLabel('lang'), 'dates' => self::of($round)])
            ->filter(fn (array $entry): bool => $entry['dates'] !== [])->all());
    }
}
