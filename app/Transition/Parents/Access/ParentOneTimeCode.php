<?php

namespace App\Transition\Parents\Access;

use EduKSX\Core\Access\GuestAccess;

/**
 * Form der Einmalcodes an Eltern: 8 Zeichen Crockford, in der Mail als «ABCD EFGH». Die Codes der Anmeldung erzeugt und prüft eduksx/core
 * (#440, E70, E103); {@see generate()} dient nur der Einladung der zweiten Person (#841), die kein Zugang ist.
 */
final class ParentOneTimeCode
{
    public const LENGTH = 8;

    public static function generate(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= GuestAccess::CODE_ALPHABET[random_int(0, 31)];
        }

        return $code;
    }

    /** «ABCD EFGH» zum Lesen in der Mail. */
    public static function format(#[\SensitiveParameter] string $code): string
    {
        return substr($code, 0, 4).' '.substr($code, 4);
    }

    /** Eingabe vereinheitlichen wie beim Papiercode (Leer- und Bindestriche weg, I/L → 1, O → 0); null bei falscher Form. */
    public static function normalize(#[\SensitiveParameter] string $input): ?string
    {
        $code = strtoupper((string) preg_replace('/[\s\-–]+/u', '', $input));
        $code = strtr($code, ['I' => '1', 'L' => '1', 'O' => '0']);

        return strlen($code) === self::LENGTH && strspn($code, GuestAccess::CODE_ALPHABET) === self::LENGTH ? $code : null;
    }

    public static function minutes(): int
    {
        return intdiv(min(GuestAccess::ON_DEMAND_TTL, (int) config('eduksx.guest_access.code_ttl', GuestAccess::ON_DEMAND_TTL)), 60);
    }
}
