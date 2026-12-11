<?php

namespace App\Transition\Parents\Access;

/**
 * Tokens des Elternzugangs (#224, Muster App\Transition\Access\AccessToken): 256 Bit Zufall, gespeichert wird nur der
 * SHA-256-Hash. Präfix `registry_par_` für den Zugangslink, `registry_pec_` für die Bestätigung der Adresse. Das Token
 * steht nur im URL-Fragment (`/eltern#t=…`, `/eltern/adresse#t=…`) und erreicht so keine Server- oder Proxy-Logs; die
 * Seite übergibt es per POST und entfernt es aus der Adresse (Auflage 734).
 */
final class ParentAccessToken
{
    public const LINK = 'registry_par_';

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
