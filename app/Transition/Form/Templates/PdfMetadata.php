<?php

namespace App\Transition\Form\Templates;

use InvalidArgumentException;

/**
 * Metadaten an und in Bildern eines selbst geschriebenen PDF entfernen (#933, Auflage 2335): XMP, EXIF (Autorin, Ort, Kamera), IPTC und
 * Kommentare. Alles bleibt gleich lang, damit die Querverweise des PDF stimmen.
 */
final class PdfMetadata
{
    private const MESSAGE = 'Ein Bild im PDF lässt sich nicht prüfen. Speichern Sie das PDF noch einmal, am besten direkt aus Word.';

    /** @throws InvalidArgumentException Bild, das sich nicht bereinigen lässt */
    public static function strip(string $pdf): string
    {
        $objects = self::objects($pdf);
        $dicts = [];
        foreach ($objects as $id => $object) {
            $dicts[$id] = self::detach($object['dict']);
            if ($object['stream'] !== null && preg_match('/\/Type\s*\/ObjStm\b/', $dicts[$id]) === 1) {
                throw new InvalidArgumentException(self::MESSAGE);
            }
        }
        $used = self::reachable($dicts, substr($pdf, (int) strrpos($pdf, 'trailer')));
        foreach ($objects as $id => ['start' => $start, 'end' => $end, 'stream' => $stream, 'length' => $length]) {
            if (! isset($used[$id])) {
                // nur noch über Metadaten erreichbar
                $pdf = substr_replace($pdf, str_pad(' null', $end - $start), $start, $end - $start);

                continue;
            }
            $dict = $dicts[$id];
            if ($stream !== null && preg_match('/\/Subtype\s*\/Image\b/', $dict) === 1) {
                [$dict, $data] = self::image($dict, substr($pdf, $stream, $length));
                $pdf = substr_replace($pdf, $data, $stream, $length);
            }
            $pdf = substr_replace($pdf, $dict, $start, strlen($dict));
        }

        return $pdf;
    }

    /** Einträge /Metadata und /PieceInfo mit Leerzeichen überschreiben, ob als Verweis oder direkt. */
    private static function detach(string $dict): string
    {
        return (string) preg_replace_callback('/\/(?:Metadata|PieceInfo)\s*(?:\d+\s+\d+\s+R\b|(<<(?:[^<>()]++|\((?:[^()\\\\]++|\\\\.)*+\)|<[^<>]*+>|(?1))*+>>))/s', fn (array $m): string => str_repeat(' ', strlen($m[0])), $dict);
    }

    /**
     * @param  array<int, string>  $dicts
     * @return array<int, true> Objekte, auf die vom Anfang des Dokuments her etwas verweist
     */
    private static function reachable(array $dicts, string $trailer): array
    {
        $used = [];
        $queue = [$trailer];
        while ($queue !== []) {
            preg_match_all('/\b(\d+)\s+\d+\s+R\b/', array_pop($queue), $refs);
            foreach ($refs[1] as $ref) {
                $id = (int) $ref;
                if (! isset($used[$id]) && isset($dicts[$id])) {
                    $used[$id] = true;
                    $queue[] = $dicts[$id];
                }
            }
        }

        return $used;
    }

    /**
     * Objekte der Reihe nach; Datenströme werden übersprungen, ihr Inhalt kann wie ein Objekt aussehen.
     *
     * @return array<int, array{start: int, end: int, dict: string, stream: int|null, length: int}>
     */
    private static function objects(string $pdf): array
    {
        $objects = [];
        $at = 0;
        while (preg_match('/\b(\d+) \d+ obj\b/', $pdf, $m, PREG_OFFSET_CAPTURE, $at) === 1) {
            $start = $m[0][1] + strlen($m[0][0]);
            $end = strpos($pdf, 'endobj', $start);
            if ($end === false) {
                break;
            }
            $stream = null;
            $length = 0;
            $head = substr($pdf, $start, $end - $start);
            if (preg_match('/>>\s*stream\r?\n/', $head, $s, PREG_OFFSET_CAPTURE) === 1) {
                $dict = substr($head, 0, $s[0][1] + 2);
                $stream = $start + $s[0][1] + strlen($s[0][0]);
                if (preg_match('/\/Length (\d+)(?! \d+ R)/', $dict, $l) !== 1 || ($end = strpos($pdf, 'endobj', $stream + (int) $l[1])) === false) {
                    throw new InvalidArgumentException(self::MESSAGE);
                }
                $length = (int) $l[1];
            } else {
                $dict = $head;
            }
            $objects[(int) $m[1][0]] = ['start' => $start, 'end' => $end, 'dict' => $dict, 'stream' => $stream, 'length' => $length];
            $at = $end;
        }

        return $objects;
    }

