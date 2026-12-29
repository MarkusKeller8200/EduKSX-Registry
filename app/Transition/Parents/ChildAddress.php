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

    /** Hat das Kind keine Adresse, die Person aber schon? Dann darf sie ihre eigene vorschlagen. */
    public static function missing(TransitionGuardian $guardian, TransitionStudent $student): bool
    {
        $details = is_array($guardian->details) ? $guardian->details : [];

        return self::key($details['street_address'] ?? null, $details['postal_code'] ?? null) !== ''
            && self::normalize($student->street_address) === '' && self::normalize($student->postal_code) === '' && self::normalize($student->locality) === '';
    }

    /**
     * Fast gleich, aber nicht gleich: vermutlich ein Tippfehler (#874). Öffnet nie etwas («Bachstrasse» und «Buchstrasse» sind zwei
     * Strassen), sondern weist die Verwaltung darauf hin. PLZ und Hausnummer müssen genau stimmen.
     */
    public static function similar(TransitionGuardian $guardian, TransitionStudent $student): bool
    {
        $details = is_array($guardian->details) ? $guardian->details : [];
        $parts = fn (string $key): ?array => preg_match('/^(.+\|)(\D+)(\d.*)$/u', $key, $m) === 1 ? [$m[1], $m[2], $m[3]] : null;
        $one = $parts(self::key($details['street_address'] ?? null, $details['postal_code'] ?? null));
        $two = $parts(self::key($student->street_address, $student->postal_code));

        return $one !== null && $two !== null && $one !== $two && $one[0] === $two[0] && $one[2] === $two[2] && levenshtein($one[1], $two[1]) <= 2;
    }

    /** Vergleichswert einer Adresse (PLZ und Strasse); leer, wenn eine Angabe fehlt. */
    public static function key(mixed $street, mixed $postalCode): string
    {
        [$street, $postalCode] = [self::normalize($street), self::normalize($postalCode)];

        return $street !== '' && $postalCode !== '' ? $postalCode.'|'.$street : '';
    }

    /** Vergleich ohne Gross-/Kleinschreibung, Satzzeichen und Leerraum; «str.» und «strasse», «wg.» und «weg», «ü» und «ue» gelten als gleich. */
    private static function normalize(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value)) {
            return '';
        }
        $value = mb_strtolower(trim((string) $value));
        $value = strtr($value, ['ß' => 'ss', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'ç' => 'c']);
        $value = (string) preg_replace('/str\.?(?=\s|\d|$)/u', 'strasse', $value);

        $value = (string) preg_replace('/(?<=\p{L})wg\.?(?=\s|\d|$)/u', 'weg', $value);

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $value);
    }
}
