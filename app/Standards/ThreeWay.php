<?php

namespace App\Standards;

use Closure;

/**
 * Drei-Wege-Vergleich von Texten nach Absätzen (#961): bisheriger Standard, neuer Standard, eigene Fassung. Ohne bekannte Grundlage
 * bleibt nur der Unterschied zwischen Standard und eigener Fassung.
 *
 * @phpstan-type Chunk array{kind: string, base: list<string>, standard: list<string>, own: list<string>}
 */
final class ThreeWay
{
    public const SAME = 'same';

    /** nur EduKSX hat geändert */
    public const STANDARD = 'standard';

    /** nur die Schule hat geändert */
    public const OWN = 'own';

    public const BOTH = 'both';

    /** Unterschied, Grundlage unbekannt */
    public const UNKNOWN = 'unknown';

    /** Grössere Vergleiche gelten als ein einziger Unterschied, damit niemand den Server mit einem Text bremst. */
    private const MAX_CELLS = 1_000_000;

    /** @return list<Chunk> */
    public static function compare(?string $base, string $standard, string $own): array
    {
        $chunks = self::chunks($base === null ? null : self::split($base), self::split($standard), self::split($own));
        $different = array_any($chunks, fn (array $chunk): bool => $chunk['kind'] !== self::SAME);

        // Unterschied nur in Leerzeilen: der ganze Text ist eine Stelle
        return $different || $standard === $own ? $chunks : [self::chunk($base === null ? null : [$base], [$standard], [$own])];
    }

    /**
     * Listen: Einträge nach ihrem Schlüssel (Kürzel, Schuljahr) statt nach der Reihenfolge der Absätze vergleichen, damit ein neuer
     * Eintrag von EduKSX eigene Änderungen an anderen Einträgen nicht mitnimmt. Gleiche Einträge in Folge ergeben eine Stelle.
     *
     * @param  Closure(string): string  $key  Schlüssel eines Absatzes
     * @return list<Chunk>
     */
    public static function compareEntries(?string $base, string $standard, string $own, Closure $key): array
    {
        $read = function (string $text) use ($key): array {
            $entries = [];
            foreach (self::split($text) as $entry) {
                $entries['#'.$key($entry)] = [$entry];
            }

            return $entries;
        };
        [$before, $now, $mine] = [$base === null ? null : $read($base), $read($standard), $read($own)];
        $chunks = [];
        foreach (array_keys($now + $mine) as $id) {
            $chunk = self::chunk($before === null ? null : $before[$id] ?? [], $now[$id] ?? [], $mine[$id] ?? []);
            $last = array_key_last($chunks);
            if ($last !== null && $chunk['kind'] === self::SAME && $chunks[$last]['kind'] === self::SAME) {
                foreach (['base', 'standard', 'own'] as $side) {
                    array_push($chunks[$last][$side], ...$chunk[$side]);
                }

                continue;
            }
            $chunks[] = $chunk;
        }

        return $chunks;
    }

    /**
     * @param  list<Chunk>  $chunks
     * @param  list<int>  $take  Stellen, an denen der Standard gilt; sonst bleibt die eigene Fassung
     */
    public static function merge(array $chunks, array $take): string
    {
        $parts = [];
        foreach ($chunks as $index => $chunk) {
            array_push($parts, ...(in_array($index, $take, true) ? $chunk['standard'] : $chunk['own']));
        }

        return implode("\n\n", $parts);
    }

    /** @return list<string> */
    private static function split(string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        return $text === '' ? [] : (preg_split('/\n(?:[ \t]*\n)+/', $text) ?: [$text]);
    }

    /**
     * @param  list<string>|null  $base
     * @param  list<string>  $standard
     * @param  list<string>  $own
     * @return list<Chunk>
     */
    private static function chunks(?array $base, array $standard, array $own): array
    {
        $anchor = $base ?? $own;
        $inStandard = self::matches($anchor, $standard);
        $inOwn = $base === null ? array_keys($own) : self::matches($anchor, $own);
        $chunks = [];
        $at = [0, 0, 0];   // Grundlage, Standard, eigene Fassung
        $add = function (int $a, int $s, int $o) use (&$chunks, &$at, $base, $anchor, $standard, $own): void {
            $parts = [array_slice($anchor, $at[0], $a - $at[0]), array_slice($standard, $at[1], $s - $at[1]), array_slice($own, $at[2], $o - $at[2])];
            // gleich viele Absätze: einzeln wählbar
            $single = count($parts[0]) === count($parts[1]) && count($parts[0]) === count($parts[2]);
            foreach ($single ? array_keys($parts[0]) : [null] as $i) {
                [$b, $n, $e] = $i === null ? $parts : array_map(fn (array $part): array => [$part[$i]], $parts);
                if ($b !== [] || $n !== [] || $e !== []) {
                    $chunks[] = self::chunk($base === null ? null : $b, $n, $e);
                }
            }
            $at = [$a, $s, $o];
        };
        foreach (array_keys($anchor) as $a) {
            if (isset($inStandard[$a], $inOwn[$a])) {
                $add($a, $inStandard[$a], $inOwn[$a]);
                $add($a + 1, $inStandard[$a] + 1, $inOwn[$a] + 1);
            }
        }
        $add(count($anchor), count($standard), count($own));

        return $chunks;
    }

    /**
     * @param  list<string>|null  $base
     * @param  list<string>  $standard
     * @param  list<string>  $own
     * @return Chunk
     */
    private static function chunk(?array $base, array $standard, array $own): array
    {
        return [
            'kind' => match (true) {
                $standard === $own => self::SAME,
                $base === null => self::UNKNOWN,
                $base === $own => self::STANDARD,
                $base === $standard => self::OWN,
                default => self::BOTH,
            },
            'base' => $base ?? [], 'standard' => $standard, 'own' => $own,
        ];
    }

    /**
     * Längste gemeinsame Folge: Stelle in `$a` → Stelle in `$b`.
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return array<int, int>
     */
    private static function matches(array $a, array $b): array
    {
        $found = [];
        $start = 0;
        while (isset($a[$start], $b[$start]) && $a[$start] === $b[$start]) {
            $found[$start] = $start;
            $start++;
        }
        $endA = count($a);
        $endB = count($b);
        while ($endA > $start && $endB > $start && $a[$endA - 1] === $b[$endB - 1]) {
            $found[--$endA] = --$endB;
        }
        if (($endA - $start) * ($endB - $start) > self::MAX_CELLS) {
            return $found;
        }
        $length = array_fill($start, $endA - $start + 1, array_fill($start, $endB - $start + 1, 0));
        for ($i = $endA - 1; $i >= $start; $i--) {
            for ($j = $endB - 1; $j >= $start; $j--) {
                $length[$i][$j] = $a[$i] === $b[$j] ? $length[$i + 1][$j + 1] + 1 : max($length[$i + 1][$j], $length[$i][$j + 1]);
            }
        }
        for ($i = $j = $start; $i < $endA && $j < $endB;) {
            if ($a[$i] === $b[$j]) {
                $found[$i++] = $j++;
            } elseif ($length[$i + 1][$j] >= $length[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return $found;
    }
}
