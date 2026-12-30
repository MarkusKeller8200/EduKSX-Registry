<?php

namespace App\Standards;

use App\Support\AppVersion;
use InvalidArgumentException;
use JsonException;

/**
 * Datei mit Standardwerten (#963): ein einziges JSON, damit es nichts zu entpacken gibt (keine Pfade, keine ZIP-Bombe). Die Prüfsumme
 * erkennt eine beschädigte oder von Hand veränderte Datei; sie belegt nicht, von wem die Datei stammt (Auflage 2360).
 *
 * @phpstan-type FileItem array<string, mixed>
 */
final class StandardFile
{
    public const FORMAT = 'eduksx-registry-standardwerte';

    public const SCHEMA = 1;

    /** Bytes; der Server nimmt insgesamt 12 MB an (post_max_size), dazu kommen die Zeichen, die JSON maskiert */
    public const MAX_BYTES = 8 * 1024 * 1024;

    private const MAX_ITEMS = 500;

    private const FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @param  array<string, FileItem>  $items  nach ID
     *
     * @throws InvalidArgumentException
     */
    public static function encode(array $items): string
    {
        $file = json_encode([
            'format' => self::FORMAT, 'schema' => self::SCHEMA, 'version' => AppVersion::release(), 'created_on' => now()->toDateString(),
            'sha256' => self::checksum($items), 'items' => $items,
        ], self::FLAGS | JSON_PRETTY_PRINT);
        if (strlen($file) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Die Datei wäre grösser als '.intdiv(self::MAX_BYTES, 1024 * 1024).' MB. Wählen Sie weniger Formulare oder Bilder.');
        }

        return $file;
    }

    /**
     * @return array{version: string, created_on: string, sha256: string, items: array<string, FileItem>}
     *
     * @throws InvalidArgumentException Meldung für die Oberfläche
     */
    public static function decode(string $content): array
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Die Datei ist grösser als '.intdiv(self::MAX_BYTES, 1024 * 1024).' MB.');
        }
        try {
            $file = json_decode($content, true, 12, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('Das ist keine Datei mit Standardwerten aus EduKSX-Registry.');
        }
        if (! is_array($file) || ($file['format'] ?? null) !== self::FORMAT) {
            throw new InvalidArgumentException('Das ist keine Datei mit Standardwerten aus EduKSX-Registry.');
        }
        if (($file['schema'] ?? null) !== self::SCHEMA) {
            throw new InvalidArgumentException('Die Datei stammt aus einer anderen Version von EduKSX-Registry. Aktualisieren Sie diese Installation oder erstellen Sie die Datei neu.');
        }
        $items = $file['items'] ?? null;
        if (! is_array($items) || $items === [] || count($items) > self::MAX_ITEMS || array_any($items, fn (mixed $item): bool => ! is_array($item))) {
            throw new InvalidArgumentException('Die Datei enthält keine lesbaren Einträge.');
        }
        try {
            $checksum = self::checksum($items);
        } catch (JsonException) {
            // z. B. eine unendliche Zahl
            throw new InvalidArgumentException('Die Datei enthält keine lesbaren Einträge.');
        }
        if (! is_string($file['sha256'] ?? null) || ! hash_equals($checksum, $file['sha256'])) {
            throw new InvalidArgumentException('Die Datei ist beschädigt oder wurde verändert. Erstellen Sie sie neu.');
        }
        $text = fn (string $key, string $pattern): string => is_string($file[$key] ?? null) && preg_match($pattern, $file[$key]) === 1 ? $file[$key] : '';

        return [
            'version' => $text('version', '/^[0-9A-Za-z.+-]{1,40}$/'), 'created_on' => $text('created_on', '/^\d{4}-\d{2}-\d{2}$/'),
            'sha256' => $file['sha256'], 'items' => array_combine(array_map(strval(...), array_keys($items)), array_values($items)),
        ];
    }

    /** @param  array<array-key, mixed>  $items */
    private static function checksum(array $items): string
    {
        // einmal hin und zurück: beim Ausgeben gleich gelesen wie später beim Einlesen
        return hash('sha256', json_encode(json_decode(json_encode($items, self::FLAGS), true, flags: JSON_THROW_ON_ERROR), self::FLAGS));
    }
}
