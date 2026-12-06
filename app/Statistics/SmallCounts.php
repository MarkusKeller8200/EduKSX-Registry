<?php

namespace App\Statistics;

/**
 * Kleinzahlregel für Statistiken mit Personen (#55, DS17, KONZEPT-ADMIN AD17, KONZEPT-UEBERTRITT U33). Unterdrückt wird
 * hier im Backend, damit Rohwerte unter der Schwelle den Server nie verlassen; die Oberfläche zeigt die Werte mit
 * `StatCount` aus `@eduksx/ui` («< 5», «–», 0 sichtbar) und `StatCountLegend`.
 *
 * - Werte 1 bis Schwelle − 1 → `['suppressed' => 'small']`; 0 bleibt sichtbar.
 * - Sekundäre Unterdrückung: Ein Total ist rückrechenbar, sobald eine Zelle seiner Spalte unterdrückt ist. Dann wird
 *   das Total selbst `['suppressed' => 'secondary']` (statt einer weiteren Zelle), weil sich so aus den sichtbaren
 *   Zellen keine unterdrückte zurückrechnen lässt. Ein Total unter der Schwelle ist `small`.
 * - Differenzen und Filter: Seiten zeigen nur Spalten, die hier unterdrückt wurden, und rechnen im Browser nichts nach.
 *
 * Schwelle: `registry.statistics.threshold` (Vorgabe 5 nach DS17; AD17).
 *
 * @phpstan-type StatValue int|array{suppressed: 'small'|'secondary'}
 */
final class SmallCounts
{
    public static function threshold(): int
    {
        return max(2, (int) config('registry.statistics.threshold', 5));
    }

    /**
     * Ein einzelner Wert ohne Total.
     *
     * @return StatValue
     */
    public static function value(int $count): int|array
    {
        return $count > 0 && $count < self::threshold() ? ['suppressed' => 'small'] : $count;
    }

    /**
     * Eine Spalte mit Total: Zellen nach der Kleinzahlregel, Total sekundär unterdrückt, wenn eine Zelle unterdrückt ist.
     *
     * @template K of array-key
     *
     * @param  array<K, int>  $counts
     * @return array{cells: array<K, StatValue>, total: StatValue}
     */
    public static function column(array $counts): array
    {
        $cells = [];
        $suppressed = false;
        foreach ($counts as $key => $count) {
            $cells[$key] = self::value($count);
            $suppressed = $suppressed || is_array($cells[$key]);
        }

        $total = self::value(array_sum($counts));
        if ($suppressed && ! is_array($total)) {
            $total = ['suppressed' => 'secondary'];
        }

        return ['cells' => $cells, 'total' => $total];
    }
}
