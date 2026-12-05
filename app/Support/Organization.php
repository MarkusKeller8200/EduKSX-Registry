<?php

namespace App\Support;

/**
 * Organisation (Mandant) der laufenden Anfrage. Etappe 1 kennt genau eine Organisation aus der Konfiguration
 * (`registry.organization_id`, Umgebung EDUKSX_ORGANIZATION_ID); mit Ident bzw. Connect kommt sie aus der Anmeldung.
 */
final class Organization
{
    public static function id(): string
    {
        return strtolower((string) config('registry.organization_id'));
    }
}
