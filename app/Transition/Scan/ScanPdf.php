<?php

namespace App\Transition\Scan;

use InvalidArgumentException;

/**
 * PDF aus den Seiten eines Scans (#231, Auflagen 776, 778): Der Browser liefert je Seite ein JPEG (aus dem Scan
 * gerendert); der Server prüft jedes Bild (JPEG, 8 Bit, Graustufen oder RGB, Mass, Grösse) und setzt es unverändert als
 * Bild (DCTDecode) auf eine A4-Seite. Das PDF enthält nur Bilder: keine Skripte, Formulare, Links oder Texte aus der
 * hochgeladenen Datei. Keine Abhängigkeit, ohne Metadaten.
 */
final class ScanPdf
{
    public const MAX_PAGES = 20;

    public const MAX_PAGE_BYTES = 2 * 1024 * 1024;

    public const MIN_SIDE = 200;

    public const MAX_SIDE = 6000;

    /** A4 in Punkt */
    private const A4 = [595.28, 841.89];

    /**
     * Bild prüfen; gibt [Breite, Höhe, Farbraum] zurück.
     *
     * @return array{int, int, string}
     *
     * @throws InvalidArgumentException
     */
    public static function inspect(string $jpeg): array
    {
        if ($jpeg === '' || strlen($jpeg) > self::MAX_PAGE_BYTES) {
            throw new InvalidArgumentException('Seite leer oder zu gross.');
        }
        $info = @getimagesizefromstring($jpeg);
        if ($info === false || $info[2] !== IMAGETYPE_JPEG || ($info['bits'] ?? 8) !== 8) {
            throw new InvalidArgumentException('Seite ist kein JPEG.');
        }
        [$width, $height] = $info;
        if (min($width, $height) < self::MIN_SIDE || max($width, $height) > self::MAX_SIDE) {
            throw new InvalidArgumentException('Seite hat ein ungültiges Mass.');
        }
        $space = match ($info['channels'] ?? 3) {
            1 => '/DeviceGray',
            3 => '/DeviceRGB',
            default => throw new InvalidArgumentException('Farbraum der Seite wird nicht unterstützt.'),
        };

        return [$width, $height, $space];
    }

    /**
     * @param  list<string>  $pages  JPEG je Seite
     *
     * @throws InvalidArgumentException
     */
    public static function fromJpegs(array $pages): string
    {
        if ($pages === [] || count($pages) > self::MAX_PAGES) {
            throw new InvalidArgumentException('Ungültige Anzahl Seiten.');
        }
        $objects = [];
        $kids = [];
        // 1 Katalog, 2 Seitenbaum, danach je Seite: Seite, Inhalt, Bild
        foreach ($pages as $i => $jpeg) {
            [$width, $height, $space] = self::inspect($jpeg);
            [$pageW, $pageH] = $width > $height ? [self::A4[1], self::A4[0]] : self::A4;
            $scale = min($pageW / $width, $pageH / $height);
            $w = round($width * $scale, 2);
            $h = round($height * $scale, 2);
            $x = round(($pageW - $w) / 2, 2);
            $y = round(($pageH - $h) / 2, 2);
            $page = 3 + $i * 3;
            $kids[] = "{$page} 0 R";
            $content = sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Im0 Do Q', $w, $h, $x, $y);
            $objects[$page] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /XObject << /Im0 %d 0 R >> >> /Contents %d 0 R >>', $pageW, $pageH, $page + 2, $page + 1);
            $objects[$page + 1] = '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream";
            $objects[$page + 2] = sprintf('<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace %s /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>', $width, $height, $space, strlen($jpeg))
                ."\nstream\n".$jpeg."\nendstream";
        }
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
