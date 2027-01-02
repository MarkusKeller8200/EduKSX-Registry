<?php

namespace App\Transition\Parents\Access;

/**
 * Token zur Bestätigung der Adresse (#224): 256 Bit Zufall, gespeichert wird nur der SHA-256-Hash. Den Zugangslink stellt eduksx/core aus
 * (#440). Das Token steht nur im URL-Fragment (`/eltern/adresse#t=…`) und erreicht so keine Server- oder Proxy-Logs; die
 * Seite übergibt es per POST und entfernt es aus der Adresse (Auflage 734).
 */
final class ParentAccessToken
{
    public const CONFIRM = 'registry_pec_';

    /** @return array{token: string, hash: string} */
    public static function generate(string $prefix): array
    {
        $token = $prefix.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return ['token' => $token, 'hash' => self::hash($token)];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function looksValid(string $token, string $prefix): bool
    {
        return preg_match('/^'.preg_quote($prefix, '/').'[A-Za-z0-9_-]{43}$/', $token) === 1;
    }
}
