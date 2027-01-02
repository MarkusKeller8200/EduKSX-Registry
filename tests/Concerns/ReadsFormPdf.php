<?php

namespace Tests\Concerns;

use App\Transition\Form\OverlayPdf;

/** Text in den erzeugten Formularen finden */
trait ReadsFormPdf
{
    /** Text aller entpackten Inhaltsströme. */
    private static function streams(string $bytes): string
    {
        preg_match_all('/\/Length (\d+)[^>]*>>\s*stream\r?\n/', $bytes, $matches, PREG_OFFSET_CAPTURE);
        $text = '';
        foreach ($matches[0] as $i => [$header, $offset]) {
            $stream = substr($bytes, $offset + strlen($header), (int) $matches[1][$i][0]);
            $inflated = @gzuncompress($stream);
            $text .= $inflated === false ? $stream : $inflated;
        }

        return $text;
    }

    /** Enthält das PDF den Eintrag in der fetten Schrift der Felder (Glyphen-Nummern, siehe PaperCodeTest)? */
    private static function shows(string $bytes, string $needle): bool
    {
        $ctg = (string) gzuncompress((string) file_get_contents(resource_path('fonts/pdf/'.OverlayPdf::FONT.'b.ctg.z')));
        $glyphs = implode('', array_map(fn (string $char): string => substr($ctg, 2 * mb_ord($char), 2), mb_str_split($needle)));

        return str_contains(self::streams($bytes), str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', '\\r'], $glyphs));
    }
}
