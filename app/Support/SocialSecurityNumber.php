<?php

namespace App\Support;

/**
 * AHV-Nummer (AHVN13, 756.xxxx.xxxx.xy): Format und Prüfziffer (EAN-13). Nie als Schlüssel, Suche, Dublette, Liste,
 * Protokoll oder Dateiname verwenden (Auflage 39). Testdaten haben absichtlich eine falsche Prüfziffer.
 */
final class SocialSecurityNumber
{
    public const PATTERN = '/^756[.\s-]?\d{4}[.\s-]?\d{4}[.\s-]?\d{2}$/';

    /** Nur die 13 Ziffern, sonst null (kein AHV-Format). */
    public static function digits(string $value): ?string
    {
        $value = trim($value);
        if (preg_match(self::PATTERN, $value) !== 1) {
            return null;
        }

        return (string) preg_replace('/\D/', '', $value);
    }

    /** Schreibweise 756.1234.5678.97 */
    public static function format(string $digits): string
    {
        return substr($digits, 0, 3).'.'.substr($digits, 3, 4).'.'.substr($digits, 7, 4).'.'.substr($digits, 11, 2);
    }

    /** Prüfziffer nach EAN-13 (Gewichte 1 und 3 von links). */
    public static function hasValidCheckDigit(string $digits): bool
    {
        if (preg_match('/^\d{13}$/', $digits) !== 1) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $digits[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10 === (int) $digits[12];
    }
}
