<?php

namespace App\Casts;

use App\Support\KeyMaterial;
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
        // Vorgänger-Schlüssel (#340): nur zum Lesen, bis registry:schluessel-wechseln alles neu geschrieben hat
        $previous = array_values(array_filter((array) config('registry.special_needs_previous_keys', []), 'is_string'));
        $loaded = $configured.'|'.implode(',', $previous);
        if (self::$encrypter === null || self::$loadedKey !== $loaded) {
            $key = str_starts_with($configured, 'base64:') ? base64_decode(substr($configured, 7), true) : $configured;
            if (! is_string($key) || ! Encrypter::supported($key, 'AES-256-CBC')) {
                throw new RuntimeException('REGISTRY_SPECIAL_NEEDS_KEY ist ungültig (32 Byte, base64:…).');
            }
            if ($key === Crypt::getKey()) {
                throw new RuntimeException('REGISTRY_SPECIAL_NEEDS_KEY muss sich vom APP_KEY unterscheiden.');
            }
            // Vorgänger dürfen weder ein APP_KEY (auch kein früherer) noch ein Schlüssel der anderen Verschlüsselung sein
            $foreign = [
                ...KeyMaterial::appKeys(),
                ...KeyMaterial::all([config('registry.special_details_key')]),
                ...KeyMaterial::all((array) config('registry.special_details_previous_keys', [])),
            ];
            $older = [];
            foreach ($previous as $entry) {
                $bytes = KeyMaterial::bytes($entry);
                if ($bytes === null || ! Encrypter::supported($bytes, 'AES-256-CBC')) {
                    throw new RuntimeException('REGISTRY_SPECIAL_NEEDS_PREVIOUS_KEYS enthält einen ungültigen Schlüssel (32 Byte, base64:…).');
                }
                if (in_array($bytes, $foreign, true)) {
                    throw new RuntimeException('REGISTRY_SPECIAL_NEEDS_PREVIOUS_KEYS enthält einen Schlüssel, der schon anderswo verwendet wird.');
                }
                $older[] = $bytes;
            }
            self::$encrypter = (new Encrypter($key, 'AES-256-CBC'))->previousKeys($older);
            self::$loadedKey = $loaded;
        }

        return self::$encrypter;
    }
}
