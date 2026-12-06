<?php

namespace App\Transition\Import;

use DateInterval;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\SheetInterface;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;
use ZipArchive;

/**
 * Liest eine Excel-Schülerliste (.xlsx, #24) mit openspout: nur das erste Tabellenblatt, erste Zeile = Spaltennamen,
 * Datumszellen als Datum. Die Datei wird nur aus dem PHP-Temp gelesen und nie gespeichert (Datenschutz-Auflage 22):
 * Die geteilten Texte der Arbeitsmappe bleiben im Speicher (keine Zwischendatei), passwortgeschützte Dateien werden
 * nicht entschlüsselt, sondern abgelehnt. Inhalte erscheinen nie in Meldungen (Auflage 23).
 */
final class XlsxReader
{
    /** Obergrenze für den entpackten Inhalt (Schutz vor ZIP-Bomben). */
    private const MAX_UNCOMPRESSED_BYTES = 64 * 1024 * 1024;

    /** Obergrenze für Einträge im ZIP-Archiv einer Arbeitsmappe. */
    private const MAX_ZIP_ENTRIES = 1000;

    /** Obergrenze für gelesene Zeilen inkl. leerer (z. B. bis ganz unten formatierte Blätter). */
    private const MAX_LINES = 100000;

    private const UNREADABLE = 'Die Datei konnte nicht gelesen werden. Erlaubt sind Excel-Dateien (.xlsx) und CSV-Dateien bis 2 MB.';

    public function __construct(private readonly int $maxRows) {}

    /** Erkennt eine Excel-Datei am Inhalt (ZIP-Archiv), nicht am Dateinamen. */
    public static function looksLikeXlsx(string $content): bool
    {
        return str_starts_with($content, "PK\x03\x04");
    }

    /** Altes Excel-Format (.xls) oder passwortgeschützte .xlsx: beides ist ein OLE-Container. */
    public static function looksLikeOle(string $content): bool
    {
        return str_starts_with($content, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1");
    }

    public function read(string $path): ParsedFile
    {
        $this->assertSafeArchive($path);

        $reader = new Reader(new Options(SHOULD_FORMAT_DATES: false, SHOULD_PRESERVE_EMPTY_ROWS: true), new InMemorySharedStrings);
        try {
            $reader->open($path);
        } catch (Throwable) {
            throw new ImportFileException(self::UNREADABLE);
        }

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                // nur das erste Tabellenblatt (Reihenfolge der Arbeitsmappe)
                return TableBuilder::build($this->lines($sheet), $this->maxRows, 'binary', '', 'des ersten Tabellenblatts');
            }
        } catch (ImportFileException $e) {
            throw $e;
        } catch (Throwable) {
            throw new ImportFileException(self::UNREADABLE);
        } finally {
            $reader->close();
        }

        throw new ImportFileException('Die Excel-Datei enthält kein Tabellenblatt.');
    }

    /** ZIP-Archiv vor dem Lesen prüfen: Anzahl Einträge und entpackte Grösse begrenzen. */
    private function assertSafeArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportFileException(self::UNREADABLE);
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ZIP_ENTRIES) {
                throw new ImportFileException(self::UNREADABLE);
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    throw new ImportFileException(self::UNREADABLE);
                }
                $total += (int) $stat['size'];
                if ($total > self::MAX_UNCOMPRESSED_BYTES) {
                    throw new ImportFileException('Die Excel-Datei ist zu gross. Bitte nur die Schülerliste in einer neuen Arbeitsmappe speichern.');
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Zeilen des Blatts als Text; Zeilennummer wie in Excel (leere Zeilen werden mitgezählt).
     *
     * @return \Generator<int, list<string>>
     */
    private function lines(SheetInterface $sheet): \Generator
    {
        $line = 0;
        foreach ($sheet->getRowIterator() as $row) {
            $line++;
            if ($line > self::MAX_LINES) {
                throw new ImportFileException("Die Datei hat mehr als {$this->maxRows} Zeilen. Bitte aufteilen.");
            }
            /** @var Row $row */
            yield $line => $this->cells($row);
        }
    }

    /**
     * @return list<string>
     */
    private function cells(Row $row): array
    {
        $cells = [];
        $count = $row->getNumCells();
        for ($i = 0; $i < $count; $i++) {
            $cell = $row->cells[$i] ?? null;
            $cells[] = $cell instanceof Cell ? self::text($cell) : '';
        }

        return $cells;
    }

    /** Zellwert als Text: Datum als JJJJ-MM-TT, ganze Zahlen ohne Nachkommastellen, Formeln mit ihrem Ergebnis. */
    public static function text(Cell $cell): string
    {
        if ($cell instanceof Cell\FormulaCell) {
            return self::value($cell->getComputedValue());
        }
        if ($cell instanceof Cell\TextRunCell) {
            return $cell->getStringValue();
        }
        if ($cell instanceof Cell\ErrorCell || $cell instanceof Cell\ImageCell) {
            return '';
        }
        $value = $cell->getValue();

        return is_array($value) ? '' : self::value($value);
    }

    private static function value(bool|DateInterval|DateTimeInterface|float|int|string|null $value): string
    {
        return match (true) {
            $value === null => '',
            is_string($value) => $value,
            is_bool($value) => $value ? '1' : '0',
            is_int($value) => (string) $value,
            is_float($value) => self::number($value),
            $value instanceof DateTimeInterface => $value->format('H:i:s') === '00:00:00' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i'),
            default => $value->format('%H:%I'),
        };
    }

    /** Zahl ohne «.0» und ohne Exponent (z. B. Telefonnummern oder Postleitzahlen als Zahl gespeichert). */
    private static function number(float $value): string
    {
        if (! is_finite($value)) {
            return '';
        }
        if (floor($value) === $value && abs($value) < 1e15) {
            return sprintf('%.0f', $value);
        }

        return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
    }
}
