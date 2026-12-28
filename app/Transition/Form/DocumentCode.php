<?php

namespace App\Transition\Form;

use App\Support\HashKey;

/**
 * Dokumentcode auf dem Blatt (#199, Paket Z5 aus #189, Entscheid D3, Auflagen 614, 617): elf zufällige Zeichen im
 * Crockford-Zeichensatz (Ziffern und Grossbuchstaben ohne I, L, O, U; 55 Bit aus random_bytes) und ein Prüfzeichen
 * nach Crockford (Wert modulo 37). Kein Präfix, keine Dokumentart, keine ID, kein Datum und kein Name im Code.
 * Angezeigt in Vierergruppen «XXXX-XXXX-XXXX», im QR-Code ohne Bindestriche (Scanner mit anderer Tastaturbelegung
 * setzen Bindestriche nicht immer richtig um).
 *
 * Codes, deren Prüfzeichen eines der Sonderzeichen * ~ $ = U wäre, werden verworfen und neu gezogen: So besteht jeder
 * Code nur aus Ziffern und Buchstaben (Tastatur, Scanner, Vorlesen). Das kostet weniger als 0,3 Bit (bleibt > 54 Bit).
 */
final class DocumentCode
{
    /** Crockford-Zeichensatz (Wert = Position). */
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** Prüfzeichen (Wert 0–36): Zeichensatz und fünf Zusatzzeichen nach Crockford. */
    public const CHECK_SYMBOLS = self::ALPHABET.'*~$=U';

    /** Zeichen ohne Prüfzeichen (11 × 5 Bit = 55 Bit). */
    public const LENGTH = 11;

    /** Neuer zufälliger Code, kompakt (12 Zeichen). */
    public static function generate(): string
    {
        do {
            $bytes = random_bytes(7);
            $value = 0;
            foreach (str_split($bytes) as $byte) {
                $value = ($value << 8) | ord($byte);
            }
            // 56 Bit gezogen, 55 verwendet
            $value &= (1 << (self::LENGTH * 5)) - 1;
            $check = $value % 37;
        } while ($check >= 32);

        $code = '';
        for ($i = self::LENGTH - 1; $i >= 0; $i--) {
            $code .= self::ALPHABET[($value >> ($i * 5)) & 31];
        }

        return $code.self::CHECK_SYMBOLS[$check];
    }

    /**
     * Eingabe tolerant vereinheitlichen (Gross/klein, Leerzeichen, Bindestriche und andere Trennzeichen, O → 0,
     * I/L → 1). Gibt den kompakten Code zurück oder null, wenn Länge, Zeichen oder Prüfzeichen nicht stimmen.
     */
    public static function normalize(string $input): ?string
    {
        // mehrseitige Blätter: Seitenzahl nach dem Code (withPage); das Prüfzeichen sichert die Zuordnung
        $input = (string) preg_replace(self::PAGE, '$1', trim($input));
        $code = strtr(strtoupper($input), ['O' => '0', 'I' => '1', 'L' => '1']);
        $code = (string) preg_replace('/[^0-9A-Z*~$=]/', '', $code);
        if (strlen($code) !== self::LENGTH + 1) {
            return null;
        }
        $value = 0;
        for ($i = 0; $i < self::LENGTH; $i++) {
            $digit = strpos(self::ALPHABET, $code[$i]);
            if ($digit === false) {
                return null;
            }
            $value = ($value << 5) | $digit;
        }
        $check = strpos(self::CHECK_SYMBOLS, $code[self::LENGTH]);
        if ($check === false || $check !== $value % 37) {
            return null;
        }

        return $code;
    }

    /** Code mit angehängter Seitenzahl; Handscanner liefern je nach Tastatur ein anderes Zeichen als «/» */
    private const PAGE = '/^(.{12,16})[^0-9A-Za-z]([1-9])$/u';

    /** Inhalt des QR-Codes einer Seite mehrseitiger Dokumente: «CODE/2» (Auflage 2200). */
    public static function withPage(string $code, int $page): string
    {
        return $code.'/'.$page;
    }

    /** Seitenzahl aus dem Inhalt eines QR-Codes, null ohne Angabe (einseitige und ältere Blätter). */
    public static function page(string $input): ?int
    {
        return preg_match(self::PAGE, trim($input), $match) === 1 && self::normalize($match[1]) !== null ? (int) $match[2] : null;
    }

    /** Anzeige in Vierergruppen: XXXX-XXXX-XXXX. */
    public static function format(string $code): string
    {
        return implode('-', str_split($code, 4));
    }

    /**
     * Suchschlüssel (HMAC-SHA256 mit dem App-Schlüssel): gespeichert und gesucht wird nur der Schlüssel, nie der Code im
     * Klartext (der Code selbst liegt verschlüsselt daneben, damit derselbe Stand denselben Code erhält).
     */
    public static function hash(string $code): string
    {
        return hash_hmac('sha256', 'document-code|'.$code, HashKey::get());
    }
}
