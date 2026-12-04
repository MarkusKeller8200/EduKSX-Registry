<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * Verschlüsselung der Rückseite «Sonderpädagogische Massnahmen» (K4, U14, Auflage 34) mit einem eigenen Schlüssel,
 * getrennt vom App-Schlüssel: REGISTRY_SPECIAL_NEEDS_KEY (base64:…, 32 Byte, AES-256-CBC). Auch Ja/Nein-Angaben
 * werden verschlüsselt gespeichert (keine Klartext-Flags): Cast `SpecialNeedsEncrypted::class.':bool'`.
 *
 * @implements CastsAttributes<string|bool|null, string|bool|null>
 */
final class SpecialNeedsEncrypted implements CastsAttributes
{
    private static ?Encrypter $encrypter = null;

    private static ?string $loadedKey = null;

    public function __construct(private readonly string $type = 'string') {}

    /** @param  array<string, mixed>  $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): string|bool|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        $plain = self::encrypter()->decryptString((string) $value);

        return $this->type === 'bool' ? $plain === '1' : $plain;
    }

    /** @param  array<string, mixed>  $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $plain = $this->type === 'bool' ? (filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0') : (string) $value;

        return self::encrypter()->encryptString($plain);
    }

    public static function encrypter(): Encrypter
    {
        $configured = (string) config('registry.special_needs_key', '');
        if ($configured === '') {
            throw new RuntimeException('REGISTRY_SPECIAL_NEEDS_KEY fehlt: Rückseite (Sonderpädagogische Massnahmen) nicht verfügbar.');
        }
        if (self::$encrypter === null || self::$loadedKey !== $configured) {
            $key = str_starts_with($configured, 'base64:') ? base64_decode(substr($configured, 7), true) : $configured;
            if (! is_string($key) || ! Encrypter::supported($key, 'AES-256-CBC')) {
                throw new RuntimeException('REGISTRY_SPECIAL_NEEDS_KEY ist ungültig (32 Byte, base64:…).');
            }
            if ($key === Crypt::getKey()) {
                throw new RuntimeException('REGISTRY_SPECIAL_NEEDS_KEY muss sich vom APP_KEY unterscheiden.');
            }
            self::$encrypter = new Encrypter($key, 'AES-256-CBC');
            self::$loadedKey = $configured;
        }

        return self::$encrypter;
    }
}
