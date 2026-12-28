<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Versionshinweise in Einfacher Sprache (#397, W1): die Liste «In Kürze» je veröffentlichter Version aus dem CHANGELOG.md, das mit
 * der Anwendung ausgeliefert wird. Hinweise für den Betrieb («Vor dem Update») und Unveröffentlichtes stehen nicht auf der Seite.
 */
final class ReleaseNotes
{
    /** @return list<array{version: string, date: string, notes: list<string>}> neuste zuerst */
    public static function all(): array
    {
        $changelog = str_replace("\r\n", "\n", (string) File::get(base_path('CHANGELOG.md')));
        preg_match_all('/^## \[(\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?)\] – (\d{4}-\d{2}-\d{2})\n(.*?)(?=^## \[|\z)/msu', $changelog, $versions, PREG_SET_ORDER);

        return array_map(fn (array $v): array => ['version' => $v[1], 'date' => $v[2], 'notes' => self::notes($v[3])], $versions);
    }

    /** @return list<string> */
    private static function notes(string $section): array
    {
        if (preg_match('/^\*\*In Kürze\*\*\n\n((?:- .*\n(?:  .*\n)*)+)/mu', $section."\n", $m) !== 1) {
            return [];
        }
        $notes = array_map(fn (string $note): string => Str::squish(str_replace('`', '', $note)), preg_split('/^- /mu', $m[1], -1, PREG_SPLIT_NO_EMPTY) ?: []);

        return array_values(array_map(fn (string $note): string => str_replace('**', '', $note), array_filter($notes, fn (string $note): bool => ! str_starts_with($note, '**Vor dem Update'))));
    }
}
