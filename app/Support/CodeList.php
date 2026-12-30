<?php

namespace App\Support;

use App\Transition\Import\ImportFields;
use EduKSX\Core\Settings\Settings;
use Throwable;

/**
 * Länder und Sprachen (#965): eine Liste für Import, Eingabe und Druck. Jede Liste ist eine Einstellung in Textform, ein Absatz je
 * Eintrag; darum gelten für Vergleich, Zurückstellen, Datei und Eildatei dieselben Wege wie für Vorlagen. Form eines Absatzes:
 *
 *     CH Schweiz (ausgeblendet)
 *     auch: Schweizer, Swiss
 *
 * Kürzel: Nationalität ISO 3166-1 (`CH`), Erstsprache ISO 639 (`de`, `gsw`). Ausgeblendete werden weder vorgeschlagen noch beim Import
 * am Namen erkannt, auf Blättern bleibt ihr Name.
 *
 * @phpstan-type CodeEntry array{code: string, name: string, also: list<string>, hidden: bool}
 */
final class CodeList
{
    public const COUNTRIES = 'lists.countries';

    public const LANGUAGES = 'lists.languages';

    public const GROUP = 'Listen';

    /** Schlüssel → Bezeichnung, mitgelieferte Datei, Form des Kürzels und Hinweis dazu */
    public const LISTS = [
        self::COUNTRIES => ['Länder', 'laender', '/^[A-Z]{2}$/', 'zwei Grossbuchstaben, z. B. CH'],
        self::LANGUAGES => ['Sprachen', 'sprachen', '/^[a-z]{2,3}$/', 'zwei oder drei Kleinbuchstaben, z. B. de'],
    ];

    public const MAX_NAME = 60;

    public const MAX_ALSO = 20;

    private const MAX_ENTRIES = 400;

    private const MAX_LENGTH = 60_000;

    private const HIDDEN = ' (ausgeblendet)';

    /** @var array<string, array{0: string, 1: array<string, CodeEntry>}> zuletzt gelesene Fassung je Liste */
    private static array $read = [];

    public static function define(Settings $settings): void
    {
        foreach (self::LISTS as $key => [$label, $file]) {
            $settings->define($key, [
                'type' => 'text', 'label' => $label, 'max' => self::MAX_LENGTH, 'group' => self::GROUP, 'hint' => '',
                'default' => fn (): string => trim((string) file_get_contents(resource_path("lists/{$file}.txt"))),
            ]);
        }
    }

    /** @return array<string, CodeEntry> nach Kürzel; bei unlesbaren Einstellungen die mitgelieferte Liste */
    public static function entries(string $key): array
    {
        try {
            $settings = app(Settings::class);
            $text = $settings->string($key) ?: (string) $settings->definition($key)->defaultValue();
        } catch (Throwable $e) {
            report($e);
            $text = (string) file_get_contents(resource_path('lists/'.self::LISTS[$key][1].'.txt'));
        }
        if ((self::$read[$key][0] ?? null) !== $text) {
            self::$read[$key] = [$text, self::parse($text)];
        }

        return self::$read[$key][1];
    }

    /** @return array<string, CodeEntry> */
    public static function parse(string $text): array
    {
        $entries = [];
        foreach (preg_split('/\n\s*\n/', trim(str_replace(["\r\n", "\r"], "\n", $text))) ?: [] as $block) {
            [$head, $also] = explode("\n", $block, 2) + [1 => ''];
            [$code, $name] = explode(' ', trim($head), 2) + [1 => ''];
            if ($code === '') {
                continue;
            }
            $hidden = str_ends_with($name, self::HIDDEN);
            $entries[$code] = [
                'code' => $code, 'name' => trim($hidden ? substr($name, 0, -strlen(self::HIDDEN)) : $name),
                'also' => str_starts_with($also, 'auch: ') ? array_values(array_filter(array_map(trim(...), explode(',', substr($also, 6))), fn (string $name): bool => $name !== '')) : [],
                'hidden' => $hidden,
            ];
        }

        return $entries;
    }

