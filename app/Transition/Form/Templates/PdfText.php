<?php

namespace App\Transition\Form\Templates;

use Com\Tecnick\Pdf\Import\SourceDocument;

/**
 * Text eines (selbst geschriebenen) PDF, nur zum Prüfen auf Befehle für DeepSign (#933, Auflage 2333). Bewusst grob: Jede
 * Zeichenkette wird mit jeder Zeichentabelle des Dokuments gelesen, darum entgeht ihr kein Befehl; als Fliesstext taugt das Ergebnis nicht.
 */
final class PdfText
{
    /** Text oder null, wenn eine Schrift keine Zeichentabelle hat und ihr Text darum nicht lesbar ist. */
    public static function of(string $pdf): ?string
    {
        $source = new SourceDocument($pdf, ['decode_streams' => true, 'strict_limits' => true]);
        $maps = [];
        $strings = [];
        foreach (array_keys(self::objects($source)) as $ref) {
            $object = $source->findObject((string) $ref) ?? [];
            $dict = self::dict($object);
            foreach (self::dicts($object) as $font) {
                if (self::unreadable($source, $font)) {
                    return null;
                }
            }
            $stream = self::stream($object);
            if ($stream === null || isset($dict['Length1'])) {
                continue;   // kein Datenstrom bzw. eingebettete Schrift
            }
            if (str_contains($stream, 'begincmap')) {
                $maps[] = self::map($stream);
            } elseif (($dict['Subtype'][1] ?? null) !== 'Image') {
                array_push($strings, ...self::strings($stream));
            }
        }
        $text = implode('', $strings);
        foreach ($maps as [$width, $map]) {
            $text .= "\n".implode('', array_map(
                fn (string $string): string => implode('', array_map(fn (string $code): string => $map[bin2hex($code)] ?? '', $string === '' ? [] : str_split($string, $width))),
                $strings,
            ));
        }

        return mb_scrub($text);
    }

    /**
     * Schrift ohne Zeichentabelle, deren Zeichen etwas anderes bedeuten können, als dort steht.
     *
     * @param  array<string, array<int, mixed>>  $dict
     */
    private static function unreadable(SourceDocument $source, array $dict): bool
    {
        $type = $dict['Subtype'][1] ?? null;
        if (isset($dict['ToUnicode']) || ! in_array($type, ['Type0', 'Type1', 'MMType1', 'TrueType', 'Type3'], true) || ($dict['Type'][1] ?? 'Font') !== 'Font') {
            return false;
        }
        if ($type === 'Type0' || $type === 'Type3') {
            return true;
        }
        $encoding = $dict['Encoding'] ?? null;
        if (($encoding[0] ?? null) === 'objref') {
            $encoding = ($source->findObject((string) $encoding[1]) ?? [])[0] ?? null;
        }
        if (($encoding[0] ?? null) === '/') {
            return false;   // WinAnsi, MacRoman
        }

        // eigene Belegung («Differences») oder eingebettete Schrift mit ihrer eigenen
        return $encoding !== null || isset($dict['FontDescriptor']);
    }

    /** @return array<string, mixed> */
    private static function objects(SourceDocument $source): array
    {
        return $source->getXref();
    }

    /**
     * @param  array<int|string, mixed>  $object
     * @return array<string, array<int, mixed>>
     */
    private static function dict(array $object): array
    {
        $dict = [];
        $items = ($object[0][0] ?? null) === '<<' ? (array) $object[0][1] : [];
        for ($i = 0; $i + 1 < count($items); $i += 2) {
            $dict[(string) $items[$i][1]] = $items[$i + 1];
        }

        return $dict;
    }

    /**
     * Alle Verzeichnisse eines Objekts, auch verschachtelte: Eine Schrift kann direkt in den Ressourcen der Seite stehen.
     *
     * @param  array<int|string, mixed>  $items
     * @return list<array<string, array<int, mixed>>>
     */
    private static function dicts(array $items): array
    {
        $dicts = [];
        foreach ($items as $item) {
            if (is_array($item) && in_array($item[0] ?? null, ['<<', '['], true) && is_array($item[1] ?? null)) {
                if ($item[0] === '<<') {
                    $dicts[] = self::dict([$item]);
                }
                array_push($dicts, ...self::dicts($item[1]));
            }
        }

        return $dicts;
    }

