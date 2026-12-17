<?php

namespace App\Transition\Parents;

use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;

/**
 * Adresse des Kindes im Elternzugang (Auflage 751, #343): sichtbar und korrigierbar nur für eine erziehungsberechtigte
 * Person, deren eigene Adresse aus der Gemeindeliste (Strasse und PLZ) mit der Adresse des Kindes übereinstimmt. Fehlt
 * eine der Angaben oder weichen sie ab, bleibt die Adresse verborgen (datenschutzfreundliche Vorgabe).
 */
final class ChildAddress
{
    /** Felder des Kindes, die nur bei gleicher Adresse erscheinen */
    public const FIELDS = ['street_address', 'postal_code', 'locality'];

    public static function visibleTo(TransitionGuardian $guardian, TransitionStudent $student): bool
    {
        $details = is_array($guardian->details) ? $guardian->details : [];
        $street = self::normalize($details['street_address'] ?? null);
        $postal = self::normalize($details['postal_code'] ?? null);

        return $street !== '' && $postal !== ''
            && $street === self::normalize($student->street_address)
            && $postal === self::normalize($student->postal_code);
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
