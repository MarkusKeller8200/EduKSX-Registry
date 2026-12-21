<?php

namespace App\Transition\Parents\Access;

use App\Support\HashKey;

/**
 * Einmalcode je Anmeldung im Elternzugang (#322, EduKSX-Architektur RO21 b, Core-Rollenkonzept E103): Nach Link und
 * Papiercode geht ein kurzer Code an die bestätigte Adresse; erst mit ihm beginnt die Sitzung. 8 Zeichen Crockford
 * (wie `GuestAccess::CODE_LENGTH`, 40 Bit), gültig höchstens 10 Minuten und einmal (RO21 a). Gespeichert wird nur ein
 * HMAC; den Klartext erzeugt erst der Mailauftrag beim Senden, er liegt nie in der Warteschlange (Auflage 4).
 *
 * Dazu eine Bestätigung (`challenge`, 256 Bit Zufall): Klartext nur in der Serversitzung, in der Datenbank nur SHA-256.
 * Wer den Code aus dem Postfach liest, kann ihn ohne die Sitzung aus Schritt 1 nicht einlösen (E103 a).
 */
final class ParentOneTimeCode
{
    public const LENGTH = 8;

    public const CHALLENGE_PREFIX = 'registry_poc_';

    /** Felder, die einen ausgestellten Einmalcode ungültig machen (Widerruf, Sperre, neuer Link, neuer Code …). */
    public const CLEARED = ['otp_hash' => null, 'otp_challenge_hash' => null, 'otp_expires_at' => null, 'otp_attempts' => 0];

    public static function generate(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= ParentCode::ALPHABET[random_int(0, 31)];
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

        return strlen($code) === self::LENGTH && strspn($code, ParentCode::ALPHABET) === self::LENGTH ? $code : null;
    }

    /** HMAC über Zugang und Code (App-Schlüssel); getrennt vom Papiercode durch den Zweck im Text. */
    public static function hash(string $accessId, #[\SensitiveParameter] string $normalized): string
    {
        return hash_hmac('sha256', 'parent-otp|'.$accessId.'|'.$normalized, HashKey::get());
    }

    /** @return array{challenge: string, hash: string} */
    public static function challenge(): array
    {
        $challenge = self::CHALLENGE_PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return ['challenge' => $challenge, 'hash' => self::challengeHash($challenge)];
    }

    public static function challengeHash(#[\SensitiveParameter] string $challenge): string
    {
        return hash('sha256', $challenge);
    }

    public static function minutes(): int
    {
        return min(10, max(1, (int) config('registry.parents.one_time_code_minutes', 10)));
    }
}
