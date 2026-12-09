<?php

namespace App\Transition;

/**
 * Normalisierter Name von Schulhaus und Klasse für den Abgleich beim Import (#159 Teil B, Paket I2): klein, Umlaute
 * ausgeschrieben, nur Buchstaben und Ziffern («Schulhaus Mitte» = «schulhaus-mitte» = «SCHULHAUS MITTE»). Gleich =
 * dasselbe Schulhaus bzw. dieselbe Klasse (UNIQUE je Gemeinde bzw. Einschulung und Schulhaus). «Ähnlich» ist nur ein
 * Hinweis mit Vorschlag («!»), nie ein automatisches Verknüpfen.
 */
final class NameKey
{
    /** Wörter, die bei «ähnlich» nicht zählen («Schulhaus Mitte» ~ «Mitte», «Klasse 6a» ~ «6a»). */
    private const SCHOOL_WORDS = ['primarschulhaus', 'primarschule', 'schulhaus', 'schulanlage', 'schule', 'sh', 'ps'];

    private const CLASS_WORDS = ['klasse', 'kl', 'primar'];

    public static function normalize(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = strtr($name, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'ç' => 'c', 'ß' => 'ss']);
        $key = (string) preg_replace('/[^a-z0-9]/', '', $name);

        // nur Sonderzeichen: Namen selbst verwenden, damit der Schlüssel nie leer ist
        return mb_substr($key !== '' ? $key : $name, 0, 120);
    }

    /**
     * Ähnliches Schulhaus: gleich ohne Füllwörter oder höchstens zwei Zeichen Abstand (ab sechs Zeichen, gleiche Ziffern).
     */
    public static function similarSchool(string $a, string $b): bool
    {
        $x = self::normalize($a);
        $y = self::normalize($b);
        if ($x === $y) {
            return false;
        }
        $strippedX = self::strip($a, self::SCHOOL_WORDS);
        $strippedY = self::strip($b, self::SCHOOL_WORDS);
        if ($strippedX !== '' && $strippedX === $strippedY) {
            return true;
        }

        return strlen($x) >= 6 && strlen($y) >= 6 && levenshtein($x, $y) <= 2
            && preg_replace('/\D/', '', $x) === preg_replace('/\D/', '', $y);
    }

    /**
     * Ähnliche Klasse: gleich ohne Füllwörter («Klasse 6a» ~ «6a») oder dieselben Zeichen in anderer Reihenfolge
     * («a6» ~ «6a»). Kein Abstand nach Zeichen: «6a» und «6b» sind verschiedene Klassen.
     */
    public static function similarClass(string $a, string $b): bool
    {
        $x = self::normalize($a);
        $y = self::normalize($b);
        if ($x === $y) {
            return false;
        }
        $strippedX = self::strip($a, self::CLASS_WORDS);
        $strippedY = self::strip($b, self::CLASS_WORDS);
        if ($strippedX !== '' && $strippedX === $strippedY) {
            return true;
        }
        $sortedX = str_split($strippedX);
        $sortedY = str_split($strippedY);
        sort($sortedX);
        sort($sortedY);

        return $strippedX !== '' && $sortedX === $sortedY;
    }

    /** @param  list<string>  $words */
    private static function strip(string $name, array $words): string
    {
        $parts = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($name))) ?: [];
        $kept = array_filter($parts, fn (string $part): bool => $part !== '' && ! in_array(self::normalize($part), $words, true));

        return $kept === [] ? '' : ltrim(self::normalize(implode('', $kept)), '0');
    }
}
