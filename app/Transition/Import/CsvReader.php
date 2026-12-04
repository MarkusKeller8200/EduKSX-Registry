<?php

namespace App\Transition\Import;

/**
 * Liest eine CSV-Schülerliste mit PHP-Bordmitteln (U1, erster Schritt CSV): Kodierung UTF-8 oder Windows-1252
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
            throw new ImportFileException('Die Datei konnte nicht gelesen werden. Erlaubt sind CSV-Dateien (Trennzeichen ; oder ,) bis 2 MB.');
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

        $handle = fopen('php://memory', 'w+b');
        if ($handle === false) {
            throw new ImportFileException('Die Datei konnte nicht gelesen werden.');
        }
        fwrite($handle, $content);
        rewind($handle);

        $headers = null;
        $rows = [];
        $line = 0;
        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $line++;
            $cells = array_map(fn (?string $cell): string => trim((string) $cell), $cells);
            if (implode('', $cells) === '') {
                continue;   // leere Zeile
            }
            if ($headers === null) {
                $headers = $this->headers($cells);

                continue;
            }
            if (count($rows) >= $this->maxRows) {
                fclose($handle);

                throw new ImportFileException("Die Datei hat mehr als {$this->maxRows} Zeilen. Bitte aufteilen.");
            }
            $rows[$line] = array_values($cells);
        }
        fclose($handle);

        if ($headers === null || count($headers) < 2) {
            throw new ImportFileException('Die erste Zeile muss die Spaltennamen enthalten (Trennzeichen ; oder ,).');
        }
        if ($rows === []) {
            throw new ImportFileException('Die Datei enthält keine Zeilen unter den Spaltennamen.');
        }

        return new ParsedFile($headers, $rows, $encoding, $delimiter);
    }

    /** Semikolon (Excel Schweiz) oder Komma: das häufigere Zeichen der ersten Zeile ausserhalb von Anführungszeichen. */
    private function delimiter(string $content): string
    {
        $first = strtok($content, "\n");
        $first = (string) preg_replace('/"[^"]*"/', '', $first === false ? '' : $first);

        return substr_count($first, ',') > substr_count($first, ';') ? ',' : ';';
    }

    /**
     * Spaltennamen bereinigen; leere bzw. doppelte Namen erhalten eine Nummer.
     *
     * @param  list<string>  $cells
     * @return list<string>
     */
    private function headers(array $cells): array
    {
        $headers = [];
        $seen = [];
        foreach ($cells as $index => $cell) {
            $name = mb_substr((string) preg_replace('/\s+/u', ' ', $cell), 0, 80);
            if ($name === '') {
                $name = 'Spalte '.($index + 1);
            }
            $base = $name;
            $n = 2;
            while (isset($seen[mb_strtolower($name)])) {
                $name = $base.' ('.$n++.')';
            }
            $seen[mb_strtolower($name)] = true;
            $headers[] = $name;
        }

        return $headers;
    }
}
