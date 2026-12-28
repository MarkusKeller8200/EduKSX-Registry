<?php

namespace App\Transition\Import;

/**
 * Eigener Leser statt `SpreadsheetReader` des Core (#387), weil dieser keine Zeilennummern für die Fehlerliste liefert.
 * Liest eine CSV-Schülerliste mit PHP-Bordmitteln (U1; Excel siehe XlsxReader): Kodierung UTF-8 oder Windows-1252
 * (Excel unter Windows), Trennzeichen Semikolon oder Komma, erste Zeile = Spaltennamen. Die Datei bleibt im PHP-Temp
 * und wird nie gespeichert (Datenschutz-Auflage 22); Inhalte erscheinen nie in Meldungen.
 */
final class CsvReader
{
    public function __construct(private readonly int $maxRows) {}

    public function read(string $content): ParsedFile
    {
        if ($content === '' || trim($content) === '') {
            throw new ImportFileException('Die Datei ist leer.');
        }
        if (str_contains($content, "\0")) {
            throw new ImportFileException('Die Datei konnte nicht gelesen werden. Erlaubt sind Excel-Dateien (.xlsx) und CSV-Dateien (Trennzeichen ; oder ,) bis 2 MB.');
        }

        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
            $encoding = 'utf-8';
        } elseif (mb_check_encoding($content, 'UTF-8')) {
            $encoding = 'utf-8';
        } else {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
            $encoding = 'windows-1252';
        }
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $delimiter = $this->delimiter($content);

        return TableBuilder::build($this->lines($content, $delimiter), $this->maxRows, $encoding, $delimiter, 'Die erste Zeile muss die Spaltennamen enthalten (Trennzeichen ; oder ,).');
    }

    /**
     * Zeilen der Datei als Zellen; Zeilennummer wie im Editor (erste Zeile = 1).
     *
     * @return \Generator<int, list<string>>
     */
    private function lines(string $content, string $delimiter): \Generator
    {
        $handle = fopen('php://memory', 'w+b');
        if ($handle === false) {
            throw new ImportFileException('Die Datei konnte nicht gelesen werden.');
        }
        fwrite($handle, $content);
        rewind($handle);

        try {
            $line = 0;
            while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                $line++;
                yield $line => array_map(fn (?string $cell): string => (string) $cell, $cells);
            }
        } finally {
            fclose($handle);
        }
    }

    /** Semikolon (Excel Schweiz) oder Komma: das häufigere Zeichen der ersten Zeile ausserhalb von Anführungszeichen. */
    private function delimiter(string $content): string
    {
        $first = strtok($content, "\n");
        $first = (string) preg_replace('/"[^"]*"/', '', $first === false ? '' : $first);

        return substr_count($first, ',') > substr_count($first, ';') ? ',' : ';';
    }
}
