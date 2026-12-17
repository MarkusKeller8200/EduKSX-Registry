<?php

namespace App\Support;

use App\Casts\SpecialNeedsEncrypted;
use RuntimeException;

/**
 * Schlüssel für Prüfwerte (HMAC), getrennt von den Schlüsseln der Verschlüsselung (#340): Einmalcodes, Elterncodes,
 * Dokumentcodes auf Papier, Abgleich von E-Mail-Adressen, Kalender-Abo. Ohne eigene Angabe gilt der bisherige Wert
 * (APP_KEY bzw. für den Stand der Rückseite der K4-Schlüssel), damit bestehende Prüfwerte gültig bleiben.
 *
 * Vor einem Wechsel des APP_KEY wird REGISTRY_HASH_KEY auf den bisherigen APP_KEY gesetzt (ganze Zeichenfolge samt
 * «base64:»); vor einem Wechsel des K4-Schlüssels entsprechend REGISTRY_SPECIAL_NEEDS_HASH_KEY. Danach lassen sich die
 * Schlüssel der Verschlüsselung wechseln, ohne Codes und gedruckte Formulare zu entwerten. Ein Wechsel der Schlüssel für
 * Prüfwerte selbst entwertet alle Codes und ist nur als Notfallweg gedacht.
 */
final class HashKey
{
    /** Mindestlänge eines eigenen Schlüssels (Zeichen) */
    public const MIN_LENGTH = 32;

    /** Schlüssel für Prüfwerte ausserhalb der Rückseite. */
    public static function get(): string
    {
        $own = (string) config('registry.hash_key', '');
        if ($own === '') {
            return (string) config('app.key');
        }
        self::assertLength($own, 'REGISTRY_HASH_KEY');

        return $own;
    }

    /**
     * Schlüssel für den Stand der Rückseite (K4, U14): nie der allgemeine Schlüssel, sonst liessen sich die wenigen
     * Kombinationen der K4-Häkchen durchrechnen. Ohne eigene Angabe die Bytes des K4-Schlüssels wie bisher.
     */
    public static function specialNeeds(): string
    {
        $own = (string) config('registry.special_needs_hash_key', '');
        if ($own === '') {
            return SpecialNeedsEncrypted::encrypter()->getKey();
        }
        self::assertLength($own, 'REGISTRY_SPECIAL_NEEDS_HASH_KEY');
        // «base64:…» wie beim K4-Schlüssel als Bytes, damit der bisherige Wert unverändert weiter gilt
        $bytes = KeyMaterial::bytes($own);
        if ($bytes === null) {
            throw new RuntimeException('REGISTRY_SPECIAL_NEEDS_HASH_KEY ist ungültig (base64:… lässt sich nicht lesen).');
        }
        $others = [
            ...KeyMaterial::appKeys(),
            ...KeyMaterial::all([config('registry.hash_key'), config('registry.special_details_key')]),
            ...KeyMaterial::all((array) config('registry.special_details_previous_keys', [])),
        ];
        if (in_array($bytes, $others, true)) {
            throw new RuntimeException(
                'REGISTRY_SPECIAL_NEEDS_HASH_KEY muss sich vom APP_KEY (auch von früheren), vom REGISTRY_HASH_KEY und vom Schlüssel der besonderen Angaben unterscheiden.'
            );
        }

        return $bytes;
    }

    private static function assertLength(#[\SensitiveParameter] string $key, string $name): void
    {
        if (strlen($key) < self::MIN_LENGTH) {
            throw new RuntimeException($name.' ist zu kurz (mindestens '.self::MIN_LENGTH.' Zeichen).');
        }
    }
}
