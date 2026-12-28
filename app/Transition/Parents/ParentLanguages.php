<?php

namespace App\Transition\Parents;

use App\Support\RegistrySettings;
use EduKSX\Core\Settings\Settings;
use Throwable;

/**
 * Sprachen des Elternzugangs neben Deutsch (#842, U123). Je Sprache ein Systemschalter, Vorgabe aus: Eltern sehen eine Sprache erst, wenn eine
 * sprachkundige Person sie geprüft hat (Auflage 2224). Welche Sprache jemand wählt, erfährt der Server nie (Auflage 2223).
 */
final class ParentLanguages
{
    /** Kürzel wie in resources/js/lib/parent-language.ts */
    public const NAMES = [
        'sq' => 'Albanisch',
        'en' => 'Englisch',
        'it' => 'Italienisch',
        'pt' => 'Portugiesisch',
        'sr' => 'Serbisch',
        'ta' => 'Tamil',
        'tr' => 'Türkisch',
        'uk' => 'Ukrainisch',
    ];

    public static function key(string $code): string
    {
        return 'parents.language_'.$code;
    }

    public static function define(Settings $settings): void
    {
        foreach (self::NAMES as $code => $name) {
            $settings->define(self::key($code), [
                'type' => 'bool', 'label' => $name.' im Elternzugang anbieten', 'group' => RegistrySettings::GROUP_PARENT_LANGUAGES,
                'default' => false,
                'hint' => 'Erst einschalten, wenn eine sprachkundige Person die Prüfliste durchgesehen hat. An: Eltern können die Seiten des Elternzugangs auf '.$name.' lesen. Verbindlich bleibt die deutsche Fassung, E-Mails und Briefe bleiben deutsch.',
            ]);
        }
    }

    /** @return list<string> freigegebene Sprachen; unlesbare Einstellungen = keine */
    public static function released(): array
    {
        try {
            $settings = app(Settings::class);

            return array_values(array_filter(array_keys(self::NAMES), fn (string $code): bool => $settings->bool(self::key($code))));
        } catch (Throwable) {
            return [];
        }
    }
}
