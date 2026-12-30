<?php

namespace App\Documents;

use App\Mail\Templates\MailTemplates;
use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Briefpapier aller Dokumente (#641, AD63): Absenderzeile unter dem Kopf, Fusszeile über der Seitenzahl und Ränder in mm.
 * Die Vorgabe entspricht dem bisherigen Aussehen. Nur Angaben der Schule, keine der Einschulung und keine Namen von
 * Personen (Auflage 1755). Das Logo gehört zu den Einstellungen der Schule (#578).
 *
 * @phpstan-type Paper array{sender: string, footer: list<string>, left: int, right: int, top: int, bottom: int}
 */
final class Letterhead
{
    public const GROUP = 'Briefpapier';

    public const SENDER = 'document.letterhead.sender';

    public const FOOTER = 'document.letterhead.footer';

    public const MAX_SENDER = 200;

    public const MAX_FOOTER = 300;

    public const FOOTER_LINES = 2;

    /** Ränder in mm: [Bezeichnung, Vorgabe, kleinster, grösster Wert]. Oben und unten bleibt Platz für Kopf und Fuss. */
    public const MARGINS = [
        'left' => ['Rand links', 25, 15, 35],
        'right' => ['Rand rechts', 25, 15, 35],
        'top' => ['Rand oben', 32, 28, 60],
        'bottom' => ['Rand unten', 25, 25, 45],
    ];

    public static function margin(string $side): string
    {
        return 'document.letterhead.margin_'.$side;
    }

    public static function define(Settings $settings): void
    {
        $text = ['type' => 'text', 'default' => '', 'group' => self::GROUP, 'hint' => ''];
        $settings->define(self::SENDER, $text + ['label' => 'Absenderzeile', 'max' => self::MAX_SENDER]);
        $settings->define(self::FOOTER, $text + ['label' => 'Fusszeile', 'max' => self::MAX_FOOTER]);
        foreach (self::MARGINS as $side => [$label, $default, $min, $max]) {
            $settings->define(self::margin($side), ['type' => 'int', 'label' => $label, 'default' => $default, 'min' => $min, 'max' => $max, 'unit' => 'mm', 'group' => self::GROUP, 'hint' => '']);
        }
    }

    /**
     * Briefpapier mit eingesetzten Angaben; unlesbare Einstellungen: Vorgabe, ein Dokument scheitert daran nie.
     *
     * @param  array<string, string>|null  $values  Angaben der Schule; null = die gespeicherten
     * @return Paper
     */
    public static function current(?array $values = null): array
    {
        try {
            $settings = app(Settings::class);
            $values ??= MailTemplates::schoolValues();
            $footer = array_map(fn (string $line): string => self::fill($line, $values), explode("\n", $settings->string(self::FOOTER)));

            return [
                'sender' => self::fill($settings->string(self::SENDER), $values),
                'footer' => array_values(array_filter($footer, fn (string $line): bool => $line !== '')),
                'left' => $settings->int(self::margin('left')),
                'right' => $settings->int(self::margin('right')),
                'top' => $settings->int(self::margin('top')),
                'bottom' => $settings->int(self::margin('bottom')),
            ];
        } catch (Throwable $e) {
            Log::warning('Briefpapier nicht lesbar, Vorgabe verwendet', ['exception' => $e::class]);

            return self::plain();
        }
    }

    /** @return Paper */
    public static function plain(): array
    {
        return ['sender' => '', 'footer' => [], 'left' => self::MARGINS['left'][1], 'right' => self::MARGINS['right'][1], 'top' => self::MARGINS['top'][1], 'bottom' => self::MARGINS['bottom'][1]];
    }

    /**
     * Angaben einsetzen. Teile zwischen «·» ohne Inhalt fallen weg, damit bei einer fehlenden Telefonnummer kein Punkt
     * übrig bleibt.
     *
     * @param  array<string, string>  $values
     */
    private static function fill(string $line, array $values): string
    {
        $parts = array_map(fn (string $part): string => trim((string) preg_replace('/\s+/u', ' ', MailTemplates::replace($part, $values))), explode('·', $line));

        return implode(' · ', array_filter($parts, fn (string $part): bool => $part !== ''));
    }
}
