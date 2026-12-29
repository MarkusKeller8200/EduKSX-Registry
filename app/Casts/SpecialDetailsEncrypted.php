<?php

namespace App\Casts;

use App\Support\KeyMaterial;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * Verschlüsselung der besonderen Angaben aus der Gemeindeliste (K5, #159 Teil B: Konfession, ISR, Beschwerden,
 * Allergien, Medikamente, Bemerkungen, Ernährung) mit einem eigenen Schlüssel, getrennt vom App-Schlüssel und vom
 * K4-Schlüssel: REGISTRY_SPECIAL_DETAILS_KEY (base64:…, 32 Byte, AES-256-CBC). Typ `:array` für Blöcke (JSON),
 * `:values` für den Zwischenstand einer Importzeile (unverändert, auch leere Werte).
 *
 * @implements CastsAttributes<string|array<string, string>|null, string|array<string, string|null>|null>
 */
final class SpecialDetailsEncrypted implements CastsAttributes
{
    private static ?Encrypter $encrypter = null;

    private static ?string $loadedKey = null;

    public function __construct(private readonly string $type = 'string') {}

    /**
     * @param  array<string, mixed>  $attributes
     * @return string|array<string, string>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): string|array|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($this->type === 'values') {
            try {
                $plain = self::encrypter()->decryptString((string) $value);
            } catch (DecryptException) {
                // Zwischenstand von vor #896: höchstens 24 Stunden alt, noch mit dem App-Schlüssel
                $plain = Crypt::decryptString((string) $value);
            }

            return (array) json_decode($plain, true);
        }
        $plain = self::encrypter()->decryptString((string) $value);
        if ($this->type === 'array') {
            $decoded = json_decode($plain, true);

            return is_array($decoded) ? array_map(fn (mixed $v): string => (string) $v, $decoded) : null;
        }

        return $plain;
    }

    /** @param  array<string, mixed>  $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($this->type === 'values') {
            return self::encrypter()->encryptString((string) json_encode($value ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
        if ($this->type === 'array') {
            $items = is_array($value) ? array_filter($value, fn (mixed $v): bool => $v !== null && $v !== '') : [];
            if ($items === []) {
                return null;
            }

            return self::encrypter()->encryptString((string) json_encode($items, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
        if ($value === null || $value === '') {
            return null;
        }

        return self::encrypter()->encryptString(is_scalar($value) ? (string) $value : (string) json_encode($value));
    }

    public static function encrypter(): Encrypter
    {
        $configured = (string) config('registry.special_details_key', '');
        if ($configured === '') {
            throw new RuntimeException('REGISTRY_SPECIAL_DETAILS_KEY fehlt: besondere Angaben der Gemeindeliste nicht verfügbar.');
        }
        // Vorgänger-Schlüssel (#340): nur zum Lesen, bis registry:schluessel-wechseln alles neu geschrieben hat
        $previous = array_values(array_filter((array) config('registry.special_details_previous_keys', []), 'is_string'));
        $loaded = $configured.'|'.implode(',', $previous);
        if (self::$encrypter === null || self::$loadedKey !== $loaded) {
            $key = str_starts_with($configured, 'base64:') ? base64_decode(substr($configured, 7), true) : $configured;
            if (! is_string($key) || ! Encrypter::supported($key, 'AES-256-CBC')) {
                throw new RuntimeException('REGISTRY_SPECIAL_DETAILS_KEY ist ungültig (32 Byte, base64:…).');
            }
            if ($key === Crypt::getKey()) {
                throw new RuntimeException('REGISTRY_SPECIAL_DETAILS_KEY muss sich vom APP_KEY unterscheiden.');
            }
            $needs = (string) config('registry.special_needs_key', '');
            if ($needs !== '' && $configured === $needs) {
                throw new RuntimeException('REGISTRY_SPECIAL_DETAILS_KEY muss sich vom REGISTRY_SPECIAL_NEEDS_KEY unterscheiden.');
            }
            // Vorgänger dürfen weder ein APP_KEY (auch kein früherer) noch ein Schlüssel der anderen Verschlüsselung sein
            $foreign = [
                ...KeyMaterial::appKeys(),
                ...KeyMaterial::all([config('registry.special_needs_key')]),
                ...KeyMaterial::all((array) config('registry.special_needs_previous_keys', [])),
            ];
            $older = [];
            foreach ($previous as $entry) {
                $bytes = KeyMaterial::bytes($entry);
                if ($bytes === null || ! Encrypter::supported($bytes, 'AES-256-CBC')) {
                    throw new RuntimeException('REGISTRY_SPECIAL_DETAILS_PREVIOUS_KEYS enthält einen ungültigen Schlüssel (32 Byte, base64:…).');
                }
                if (in_array($bytes, $foreign, true)) {
                    throw new RuntimeException('REGISTRY_SPECIAL_DETAILS_PREVIOUS_KEYS enthält einen Schlüssel, der schon anderswo verwendet wird.');
                }
                $older[] = $bytes;
            }
            self::$encrypter = (new Encrypter($key, 'AES-256-CBC'))->previousKeys($older);
            self::$loadedKey = $loaded;
        }

        return self::$encrypter;
    }
}
