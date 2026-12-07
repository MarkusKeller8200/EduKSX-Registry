<?php

namespace App\Statistics;

use Illuminate\Support\Facades\Log;

/**
 * Sekundäre Unterdrückung über mehrere Tabellen (#64, #55, DS17, U33, Auflage 88): Werte und die Gleichungen, die sie
 * verbinden (Zellen einer Zeile = ihr Total). Zwei Stufen:
 *
 * 1. Linien: Ist in einer Gleichung genau ein Wert unterdrückt, wird zusätzlich der kleinste noch sichtbare, nicht feste
 *    Wert unterdrückt (`secondary`).
 * 2. Prüfung über das ganze Gleichungssystem: Lässt sich ein unterdrückter Wert aus allen Gleichungen zusammen eindeutig
 *    bestimmen (Einheitsvektor im Zeilenraum, Gauss-Elimination), wird in einer seiner Gleichungen ein weiterer Wert
 *    unterdrückt – so lange, bis kein unterdrückter Wert mehr bestimmbar ist.
 *
 * Restlücke (Register Auflage 180): Intervallwissen («< 5» heisst 1–4, «–» heisst 0 oder ≥ 5) kann einen Wert in
 * seltenen Fällen trotzdem eingrenzen; vor dem Echtbetrieb erneut prüfen (#45).
 *
 * - Werte 1 bis Schwelle − 1 → `small`; 0 bleibt sichtbar (DS17).
 * - Feste Einträge (`fixed`) sind schon auf einer anderen Seite so veröffentlicht (z. B. Kinder je Gemeinde in Übersicht
 *   und Primarschulgemeinden); ihr Zustand wird übernommen und nie geändert.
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

    /** @var list<array{parts: list<string>, totals: list<string>}> */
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
     * Gleichung: Summe der Teile = Summe der Totale.
     *
     * @param  list<string>  $parts
     * @param  list<string>  $totals
     */
    public function line(array $parts, array $totals): void
    {
        $this->lines[] = ['parts' => $parts, 'totals' => $totals];
    }

    /** @return array<string, StatValue> */
    public function solve(): array
    {
        // höchstens so viele Runden, wie es Werte gibt: jede Runde unterdrückt mindestens einen weiteren
        for ($round = 0; $round <= count($this->values); $round++) {
            $this->solveLines();
            $determined = $this->determined();
            if ($determined === []) {
                break;
            }
            if (! $this->widen($determined)) {
                Log::warning('statistics.suppression_incomplete', ['count' => count($determined)]);
                break;
            }
        }

        $result = [];
        foreach ($this->values as $id => $value) {
            $result[$id] = $this->state[$id] === null ? $value : ['suppressed' => $this->state[$id]];
        }

        return $result;
    }

    private function solveLines(): void
    {
        do {
            $changed = false;
            foreach ($this->lines as $line) {
                $members = [...$line['parts'], ...$line['totals']];
                $hidden = array_filter($members, fn (string $id): bool => $this->state[$id] !== null);
                if (count($hidden) !== 1) {
                    continue;
                }
                $pick = $this->candidate($members);
                if ($pick !== null) {
                    $this->state[$pick] = 'secondary';
                    $changed = true;
                }
            }
        } while ($changed);
    }

    /**
     * Für jeden bestimmbaren Wert einen weiteren Wert in einer seiner Gleichungen unterdrücken.
     *
     * @param  list<string>  $determined
     */
    private function widen(array $determined): bool
    {
        $changed = false;
        foreach ($determined as $id) {
            if ($this->state[$id] === null) {
                continue;
            }
            if (! in_array($id, $this->determined(), true)) {
                continue;   // schon durch eine frühere Unterdrückung dieser Runde geschützt
            }
            $picked = false;
            foreach ($this->lines as $line) {
                $members = [...$line['parts'], ...$line['totals']];
                if (! in_array($id, $members, true)) {
                    continue;
                }
                $pick = $this->candidate($members);
                if ($pick !== null) {
                    $this->state[$pick] = 'secondary';
                    $changed = $picked = true;
                    break;
                }
            }
            if (! $picked && ($pick = $this->unlocking($id)) !== null) {
                $this->state[$pick] = 'secondary';
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * Ausweg, wenn die Gleichungen des Werts keinen sichtbaren Kandidaten mehr haben: der kleinste sichtbare, nicht feste
     * Wert irgendwo im Modell, dessen Unterdrückung den Wert unbestimmbar macht; sonst der kleinste überhaupt.
     */
    private function unlocking(string $id): ?string
    {
        $candidates = array_keys(array_filter($this->state, fn (?string $s, string $key): bool => $s === null && ! isset($this->fixed[$key]), ARRAY_FILTER_USE_BOTH));
        usort($candidates, fn (string $a, string $b): int => [$this->values[$a] === 0 ? 1 : 0, $this->values[$a], $a] <=> [$this->values[$b] === 0 ? 1 : 0, $this->values[$b], $b]);
        foreach ($candidates as $candidate) {
            $this->state[$candidate] = 'secondary';
            $still = in_array($id, $this->determined(), true);
            $this->state[$candidate] = null;
            if (! $still) {
                return $candidate;
            }
        }

        // kein einzelner Wert genügt: den kleinsten unterdrücken und in der nächsten Runde weiter prüfen
        return $candidates[0] ?? null;
    }

    /**
     * Unterdrückte Werte, die sich aus allen Gleichungen zusammen eindeutig ergeben: Gleichungen auf die unterdrückten
     * Werte reduzieren (sichtbare sind bekannt), reduzierte Zeilenstufenform bilden; ein Wert ist bestimmt, wenn eine
     * Zeile nur ihn enthält.
     *
     * @return list<string>
     */
    private function determined(): array
    {
        $hidden = array_values(array_keys(array_filter($this->state, fn (?string $s): bool => $s !== null)));
        if ($hidden === []) {
            return [];
        }
        $index = array_flip($hidden);
        $rows = [];
        foreach ($this->lines as $line) {
            $row = array_fill(0, count($hidden), 0.0);
            $any = false;
            foreach ([[$line['parts'], 1.0], [$line['totals'], -1.0]] as [$ids, $sign]) {
                foreach ($ids as $id) {
                    if (isset($index[$id])) {
                        $row[$index[$id]] += $sign;
                        $any = true;
                    }
                }
            }
            if ($any) {
                $rows[] = $row;
            }
        }

        // reduzierte Zeilenstufenform
        $columns = count($hidden);
        $pivotRow = 0;
        $pivots = [];
        for ($col = 0; $col < $columns && $pivotRow < count($rows); $col++) {
            $best = null;
            for ($r = $pivotRow; $r < count($rows); $r++) {
                if (abs($rows[$r][$col]) > 1e-9 && ($best === null || abs($rows[$r][$col]) > abs($rows[$best][$col]))) {
                    $best = $r;
                }
            }
            if ($best === null) {
                continue;
            }
            [$rows[$pivotRow], $rows[$best]] = [$rows[$best], $rows[$pivotRow]];
            $factor = $rows[$pivotRow][$col];
            foreach ($rows[$pivotRow] as $c => $v) {
                $rows[$pivotRow][$c] = $v / $factor;
            }
            foreach (array_keys($rows) as $r) {
                if ($r !== $pivotRow && abs($rows[$r][$col]) > 1e-9) {
                    $f = $rows[$r][$col];
                    foreach ($rows[$r] as $c => $v) {
                        $rows[$r][$c] = $v - $f * $rows[$pivotRow][$c];
                    }
                }
            }
            $pivots[$pivotRow] = $col;
            $pivotRow++;
        }

        $result = [];
        foreach ($pivots as $r => $col) {
            $others = 0;
            foreach ($rows[$r] as $c => $v) {
                if ($c !== $col && abs($v) > 1e-9) {
                    $others++;
                }
            }
            if ($others === 0) {
                $result[] = $hidden[$col];
            }
        }

        return $result;
    }

    /**
     * Kleinster sichtbarer, nicht fester Eintrag; Nullen nur, wenn kein positiver Wert bleibt.
     *
     * @param  list<string>  $members
     */
    private function candidate(array $members): ?string
    {
        $best = null;
        foreach ($members as $id) {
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
