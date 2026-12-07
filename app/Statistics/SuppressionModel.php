<?php

namespace App\Statistics;

/**
 * Sekundäre Unterdrückung über mehrere Tabellen (#64, #55, DS17, U33): Werte und die Gleichungen, die sie verbinden
 * («Linien», z. B. Zellen einer Zeile und ihr Total). Ist in einer Linie genau ein Eintrag unterdrückt, liesse er sich
 * aus den übrigen zurückrechnen; dann wird zusätzlich der kleinste noch sichtbare, nicht feste Eintrag der Linie
 * unterdrückt (`secondary`), bis jede Linie keinen oder mindestens zwei unterdrückte Einträge hat.
 *
 * - Werte 1 bis Schwelle − 1 → `small`; 0 bleibt sichtbar (DS17).
 * - Feste Einträge (`fixed`) sind schon auf einer anderen Seite so veröffentlicht (z. B. Kinder je Gemeinde in Übersicht
 *   und Primarschulgemeinden); ihr Zustand wird übernommen und nie geändert, damit keine Seite einen Wert zeigt, den
 *   eine andere verbirgt.
 * - Gleiche Daten ergeben immer dasselbe Muster (feste Reihenfolge), unabhängig von den Rechten der Person.
 *
 * @phpstan-import-type StatValue from SmallCounts
 */
final class SuppressionModel
{
    /** @var array<string, int> */
    private array $values = [];

    /** @var array<string, 'small'|'secondary'|null> */
    private array $state = [];

    /** @var array<string, true> */
    private array $fixed = [];

    /** @var list<list<string>> */
    private array $lines = [];

    /** Wert mit der Kleinzahlregel. */
    public function add(string $id, int $count): void
    {
        $this->values[$id] = $count;
        $this->state[$id] = $count > 0 && $count < SmallCounts::threshold() ? 'small' : null;
    }

    /**
     * Wert, dessen Anzeige schon anderswo feststeht (Zahl oder `['suppressed' => …]`).
     *
     * @param  StatValue  $published
     */
    public function addFixed(string $id, int $count, int|array $published): void
    {
        $this->values[$id] = $count;
        $this->state[$id] = is_array($published) ? $published['suppressed'] : null;
        $this->fixed[$id] = true;
    }

    /**
     * Gleichung zwischen Einträgen (Summe der einen = Summe der anderen); das Vorzeichen spielt für die Regel keine Rolle.
     *
     * @param  list<string>  $ids
     */
    public function line(array $ids): void
    {
        $this->lines[] = $ids;
    }

    /** @return array<string, StatValue> */
    public function solve(): array
    {
        do {
            $changed = false;
            foreach ($this->lines as $line) {
                $hidden = array_filter($line, fn (string $id): bool => $this->state[$id] !== null);
                if (count($hidden) !== 1) {
                    continue;
                }
                $pick = $this->candidate($line);
                if ($pick !== null) {
                    $this->state[$pick] = 'secondary';
                    $changed = true;
                }
            }
        } while ($changed);

        $result = [];
        foreach ($this->values as $id => $value) {
            $result[$id] = $this->state[$id] === null ? $value : ['suppressed' => $this->state[$id]];
        }

        return $result;
    }

    /**
     * Kleinster sichtbarer, nicht fester Eintrag der Linie; Nullen nur, wenn kein positiver Wert bleibt.
     *
     * @param  list<string>  $line
     */
    private function candidate(array $line): ?string
    {
        $best = null;
        foreach ($line as $id) {
            if ($this->state[$id] !== null || isset($this->fixed[$id])) {
                continue;
            }
            if ($best === null) {
                $best = $id;

                continue;
            }
            $value = $this->values[$id];
            $bestValue = $this->values[$best];
            // positive Werte vor Nullen, sonst der kleinere
            if (($bestValue === 0 && $value > 0) || ($value > 0 && $value < $bestValue)) {
                $best = $id;
            }
        }

        return $best;
    }
}
