<?php

namespace App\Signature;

use InvalidArgumentException;

/**
 * Unterschriftsbild der Unterschrift vor Ort (#201, Auflage 606): nimmt nur PNG an und kodiert es neu – ohne GD oder
 * Imagick (PHP mit zlib genügt, wie für das Logo des Formulars, Auflage 95).
 *
 * - Prüft Signatur, Grösse (MAX_BYTES), Prüfsummen der Blöcke, Kopf (8 Bit, Graustufen/RGB mit oder ohne Alpha, ohne
 *   Interlacing) und Abmessungen (MIN_/MAX_); entpackt höchstens die erwartete Datenmenge (kein «Zip-Bombe»).
 * - Rechnet in Graustufen auf weissem Grund um (Transparenz entfällt), schneidet auf die Striche zu (mit Rand) und
 *   schreibt ein neues PNG nur mit IHDR, IDAT und IEND: keine Metadaten (tEXt, eXIf, Zeitstempel …), keine
 *   Schreibdynamik oder Druckpunkte (das PNG enthält nur Pixel).
 * - Ein Bild ohne Striche gilt als leer.
 *
 * Das Ergebnis ist ein Graustufen-PNG ohne Transparenz und ohne Interlacing; TCPDF bettet es ohne GD und ohne
 * temporäre Dateien ein.
 */
final class SignatureImage
{
    public const MAX_BYTES = 200 * 1024;

    public const MAX_WIDTH = 1600;

    public const MAX_HEIGHT = 800;

    public const MIN_WIDTH = 100;

    public const MIN_HEIGHT = 40;

    /** Mindestanzahl dunkler Pixel (sonst leer) */
    public const MIN_INK = 30;

    /** Rand um die Striche beim Zuschneiden in Pixeln */
    private const MARGIN = 6;

    private const SIGNATURE = "\x89PNG\r\n\x1a\n";

    /** Bytes je Pixel nach Farbtyp (Bit-Tiefe 8) */
    private const CHANNELS = [0 => 1, 2 => 3, 4 => 2, 6 => 4];

