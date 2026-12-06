<?php

namespace App\Transition\Import;

/**
 * Gemeinsamer Teil von CSV- und Excel-Import: Zellen bereinigen, leere Zeilen überspringen, erste Zeile als
 * Spaltennamen, Zeilen begrenzen. Inhalte erscheinen nie in Meldungen (Datenschutz-Auflage 23).
 */
final class TableBuilder
{
    /**
     * @param  iterable<int, list<string>>  $lines  Zeilennummer in der Datei (erste Zeile = 1) → Zellen
     * @param  string  $headerHint  Zusatz zur Meldung, wenn die Spaltennamen fehlen (z. B. «(Trennzeichen ; oder ,)»)
     */
    public static function build(iterable $lines, int $maxRows, string $encoding, string $delimiter, string $headerHint = ''): ParsedFile
    {
        $headers = null;
        $rows = [];
        foreach ($lines as $line => $cells) {
            $cells = array_map(fn (string $cell): string => trim($cell), $cells);
            if (implode('', $cells) === '') {
                continue;   // leere Zeile
            }
            if ($headers === null) {
                $headers = self::headers($cells);

                continue;
            }
            if (count($rows) >= $maxRows) {
                throw new ImportFileException("Die Datei hat mehr als {$maxRows} Zeilen. Bitte aufteilen.");
            }
            $rows[$line] = $cells;
        }

        if ($headers === null || count($headers) < 2) {
            throw new ImportFileException(trim('Die erste Zeile muss die Spaltennamen enthalten '.$headerHint).'.');
        }
        if ($rows === []) {
            throw new ImportFileException('Die Datei enthält keine Zeilen unter den Spaltennamen.');
        }

        return new ParsedFile($headers, $rows, $encoding, $delimiter);
    }

    /**
     * Spaltennamen bereinigen; leere bzw. doppelte Namen erhalten eine Nummer.
     *
     * @param  list<string>  $cells
     * @return list<string>
     */
    private static function headers(array $cells): array
    {
        // leere Spalten am Ende (z. B. formatierte, aber leere Excel-Spalten) zählen nicht
        while ($cells !== [] && end($cells) === '') {
            array_pop($cells);
        }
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
