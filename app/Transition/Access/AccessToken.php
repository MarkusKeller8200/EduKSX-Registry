<?php

namespace App\Transition\Access;

/**
 * Token des persönlichen Links (Konzept §3): 256 Bit Zufall, Präfix `registry_inv_`, gespeichert wird nur der
 * SHA-256-Hash. Das Token steht im URL-Fragment (`/uebertritt#t=…`) und erreicht so keine Server- oder Proxy-Logs.
 */
final class AccessToken
{
    public const PREFIX = 'registry_inv_';

    /** @return array{token: string, hash: string} */
    public static function generate(): array
    {
        $token = self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return ['token' => $token, 'hash' => self::hash($token)];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function looksValid(string $token): bool
    {
        return preg_match('/^'.self::PREFIX.'[A-Za-z0-9_-]{43}$/', $token) === 1;
    }
}
