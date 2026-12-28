<?php

namespace App\Transition\Parents;

use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;

/** Name und Anschrift in Briefen an die Eltern: nur vollständige Adressen, sonst leer. */
final class GuardianAddress
{
    public static function name(TransitionGuardian $guardian): string
    {
        return trim(($guardian->first_name ?? '').' '.$guardian->last_name);
    }

    /** Die eigene Adresse der Person, nie jene des Kindes (Auflage 751). */
    public static function of(TransitionGuardian $guardian): string
    {
        $details = (array) $guardian->details;

        return self::block($details['street_address'] ?? null, $details['postal_code'] ?? null, $details['locality'] ?? null);
    }

    public static function ofChild(TransitionStudent $student): string
    {
        return self::block($student->street_address, $student->postal_code, $student->locality);
    }

    private static function block(mixed $street, mixed $postalCode, mixed $locality): string
    {
        [$street, $postalCode, $locality] = array_map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', [$street, $postalCode, $locality]);

        return $street !== '' && $postalCode !== '' && $locality !== '' ? $street."\n".$postalCode.' '.$locality : '';
    }
}
