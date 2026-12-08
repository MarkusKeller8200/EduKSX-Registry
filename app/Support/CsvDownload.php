<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV-Download für Excel und Escola (#116, Auflage 275): UTF-8 mit BOM, Trennzeichen «;», direkt in die Antwort
 * gestreamt (keine Datei auf dem Server), nie zwischengespeichert (no-store, private), nosniff.
 *
 * Schutz vor Formeln (CSV-Injection): Felder, die mit =, +, -, @, Tabulator oder Wagenrücklauf beginnen, erhalten ein
 * vorangestelltes «'». Zeilenumbrüche in Feldern werden durch Leerzeichen ersetzt (eine Zeile je Datensatz).
 */
final class CsvDownload
{
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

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

    /** Ein Feld: Formel-Präfix entschärfen, Zeilenumbrüche durch Leerzeichen ersetzen. */
    public static function cell(string|int|null $value): string
    {
        $text = (string) $value;
        if ($text !== '' && in_array($text[0], self::FORMULA_PREFIXES, true)) {
            $text = "'".$text;
        }

        return str_replace(["\r\n", "\r", "\n"], ' ', $text);
    }
}
