<?php

namespace App\Standards;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * Privater Schlüssel der Eildatei (#969), nur ausserhalb jeder Instanz: Datei mit Passwort verschlüsselt (Argon2id, XSalsa20-Poly1305).
 */
final class SigningKey
{
    public const MIN_PASSWORD = 14;

    private const FORMAT = 'eduksx-registry-schluessel';

    public static function valid(string $id): bool
    {
        return preg_match('/^[a-z0-9-]{3,40}$/', $id) === 1;
    }

    /** @return array{file: string, public: string} verschlüsselte Datei und öffentlicher Schlüssel (Base64) */
    public static function create(string $id, #[SensitiveParameter] string $password): array
    {
        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        $public = base64_encode(sodium_crypto_sign_publickey($pair));
        [$salt, $nonce] = [random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES), random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES)];
        $key = self::derive($password, $salt);
        $file = json_encode([
            'format' => self::FORMAT, 'key' => $id, 'public' => $public, 'salt' => base64_encode($salt), 'nonce' => base64_encode($nonce),
            'secret' => base64_encode(sodium_crypto_secretbox($secret, $nonce, $key)),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        sodium_memzero($secret);
        sodium_memzero($pair);
        sodium_memzero($key);

        return ['file' => $file, 'public' => $public];
    }

    /**
     * @return array{id: string, secret: non-empty-string}
     *
     * @throws InvalidArgumentException
     */
    public static function open(string $file, #[SensitiveParameter] string $password): array
    {
        $data = json_decode($file, true);
        $bytes = fn (string $field): string => is_array($data) && is_string($data[$field] ?? null) ? (string) base64_decode($data[$field], true) : '';
        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ! is_string($data['key'] ?? null)
            || strlen($bytes('salt')) !== SODIUM_CRYPTO_PWHASH_SALTBYTES || strlen($bytes('nonce')) !== SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new InvalidArgumentException('Das ist keine Schlüsseldatei.');
        }
        $secret = sodium_crypto_secretbox_open($bytes('secret'), $bytes('nonce'), self::derive($password, $bytes('salt')));
        if ($secret === false || $secret === '') {
            throw new InvalidArgumentException('Das Passwort ist falsch oder die Schlüsseldatei beschädigt.');
        }

        return ['id' => $data['key'], 'secret' => $secret];
    }

    private static function derive(#[SensitiveParameter] string $password, string $salt): string
    {
        return sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $password, $salt, SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    }
}
