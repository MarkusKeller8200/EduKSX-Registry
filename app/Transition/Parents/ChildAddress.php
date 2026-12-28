<?php

namespace App\Transition\Parents;

use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;

/**
 * Adresse und Telefon des Kindes im Elternzugang (Auflagen 751, 1247, #343): sichtbar und korrigierbar nur für eine
 * erziehungsberechtigte Person, deren eigene Adresse aus der Gemeindeliste (Strasse und PLZ) mit der Adresse des Kindes
 * übereinstimmt. Fehlt eine der Angaben oder weichen sie ab, bleiben sie verborgen (datenschutzfreundliche Vorgabe):
 * Auch die Telefonnummer des Haushalts verriete sonst, wo das Kind lebt.
 */
final class ChildAddress
{
    /** Felder des Kindes, die nur bei gleicher Adresse erscheinen (Telefon: Auflage 1247) */
    public const FIELDS = ['street_address', 'postal_code', 'locality', 'phone'];

    public static function visibleTo(TransitionGuardian $guardian, TransitionStudent $student): bool
    {
        $details = is_array($guardian->details) ? $guardian->details : [];
        $own = self::key($details['street_address'] ?? null, $details['postal_code'] ?? null);

        return $own !== '' && $own === self::key($student->street_address, $student->postal_code);
    }

    /** Vergleichswert einer Adresse (PLZ und Strasse); leer, wenn eine Angabe fehlt. */
    public static function key(mixed $street, mixed $postalCode): string
    {
        [$street, $postalCode] = [self::normalize($street), self::normalize($postalCode)];

        return $street !== '' && $postalCode !== '' ? $postalCode.'|'.$street : '';
    }

    /** Vergleich ohne Gross-/Kleinschreibung, Satzzeichen und Leerraum; «str.» und «strasse» gelten als gleich. */
    private static function normalize(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value)) {
            return '';
        }
        $value = mb_strtolower(trim((string) $value));
        $value = str_replace('ß', 'ss', $value);
        $value = (string) preg_replace('/str\.?(?=\s|\d|$)/u', 'strasse', $value);

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $value);
    }
}
