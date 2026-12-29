<?php

namespace App\Escola\Lists;

use App\Models\SendingMunicipality;
use App\Support\Features;

/**
 * Lässt sich die Liste einer Schulgemeinde aus Escola laden (#896)? Nur mit Schalter und Kürzel. Echte Verbindung nur in
 * Produktion, erfundene Daten nur ausserhalb: So gelangt weder eine echte Liste in eine Testumgebung noch eine erfundene
 * in den Betrieb.
 */
final class EscolaLists
{
    /** Kürzel: Kleinbuchstaben, Ziffern und Bindestrich, nie eine Adresse */
    public const KEY_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])$/';

    public static function available(SendingMunicipality $municipality): bool
    {
        return self::enabled() && preg_match(self::KEY_PATTERN, (string) $municipality->escola_key) === 1;
    }

    public static function enabled(): bool
    {
        return Features::enabled(Features::ESCOLA_LISTS) && self::driver() === (app()->environment('production') ? 'connectors' : 'fake');
    }

    public static function driver(): string
    {
        return (string) config('registry.escola.lists.driver');
    }
}
