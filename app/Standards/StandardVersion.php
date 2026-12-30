<?php

namespace App\Standards;

use App\Transition\Form\Templates\StandardForms;
use EduKSX\Core\Settings\Settings;
use RuntimeException;

/**
 * Fassung des Standards, den dieses Image mitliefert (#969): Tag und laufende Nummer, z. B. 2026123001. Sie steigt mit jeder Änderung
 * an einem Standardwert (Test, `registry:standard-fassung`); so löst ein Update eine ältere Eildatei von selbst ab.
 */
final class StandardVersion
{
    public static function current(): int
    {
        return self::read()['version'];
    }

    public static function checksum(): string
    {
        return self::read()['sha256'];
    }

    /** Prüfsumme über alle mitgelieferten Werte und Formulare, ohne eine Eildatei */
    public static function computed(): string
    {
        return app(StandardPackages::class)->shipped(function (): string {
            $settings = app(Settings::class);
            $values = [];
            foreach (StandardCatalog::keys() as $key) {
                $values[$key] = $settings->definition($key)->defaultValue();
            }
            ksort($values);
            $forms = [];
            foreach (StandardForms::DOCUMENTS as $document) {
                $latest = StandardForms::latest($document);
                $forms[$document] = $latest === null ? null : StandardForms::edition($document, $latest)['sha256'];
            }

            return StandardSettings::hash([$values, $forms]);
        });
    }

    /** Nächste Fassung, nie kleiner als die heutige */
    public static function next(): int
    {
        return max((int) (now()->format('Ymd').'01'), self::current() + 1);
    }

    public static function valid(mixed $version): bool
    {
        return is_int($version) && preg_match('/^20\d{2}(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])\d{2}$/', (string) $version) === 1;
    }

    /** Für die Oberfläche, z. B. «30.12.2026, Nr. 1» */
    public static function label(int $version): string
    {
        $text = (string) $version;

        return substr($text, 6, 2).'.'.substr($text, 4, 2).'.'.substr($text, 0, 4).', Nr. '.(int) substr($text, 8);
    }

    public static function file(): string
    {
        return resource_path('standard.json');
    }

    /** @return array{version: int, sha256: string} */
    private static function read(): array
    {
        $file = json_decode((string) file_get_contents(self::file()), true);
        if (! is_array($file) || ! self::valid($file['version'] ?? null) || ! is_string($file['sha256'] ?? null)) {
            throw new RuntimeException('resources/standard.json fehlt oder ist beschädigt.');
        }

        return ['version' => $file['version'], 'sha256' => $file['sha256']];
    }
}
