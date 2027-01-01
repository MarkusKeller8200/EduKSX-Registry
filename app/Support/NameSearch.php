<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Suchen und Ordnen nach Namen: klein, Umlaute ausgeschrieben, Akzente weg («Zoë» = «zoe»). Nur im Speicher, nie gespeichert. */
final class NameSearch
{
    /** NameKey lässt seltene Akzentbuchstaben weg, darum hier eigens */
    public static function fold(string $text): string
    {
        $key = (string) preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($text, 'de')));

        return $key !== '' ? $key : mb_strtolower($text);
    }

    /** @return list<string> jedes Wort der Suche einzeln */
    public static function words(string $search): array
    {
        return array_map(self::fold(...), preg_split('/[\s\-–]+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /** @param list<string> $words aus {@see words()} */
    public static function matches(array $words, string ...$texts): bool
    {
        // «mueller» und «muller» finden beide «Müller»
        $folded = [...array_map(self::fold(...), $texts), ...array_map(fn (string $text): string => strtolower(Str::ascii($text)), $texts)];

        return array_all($words, fn (string $word): bool => array_any($folded, fn (string $text): bool => str_contains($text, $word)));
    }

    public static function sortKey(string $family, string $name): string
    {
        return self::fold($family).' '.self::fold($name);
    }
}