    /** @return array{0: string, 1: string} Verzeichnis und Daten, beide gleich lang wie vorher */
    private static function image(string $dict, string $data): array
    {
        if (preg_match('/\/Filter\s*(\[(?:\s*\/\w+)*\s*\]|\/\w+)/', $dict, $filter) !== 1) {
            // steht der Filter anderswo, lässt sich das Bild nicht beurteilen
            return str_contains($dict, '/Filter') ? throw new InvalidArgumentException(self::MESSAGE) : [$dict, $data];
        }
        preg_match_all('/\/(\w+)/', $filter[1], $names);
        $names = $names[1];
        $last = array_pop($names);
        if ($last === 'JPXDecode' && $names === []) {
            return [$dict, self::jpeg2000($data)];
        }
        if ($last !== 'DCTDecode') {
            return in_array('DCTDecode', $names, true) || $last === 'JPXDecode' ? throw new InvalidArgumentException(self::MESSAGE) : [$dict, $data];
        }
        if ($names === []) {
            return [$dict, self::jpeg($data)];
        }
        $raw = $data;
        foreach ($names as $name) {
            $raw = match ($name) {
                'FlateDecode' => @gzuncompress($raw, FormBackground::MAX_BYTES * 4),
                'ASCII85Decode' => self::ascii85($raw),
                'ASCIIHexDecode' => hex2bin((string) preg_replace('/[^0-9a-f]/i', '', $raw)),
                default => false,
            };
            if ($raw === false) {
                throw new InvalidArgumentException(self::MESSAGE);
            }
        }
        $raw = self::jpeg($raw);
        $plain = '/Filter /DCTDecode';
        if (strlen($raw) > strlen($data)) {
            // gepackt war es kürzer: wieder packen, die geleerten Teile machen es kleiner
            $raw = (string) gzcompress($raw, 9);
            $plain = '/Filter [/FlateDecode /DCTDecode]';
        }
        if (strlen($raw) > strlen($data) || strlen($plain) > strlen($filter[0])) {
            throw new InvalidArgumentException(self::MESSAGE);
        }

        return [str_replace($filter[0], str_pad($plain, strlen($filter[0])), $dict), str_pad($raw, strlen($data), "\0")];
    }

    /**
     * Segmente APP1 (EXIF, XMP), APP3 bis APP13 (IPTC) und Kommentare leeren, ebenso alles nach dem Bildende (angehängte Vorschaubilder).
     * Farbprofil (APP2) und Farbraum (APP14) bleiben.
     */
    private static function jpeg(string $data): string
    {
        if (! str_starts_with($data, "\xFF\xD8")) {
            throw new InvalidArgumentException(self::MESSAGE);
        }
        $at = 2;
        $size = strlen($data);
        while (($at = strpos($data, "\xFF", $at)) !== false && $at + 1 < $size) {
            $marker = ord($data[$at + 1]);
            if ($marker === 0xFF) {
                $at++;   // Füllbyte

                continue;
            }
            if ($marker === 0x00 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) {
                $at += 2;   // Bilddaten und Marken ohne Länge

                continue;
            }
            if ($marker === 0xD9) {
                return substr($data, 0, $at + 2).str_repeat("\0", $size - $at - 2);
            }
            $length = $at + 3 < $size ? (ord($data[$at + 2]) << 8) + ord($data[$at + 3]) : 0;
            if ($length < 2 || $at + 2 + $length > $size) {
                throw new InvalidArgumentException(self::MESSAGE);
            }
            if ($marker === 0xE1 || ($marker >= 0xE3 && $marker <= 0xED) || $marker === 0xEF || $marker === 0xFE) {
                $data = substr_replace($data, str_repeat("\0", $length - 2), $at + 4, $length - 2);
            }
            $at += 2 + $length;
        }

        return $data;
    }

    private static function jpeg2000(string $data): string
    {
        $at = 0;
        while ($at + 8 <= strlen($data) && ! str_starts_with($data, "\xFF\x4F")) {
            $length = unpack('N', substr($data, $at, 4))[1] ?? 0;
            $type = substr($data, $at + 4, 4);
            if ($length === 0 || $type === 'jp2c') {
                break;
            }
            if ($length < 8 || $at + $length > strlen($data)) {
                throw new InvalidArgumentException(self::MESSAGE);
            }
            if ($type === 'xml ' || $type === 'uuid') {
                $data = substr_replace($data, 'free'.str_repeat("\0", $length - 8), $at + 4, $length - 4);
            }
            $at += $length;
        }

        return $data;
    }

    private static function ascii85(string $data): string|false
    {
        $data = (string) preg_replace('/\s+|~>.*$/s', '', $data);
        $out = '';
        for ($i = 0; $i < strlen($data);) {
            if ($data[$i] === 'z') {
                $out .= "\0\0\0\0";
                $i++;

                continue;
            }
            $group = substr($data, $i, 5);
            $i += 5;
            $size = strlen($group);
            if ($size === 1 || strspn($group, implode('', array_map(chr(...), range(33, 117)))) !== $size) {
                return false;
            }
            $value = 0;
            foreach (str_split(str_pad($group, 5, 'u')) as $char) {
                $value = $value * 85 + ord($char) - 33;
            }
            $out .= substr(pack('N', $value & 0xFFFFFFFF), 0, $size - 1);
        }

        return $out;
    }
}