    /** @param  array<string, CodeEntry>  $entries */
    public static function render(array $entries): string
    {
        return self::text(self::sorted($entries));
    }

    /**
     * Reihenfolge nach Name, damit derselbe Stand immer denselben Text ergibt
     *
     * @param  array<string, CodeEntry>  $entries
     * @return array<string, CodeEntry>
     */
    private static function sorted(array $entries): array
    {
        uasort($entries, fn (array $a, array $b): int => [ImportFields::normalize($a['name']), $a['code']] <=> [ImportFields::normalize($b['name']), $b['code']]);

        return $entries;
    }

    /** @param  array<string, CodeEntry>  $entries */
    private static function text(array $entries): string
    {
        return implode("\n\n", array_map(fn (array $entry): string => $entry['code'].' '.$entry['name'].($entry['hidden'] ? self::HIDDEN : '')
            .($entry['also'] === [] ? '' : "\nauch: ".implode(', ', $entry['also'])), $entries));
    }

    /** Fehler im Text einer Liste, sonst null. Der Text muss bis auf die Reihenfolge genau der Form entsprechen, damit nichts still verloren geht. */
    public static function problem(string $key, string $text): ?string
    {
        $entries = self::parse($text);
        [$label, , $pattern, $form] = self::LISTS[$key];
        if (mb_strlen($text) > self::MAX_LENGTH) {
            return "{$label}: zusammen mehr als ".self::MAX_LENGTH.' Zeichen.';
        }
        if ($entries === [] || count($entries) > self::MAX_ENTRIES) {
            return "{$label}: 1 bis ".self::MAX_ENTRIES.' Einträge.';
        }
        $names = [];
        foreach ($entries as $entry) {
            $code = $entry['code'];
            if (preg_match($pattern, $code) !== 1) {
                return "Kürzel «{$code}»: {$form}.";
            }
            if (count($entry['also']) > self::MAX_ALSO) {
                return "{$entry['name']}: höchstens ".self::MAX_ALSO.' weitere Schreibweisen.';
            }
            foreach ([$entry['name'], ...$entry['also']] as $name) {
                $normalized = ImportFields::normalize($name);
                if ($normalized === '' || mb_strlen($name) > self::MAX_NAME || preg_match("/^[\\p{L}\\p{M} .'’()\\-]+$/u", $name) !== 1) {
                    return "«{$name}» ({$code}): nur Buchstaben, 1 bis ".self::MAX_NAME.' Zeichen.';
                }
                if ($entry['hidden']) {
                    continue;   // wird am Namen nicht erkannt
                }
                if (isset($names[$normalized]) && $names[$normalized] !== $code) {
                    return "«{$name}» steht bei {$names[$normalized]} und bei {$code}.";
                }
                $names[$normalized] = $code;
            }
        }

        return self::text($entries) === $text ? null : "{$label}: Der Text hat nicht die Form der Liste.";
    }

    public static function name(string $key, ?string $code): ?string
    {
        if ($code === null) {
            return null;
        }
        $clean = trim($code);

        return self::entries($key)[$key === self::COUNTRIES ? strtoupper($clean) : strtolower($clean)]['name'] ?? $code;
    }

    /** @return list<string> Vorschläge für die Eingabe */
    public static function suggestions(string $key): array
    {
        return array_values(array_map(fn (array $entry): string => $entry['name'], array_filter(self::entries($key), fn (array $entry): bool => ! $entry['hidden'])));
    }

    /** Kürzel zu einem Namen oder einer weiteren Schreibweise */
    public static function code(string $key, string $name): ?string
    {
        $normalized = ImportFields::normalize($name);
        if ($normalized === '') {
            return null;
        }
        foreach (self::entries($key) as $entry) {
            if (! $entry['hidden'] && array_any([$entry['name'], ...$entry['also']], fn (string $known): bool => ImportFields::normalize($known) === $normalized)) {
                return $entry['code'];
            }
        }

        return null;
    }
}
