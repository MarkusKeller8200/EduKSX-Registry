<?php

namespace App\Support;

/**
 * Hilfen zum Vergleich von Schlüsseln (#340): Schlüssel stehen als «base64:…» oder als Zeichenfolge in der Umgebung.
 * Verglichen wird immer über die Bytes, damit dieselben 32 Byte nicht in zwei Schreibweisen durchgehen.
 */
final class KeyMaterial
{
    /** Bytes eines Schlüssels; null, wenn «base64:…» nicht gültig ist. */
    public static function bytes(#[\SensitiveParameter] string $value): ?string
    {
        if (! str_starts_with($value, 'base64:')) {
            return $value;
        }
        $bytes = base64_decode(substr($value, 7), true);

        return is_string($bytes) && $bytes !== '' ? $bytes : null;
    }

    /**
     * Bytes von APP_KEY und APP_PREVIOUS_KEYS.
     *
     * @return list<string>
     */
    public static function appKeys(): array
    {
        return self::all([(string) config('app.key', ''), ...(array) config('app.previous_keys', [])]);
    }

    /**
     * Bytes der genannten Schlüssel, leere und ungültige ausgelassen.
     *
     * @param  array<int, mixed>  $values
     * @return list<string>
     */
    public static function all(#[\SensitiveParameter] array $values): array
    {
        $keys = [];
        foreach ($values as $value) {
            $bytes = is_string($value) && $value !== '' ? self::bytes($value) : null;
            if ($bytes !== null) {
                $keys[] = $bytes;
            }
        }

        return $keys;
    }
}
