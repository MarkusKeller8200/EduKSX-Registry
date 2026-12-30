<?php

namespace App\Standards;

use App\Support\AppVersion;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use SensitiveParameter;

/**
 * Eildatei mit Signatur (#969, Ed25519). Signiert ist das Verzeichnis als Text: Fassung, Schlüssel und Prüfsumme je Eintrag. Ohne gültige
 * Signatur liest niemand den Inhalt. Die öffentlichen Schlüssel liegen im Image (`resources/standard-keys.json`); der private nie im
 * Repository, im Image oder in einer Instanz (Auflage 2362). Ein entfernter Schlüssel ist gesperrt, auch für eine schon eingespielte Datei.
 *
 * @phpstan-type Manifest array{version: int, created_on: string, release: string, items: array<string, string>}
 * @phpstan-type Package array{manifest: Manifest, signed: string, key: string, signature: string, items: array<string, string>}
 */
final class PackageFile
{
    public const FORMAT = 'eduksx-registry-eildatei';

    private const SCHEMA = 1;

    /** Trennt diese Signatur von jeder anderen Verwendung des Schlüssels */
    private const CONTEXT = "eduksx-registry-eildatei-1\n";

    private const MAX_ITEMS = 500;

    private const FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    private const NOT_A_FILE = 'Das ist keine Eildatei von EduKSX.';

    public const NOT_SIGNED = 'Die Signatur ist ungültig. Die Datei stammt nicht von EduKSX oder wurde verändert.';

    /**
     * @param  array<string, array<string, mixed>>  $items  nach ID
     * @param  non-empty-string  $secret
     */
    public static function encode(array $items, int $version, string $key, #[SensitiveParameter] string $secret): string
    {
        $contents = array_map(fn (array $item): string => json_encode($item, self::FLAGS | JSON_PRESERVE_ZERO_FRACTION), $items);
        $manifest = json_encode([
            'schema' => self::SCHEMA, 'version' => $version, 'created_on' => now()->toDateString(), 'release' => AppVersion::release(), 'key' => $key,
            'items' => array_map(fn (string $content): string => hash('sha256', $content), $contents),
        ], self::FLAGS);
        $file = json_encode([
            'format' => self::FORMAT, 'key' => $key, 'signature' => base64_encode(sodium_crypto_sign_detached(self::CONTEXT.$manifest, $secret)),
            'manifest' => $manifest, 'items' => $contents,
        ], self::FLAGS | JSON_PRETTY_PRINT);
        if (strlen($file) > StandardFile::MAX_BYTES) {
            throw new RuntimeException('Die Datei wäre grösser als '.intdiv(StandardFile::MAX_BYTES, 1024 * 1024).' MB.');
        }

        return $file;
    }

    /**
     * @return Package
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function decode(string $content): array
    {
        if (strlen($content) > StandardFile::MAX_BYTES) {
            throw new InvalidArgumentException('Die Datei ist grösser als '.intdiv(StandardFile::MAX_BYTES, 1024 * 1024).' MB.');
        }
        try {
            // nur die Hülle aus Texten; das Verzeichnis und die Einträge bleiben bis nach der Signatur ungelesen
            $file = json_decode($content, true, 3, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // die Datei aus #963 ist tiefer verschachtelt
            throw new InvalidArgumentException(str_contains($content, '"'.StandardFile::FORMAT.'"') ? 'Das ist eine Datei aus einer Installation, keine Eildatei von EduKSX. Lesen Sie sie unter «Datei einlesen» ein.' : self::NOT_A_FILE);
        }
        if (! is_array($file) || ($file['format'] ?? null) !== self::FORMAT) {
            throw new InvalidArgumentException(self::NOT_A_FILE);
        }
        [$key, $signature, $manifest, $items] = [$file['key'] ?? null, $file['signature'] ?? null, $file['manifest'] ?? null, $file['items'] ?? null];
        if (! is_string($key) || ! is_string($signature) || ! is_string($manifest) || ! is_array($items)) {
            throw new InvalidArgumentException(self::NOT_A_FILE);
        }
        $read = self::verified($manifest, $signature, $key) ?? throw new InvalidArgumentException(self::NOT_SIGNED);
        if (array_keys($items) != array_keys($read['items']) || array_any($items, fn (mixed $item, int|string $id): bool => ! is_string($item) || ! self::intact($read, (string) $id, $item))) {
            throw new InvalidArgumentException(self::NOT_SIGNED);
        }

        return ['manifest' => $read, 'signed' => $manifest, 'key' => $key, 'signature' => $signature, 'items' => $items];
    }

    /**
     * Verzeichnis lesen, wenn ein geltender Schlüssel es signiert hat; sonst null.
     *
     * @return Manifest|null
     */
    public static function verified(string $manifest, string $signature, string $key): ?array
    {
        $public = self::keys()[$key] ?? null;
        $bytes = base64_decode($signature, true);
        if ($public === null || $bytes === false || strlen($bytes) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($bytes, self::CONTEXT.$manifest, $public)) {
            return null;
        }
        $read = json_decode($manifest, true, 4);
        if (! is_array($read) || ($read['schema'] ?? null) !== self::SCHEMA || ($read['key'] ?? null) !== $key || ! StandardVersion::valid($read['version'] ?? null)
            || ! is_array($read['items'] ?? null) || $read['items'] === [] || count($read['items']) > self::MAX_ITEMS || array_any($read['items'], fn (mixed $hash): bool => ! is_string($hash))) {
            return null;
        }

        return ['version' => $read['version'], 'created_on' => (string) ($read['created_on'] ?? ''), 'release' => (string) ($read['release'] ?? ''), 'items' => $read['items']];
    }

    /** @param  Manifest  $manifest */
    public static function intact(array $manifest, string $id, string $content): bool
    {
        return hash_equals($manifest['items'][$id] ?? '', hash('sha256', $content));
    }

    /** @return array<string, non-empty-string> öffentliche Schlüssel nach Bezeichnung */
    public static function keys(): array
    {
        $keys = [];
        foreach ((array) json_decode((string) file_get_contents(self::keyFile()), true) as $id => $key) {
            $bytes = is_string($key) ? base64_decode($key, true) : false;
            if (is_string($bytes) && strlen($bytes) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                $keys[(string) $id] = $bytes;
            }
        }

        return $keys;
    }

    public static function keyFile(): string
    {
        return (string) config('registry.standard_keys_path', resource_path('standard-keys.json'));
    }
}