    /**
     * Prüfen und neu kodieren.
     *
     * @return array{png: string, width: int, height: int}
     *
     * @throws InvalidArgumentException mit Meldung für die Oberfläche
     */
    public static function normalize(string $bytes): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Das Unterschriftsbild ist leer oder zu gross.');
        }
        if (! str_starts_with($bytes, self::SIGNATURE)) {
            throw new InvalidArgumentException('Das Unterschriftsbild ist kein PNG.');
        }
        [$width, $height, $colorType, $data] = self::read($bytes);
        $gray = self::grayscale($width, $height, $colorType, $data);
        [$left, $top, $right, $bottom, $ink] = self::bounds($width, $height, $gray);
        if ($ink < self::MIN_INK) {
            throw new InvalidArgumentException('Das Unterschriftsfeld ist leer. Bitte unterschreiben.');
        }
        $left = max(0, $left - self::MARGIN);
        $top = max(0, $top - self::MARGIN);
        $right = min($width - 1, $right + self::MARGIN);
        $bottom = min($height - 1, $bottom + self::MARGIN);
        $w = $right - $left + 1;
        $h = $bottom - $top + 1;
        $raw = '';
        for ($y = $top; $y <= $bottom; $y++) {
            $raw .= "\0".substr($gray, $y * $width + $left, $w);
        }

        return ['png' => self::encode($w, $h, $raw), 'width' => $w, 'height' => $h];
    }

    /**
     * Blöcke lesen und Bilddaten entpacken.
     *
     * @return array{0: int, 1: int, 2: int, 3: string} Breite, Höhe, Farbtyp, entfilterte Rohdaten
     */
    private static function read(string $bytes): array
    {
        $offset = strlen(self::SIGNATURE);
        $length = strlen($bytes);
        $header = null;
        $idat = '';
        $ended = false;
        while ($offset + 12 <= $length) {
            /** @var array{1: int} $size */
            $size = unpack('N', substr($bytes, $offset, 4));
            $chunkLength = $size[1];
            $type = substr($bytes, $offset + 4, 4);
            if ($chunkLength > $length - $offset - 12) {
                throw new InvalidArgumentException('Das Unterschriftsbild ist beschädigt.');
            }
            $chunk = substr($bytes, $offset + 8, $chunkLength);
            /** @var array{1: int} $crc */
            $crc = unpack('N', substr($bytes, $offset + 8 + $chunkLength, 4));
            if ((crc32($type.$chunk) & 0xFFFFFFFF) !== $crc[1]) {
                throw new InvalidArgumentException('Das Unterschriftsbild ist beschädigt.');
            }
            $offset += 12 + $chunkLength;
            if ($header === null && $type !== 'IHDR') {
                throw new InvalidArgumentException('Das Unterschriftsbild ist beschädigt.');
            }
            if ($type === 'IHDR') {
                $header = $chunk;
            } elseif ($type === 'IDAT') {
                $idat .= $chunk;
            } elseif ($type === 'IEND') {
                $ended = true;
                break;
            } elseif (ctype_upper($type[0])) {
                // unbekannter kritischer Block (z. B. PLTE): nicht unterstützt
                throw new InvalidArgumentException('Dieses PNG-Format wird nicht unterstützt.');
            }
            // übrige Hilfsblöcke (Metadaten) werden verworfen
        }
        if ($header === null || strlen($header) !== 13 || ! $ended || $idat === '') {
            throw new InvalidArgumentException('Das Unterschriftsbild ist beschädigt.');
        }
        /** @var array{width: int, height: int, depth: int, color: int, compression: int, filter: int, interlace: int} $ihdr */
        $ihdr = unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', $header);
        if ($ihdr['depth'] !== 8 || ! isset(self::CHANNELS[$ihdr['color']]) || $ihdr['compression'] !== 0 || $ihdr['filter'] !== 0 || $ihdr['interlace'] !== 0) {
            throw new InvalidArgumentException('Dieses PNG-Format wird nicht unterstützt.');
        }
        $width = $ihdr['width'];
        $height = $ihdr['height'];
        if ($width < self::MIN_WIDTH || $height < self::MIN_HEIGHT || $width > self::MAX_WIDTH || $height > self::MAX_HEIGHT) {
            throw new InvalidArgumentException('Das Unterschriftsbild hat unzulässige Abmessungen.');
        }
        $bpp = self::CHANNELS[$ihdr['color']];
        $stride = $width * $bpp;
        $expected = $height * ($stride + 1);
        $inflated = @zlib_decode($idat, $expected + 1);
        if (! is_string($inflated) || strlen($inflated) !== $expected) {
            throw new InvalidArgumentException('Das Unterschriftsbild ist beschädigt.');
        }

        return [$width, $height, $ihdr['color'], self::unfilter($inflated, $height, $stride, $bpp)];
    }

    /** Filter je Zeile rückgängig machen (PNG-Filter 0–4). */
    private static function unfilter(string $data, int $height, int $stride, int $bpp): string
    {
        $out = '';
        $previous = array_fill(0, $stride, 0);
        $position = 0;
        for ($y = 0; $y < $height; $y++) {
            $filter = ord($data[$position]);
            /** @var list<int> $line */
            $line = array_values((array) unpack('C*', substr($data, $position + 1, $stride)));
            $position += $stride + 1;
            if ($filter > 4) {
                throw new InvalidArgumentException('Das Unterschriftsbild ist beschädigt.');
            }
            for ($x = 0; $x < $stride; $x++) {
                $a = $x >= $bpp ? $line[$x - $bpp] : 0;
                $b = $previous[$x];
                $c = $x >= $bpp ? $previous[$x - $bpp] : 0;
                $line[$x] = ($line[$x] + match ($filter) {
                    1 => $a,
                    2 => $b,
                    3 => intdiv($a + $b, 2),
                    4 => self::paeth($a, $b, $c),
                    default => 0,
                }) & 0xFF;
            }
            $out .= pack('C*', ...$line);
            $previous = $line;
        }

        return $out;
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);

        return $pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c);
    }

    /** Graustufen auf weissem Grund, ein Byte je Pixel. */
    private static function grayscale(int $width, int $height, int $colorType, string $data): string
    {
        $bpp = self::CHANNELS[$colorType];
        $count = $width * $height;
        $out = str_repeat("\xFF", $count);
        for ($i = 0, $p = 0; $i < $count; $i++, $p += $bpp) {
            $gray = match ($colorType) {
                0, 4 => ord($data[$p]),
                default => intdiv(ord($data[$p]) * 299 + ord($data[$p + 1]) * 587 + ord($data[$p + 2]) * 114, 1000),
            };
            $alpha = match ($colorType) {
                4 => ord($data[$p + 1]),
                6 => ord($data[$p + 3]),
                default => 255,
            };
            $out[$i] = chr(255 - intdiv((255 - $gray) * $alpha, 255));
        }

        return $out;
    }

    /**
     * Umrandung der dunklen Pixel und deren Anzahl.
     *
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int} links, oben, rechts, unten, Anzahl
     */
    private static function bounds(int $width, int $height, string $gray): array
    {
        $left = $width;
        $top = $height;
        $right = -1;
        $bottom = -1;
        $ink = 0;
        for ($y = 0; $y < $height; $y++) {
            $row = substr($gray, $y * $width, $width);
            if (strspn($row, self::lightBytes()) === $width) {
                continue;
            }
            for ($x = 0; $x < $width; $x++) {
                if (ord($row[$x]) < 160) {
                    $ink++;
                    $left = min($left, $x);
                    $right = max($right, $x);
                    $top = min($top, $y);
                    $bottom = max($bottom, $y);
                }
            }
        }

        return [$left, $top, $right, $bottom, $ink];
    }

    /** Bytes 160–255 (helle Pixel) für strspn. */
    private static function lightBytes(): string
    {
        static $bytes = null;

        return $bytes ??= implode('', array_map('chr', range(160, 255)));
    }

    /** Neues Graustufen-PNG (8 Bit, ohne Alpha, ohne Interlacing, nur IHDR/IDAT/IEND). */
    private static function encode(int $width, int $height, string $raw): string
    {
        $ihdr = pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0);

        return self::SIGNATURE.self::chunk('IHDR', $ihdr).self::chunk('IDAT', (string) gzcompress($raw, 9)).self::chunk('IEND', '');
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data) & 0xFFFFFFFF);
    }

    /** Zum Testen: Graustufen-Rohdaten (ein Byte je Pixel) als PNG. */
    public static function encodeGray(int $width, int $height, string $pixels): string
    {
        $raw = '';
        for ($y = 0; $y < $height; $y++) {
            $raw .= "\0".substr($pixels, $y * $width, $width);
        }

        return self::encode($width, $height, $raw);
    }
}
