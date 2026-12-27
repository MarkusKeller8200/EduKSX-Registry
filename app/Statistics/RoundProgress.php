<?php

namespace App\Statistics;

/**
 * Fortschritt auf dem Dashboard (#662, Auflagen 88, 1569): «n von m» für Zuteilungsentscheide und Formulare, nur aus der bereits
 * unterdrückten Ausgabe der Statistik. Den Anteil gibt es nur, wenn beide Werte sichtbar sind und die Gruppe mindestens
 * {@see MIN_GROUP} Kinder zählt. Was die Statistik nicht liefert (fehlendes Recht, festgehaltene Zahlen), fehlt auch hier.
 *
 * @phpstan-import-type StatValue from SmallCounts
 */
final class RoundProgress
{
    /** Anteile erst ab dieser Gruppengrösse (Auflage 88) */
    public const MIN_GROUP = 20;

    private const LABELS = ['decided' => 'Zuteilungsentscheide', 'completed' => 'Formulare abgeschlossen'];

    /**
     * @param  array{round_totals: list<array{key: string, label: string, value: StatValue}>, students_total: StatValue, ...}  $statistics
     * @return list<array{key: string, label: string, value: StatValue, total: StatValue, percent: int|null}>
     */
    public static function from(array $statistics): array
    {
        $total = $statistics['students_total'];
        $values = array_column($statistics['round_totals'], 'value', 'key');
        $result = [];
        foreach (self::LABELS as $key => $label) {
            if (! array_key_exists($key, $values)) {
                continue;
            }
            $value = $values[$key];
            $result[] = [
                'key' => $key,
                'label' => $label,
                'value' => $value,
                'total' => $total,
                // abgerundet: 100 % steht erst da, wenn wirklich alle abgeschlossen sind
                'percent' => is_int($value) && is_int($total) && $total >= self::MIN_GROUP ? intdiv($value * 100, $total) : null,
            ];
        }

        return $result;
    }
}
