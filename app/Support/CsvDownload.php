<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV-Download für Excel und Escola (#116, Auflage 275): UTF-8 mit BOM, Trennzeichen «;», direkt in die Antwort
 * gestreamt (keine Datei auf dem Server), nie zwischengespeichert (no-store, private), nosniff.
 *
 * Zuerst werden Zeilenumbrüche in Feldern durch Leerzeichen ersetzt (eine Zeile je Datensatz). Danach Schutz vor
 * Formeln (CSV-Injection): Felder, die mit Tabulator beginnen oder – nach führenden Leerzeichen – mit =, +, - oder @,
 * erhalten ein vorangestelltes «'».
 *
 * Für Exporte mit Personendaten bewusst nicht `Download::table()` des Core (#387): Der baut die Datei über
 * `php://temp`, ab 2 MB also unverschlüsselt auf der Platte (Auflage 275), und lässt Zeilenumbrüche in Feldern stehen.
 */
final class CsvDownload
{
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t"];

    /**
     * @param  iterable<array<int, string|int|null>>  $rows  erste Zeile = Spaltenköpfe
     */
    public static function stream(string $fileName, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), array_values($row)), ';', '"', '');
            }
            fclose($out);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Ein Feld: Zeilenumbrüche durch Leerzeichen ersetzen, dann Formel-Präfix (auch nach Leerzeichen) entschärfen. */
    public static function cell(string|int|null $value): string
    {
        $text = match (true) {
            $value === null => '',
            is_int($value) => (string) $value,
            default => str_replace(["\r\n", "\r", "\n"], ' ', $value),
        };
        $first = $text[0] ?? '';
        $trimmed = ltrim($text, " \0\x0B");
        if ($first === "\t" || ($trimmed !== '' && in_array($trimmed[0], self::FORMULA_PREFIXES, true))) {
            return "'".$text;
        }

        return $text;
    }
}