    /** @param  array<int|string, mixed>  $object */
    private static function stream(array $object): ?string
    {
        foreach ($object as $part) {
            if (is_array($part) && ($part[0] ?? null) === 'stream') {
                return is_string($part[3][0] ?? null) ? $part[3][0] : (is_string($part[1] ?? null) ? $part[1] : null);
            }
        }

        return null;
    }

    /** @return array{0: int<1, max>, 1: array<string, string>} Breite eines Zeichens in Byte, Zeichen (hex) → Text */
    private static function map(string $cmap): array
    {
        $map = [];
        $width = preg_match('/begincodespacerange\s*<([0-9a-f]+)>/i', $cmap, $m) === 1 ? max(1, intdiv(strlen($m[1]), 2)) : 2;
        $text = fn (int $offset, string $hex): string => ($units = (string) hex2bin(strlen($hex) % 4 === 0 ? $hex : str_pad($hex, strlen($hex) + 4 - strlen($hex) % 4, '0', STR_PAD_LEFT))) === '' ? ''
            : mb_convert_encoding(substr($units, 0, -2).pack('n', (unpack('n', substr($units, -2))[1] ?? 0) + $offset & 0xFFFF), 'UTF-8', 'UTF-16BE');
        preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocks);
        foreach ($blocks[1] as $block) {
            preg_match_all('/<([0-9a-f]+)>\s*<([0-9a-f]+)>/i', $block, $pairs, PREG_SET_ORDER);
            foreach ($pairs as $pair) {
                $map[strtolower($pair[1])] = $text(0, $pair[2]);
            }
        }
        preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $blocks);
        foreach ($blocks[1] as $block) {
            preg_match_all('/<([0-9a-f]+)>\s*<([0-9a-f]+)>\s*(?:<([0-9a-f]+)>|\[([^\]]*)\])/i', $block, $ranges, PREG_SET_ORDER);
            foreach ($ranges as $range) {
                $list = [];
                if (isset($range[4])) {
                    preg_match_all('/<([0-9a-f]+)>/i', $range[4], $items);
                    $list = $items[1];
                }
                $from = (int) hexdec($range[1]);
                $to = min((int) hexdec($range[2]), $from + 0xFFFF);
                for ($code = $from; $code <= $to; $code++) {
                    $value = ($range[3] ?? '') !== '' ? $text($code - $from, $range[3]) : (isset($list[$code - $from]) ? $text(0, $list[$code - $from]) : '');
                    $map[str_pad(dechex($code), strlen($range[1]), '0', STR_PAD_LEFT)] = $value;
                }
            }
        }

        return [$width, $map];
    }

    /** @return list<string> Zeichenketten der Textbefehle in der Reihenfolge des Inhalts */
    private static function strings(string $content): array
    {
        $strings = [];
        // eigener Durchlauf statt Ausdruck: Klammern dürfen verschachtelt sein
        $length = strlen($content);
        for ($i = 0; $i < $length; $i++) {
            if ($content[$i] === '<' && ($content[$i + 1] ?? '') === '<') {
                $i++;
            } elseif ($content[$i] === '<') {
                $end = strpos($content, '>', $i);
                if ($end === false) {
                    break;
                }
                $hex = (string) preg_replace('/[^0-9a-f]/i', '', substr($content, $i + 1, $end - $i - 1));
                $strings[] = (string) hex2bin(strlen($hex) % 2 === 0 ? $hex : $hex.'0');
                $i = $end;
            } elseif ($content[$i] === '(') {
                $depth = 1;
                $string = '';
                while ($depth > 0 && ++$i < $length) {
                    $char = $content[$i];
                    if ($char === '\\') {
                        $char = $content[++$i] ?? '';
                        if ($char >= '0' && $char <= '7' && $char !== '') {
                            $octal = $char;
                            while (strlen($octal) < 3 && preg_match('/[0-7]/', $content[$i + 1] ?? '') === 1) {
                                $octal .= $content[++$i];
                            }
                            $string .= chr((int) octdec($octal) & 0xFF);
                        } else {
                            $string .= match ($char) {
                                'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", "\n", "\r" => '', default => $char,
                            };
                        }

                        continue;
                    }
                    $depth += $char === '(' ? 1 : ($char === ')' ? -1 : 0);
                    if ($depth > 0) {
                        $string .= $char;
                    }
                }
                $strings[] = $string;
            }
        }

        return $strings;
    }
}
