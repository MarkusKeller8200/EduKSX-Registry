<?php

namespace App\Transition\Parents\Access;

use App\Support\HashKey;

/**
 * Papiercode des Elternzugangs (#224, E1b): eigener Zugangscode, nicht der Dokumentcode aus Z5 (Auflage 615 «Code ist
 * kein Zugang»). Crockford-Zeichensatz (ohne I, L, O, U), 10 Zeichen Zufall (50 Bit) und ein Prüfzeichen, gedruckt in
 * Gruppen `ABCDE-FGHJK-M`. Das Prüfzeichen fängt Tippfehler ab, bevor ein Versuch zählt; es verrät nichts über einen
 * Zugang. Gespeichert wird nur ein HMAC (Entscheid F5), nie der Code.
 */
final class ParentCode
{
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public const LENGTH = 10;

    public static function generate(): string
    {
        $body = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $body .= self::ALPHABET[random_int(0, 31)];
        }

        return self::format($body.self::checkCharacter($body));
    }

    /** «ABCDEFGHJKM» → «ABCDE-FGHJK-M» */
    public static function format(string $normalized): string
    {
        return substr($normalized, 0, 5).'-'.substr($normalized, 5, 5).'-'.substr($normalized, 10);
    }

    /**
     * Eingabe vereinheitlichen: Leer- und Bindestriche weg, Grossbuchstaben, I/L → 1, O → 0 (Crockford). Null, wenn
     * Länge, Zeichen oder Prüfzeichen nicht stimmen.
     */
    public static function normalize(string $input): ?string
    {
        $code = strtoupper((string) preg_replace('/[\s\-–]+/u', '', $input));
        $code = strtr($code, ['I' => '1', 'L' => '1', 'O' => '0']);
        if (strlen($code) !== self::LENGTH + 1 || strspn($code, self::ALPHABET) !== self::LENGTH + 1) {
            return null;
        }
        $body = substr($code, 0, self::LENGTH);

        return hash_equals(self::checkCharacter($body), $code[self::LENGTH]) ? $code : null;
    }

    /** Prüfzeichen: gewichtete Summe der Zeichenwerte modulo 31 (erkennt fast alle einzelnen Tippfehler und Vertauschungen). */
    public static function checkCharacter(string $body): string
    {
        $sum = 0;
        foreach (str_split($body) as $i => $char) {
            $sum += ($i + 1) * (int) strpos(self::ALPHABET, $char);
        }

        return self::ALPHABET[$sum % 31];
    }

    /** HMAC über Zugang und vereinheitlichten Code (App-Schlüssel). */
    public static function hash(string $accessId, string $normalized): string
    {
        return hash_hmac('sha256', 'parent-code|'.$accessId.'|'.$normalized, HashKey::get());
    }
}
