<?php

namespace App\Transition\Import;

use DateInterval;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;
use Throwable;
use ZipArchive;

/**
 * Liest eine Excel-Schülerliste (.xlsx, #24) mit openspout: nur das erste sichtbare Tabellenblatt, erste Zeile = Spaltennamen,
 * Datumszellen als Datum. Die Datei wird nur aus dem PHP-Temp gelesen und nie gespeichert (Datenschutz-Auflage 22):
 * Die geteilten Texte der Arbeitsmappe bleiben im Speicher (keine Zwischendatei), passwortgeschützte Dateien werden
 * nicht entschlüsselt, sondern abgelehnt. Inhalte erscheinen nie in Meldungen (Auflage 23).
 *
 * Bewusst nicht der `SpreadsheetReader` des Core (#387, Stand 0.13.0): Er liefert Datumszellen als Zahl (45 123 statt
 * 2023-07-16), liest immer das erste Blatt (auch ausgeblendet; die Vorlage der Sek beginnt mit einer Anleitung), gibt
 * keine Zeilennummern für die Fehlerliste zurück und kennt weder die Grenze für das Packverhältnis noch die für Texte.
 */
final class XlsxReader
{
    /** Obergrenze für den entpackten Inhalt (Schutz vor ZIP-Bomben); eine Liste mit 2000 Zeilen braucht weit weniger. */
    private const MAX_UNCOMPRESSED_BYTES = 20 * 1024 * 1024;

    /** Höchstes Verhältnis entpackt zu gepackt je Eintrag (XML packt gut, Bomben aber um Grössenordnungen besser). */
    private const MAX_RATIO = 1000;

    /** Obergrenze für Spalten je Zeile (Blätter mit Formatierung bis Spalte XFD). */
    private const MAX_COLUMNS = 200;

    /** Obergrenze für Einträge im ZIP-Archiv einer Arbeitsmappe. */
    private const MAX_ZIP_ENTRIES = 1000;

    /** Obergrenze für gelesene Zeilen inkl. leerer (z. B. bis ganz unten formatierte Blätter). */
    private const MAX_LINES = 100000;

    /** Leere Zeilen in Folge, nach denen das Blatt als zu Ende gilt. */
    private const MAX_EMPTY_LINES = 1000;

    public const TOO_LARGE = 'Die Excel-Datei ist zu gross. Bitte nur die Schülerliste in eine neue Arbeitsmappe kopieren und diese hochladen.';

    private const NO_HEADER = 'Die erste Zeile des Tabellenblatts mit der Schülerliste muss die Spaltennamen enthalten.';

    private const UNREADABLE = 'Die Datei konnte nicht gelesen werden. Erlaubt sind Excel-Dateien (.xlsx) und CSV-Dateien bis 2 MB.';

    public function __construct(
        private readonly int $maxRows,
        private readonly InMemorySharedStrings $sharedStrings = new InMemorySharedStrings,
    ) {}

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

        try {
            $reader = new Reader(new Options(SHOULD_FORMAT_DATES: false, SHOULD_PRESERVE_EMPTY_ROWS: true), $this->sharedStrings);
            $reader->open($path);
        } catch (ImportFileException $e) {
            throw $e;
        } catch (Throwable) {
            throw new ImportFileException(self::UNREADABLE);
        }

        // Blatt mit den meisten bekannten Spaltennamen (#159 Teil B): die Vorlage der Sek hat vorne eine Anleitung und
        // hinten Auswahllisten. Ausgeblendete Blätter nie; bei Gleichstand das vordere.
        $best = null;
        $bestScore = -1;
        $firstError = null;
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if (! $sheet->isVisible()) {
                    continue;
                }
                try {
                    $parsed = TableBuilder::build($this->lines($sheet), $this->maxRows, 'binary', '', self::NO_HEADER);
                } catch (ImportFileException $e) {
                    // Blatt, das nicht passt (Anleitung, Auswahlliste, zu gross), überspringen; Fehler merken.
                    // Erst wenn kein Blatt passt, gilt der aussagekräftigste Fehler (nicht «keine Spaltennamen»).
                    if ($firstError === null || ($firstError->getMessage() === self::NO_HEADER && $e->getMessage() !== self::NO_HEADER)) {
                        $firstError = $e;
                    }

                    continue;
                }
                $score = self::score($parsed->headers);
                if ($score > $bestScore) {
                    [$best, $bestScore] = [$parsed, $score];
                }
            }
        } catch (ImportFileException $e) {
            throw $e;
        } catch (Throwable) {
            throw new ImportFileException(self::UNREADABLE);
        } finally {
            $reader->close();
        }
        if ($best !== null) {
            return $best;
        }
        if ($firstError !== null) {
            throw $firstError;
        }

        throw new ImportFileException('Die Excel-Datei enthält kein Tabellenblatt.');
    }

    /**
     * Anzahl Spaltennamen, die einem Feld der Allowlist entsprechen (nur Namen, keine Werte).
     *
     * @param  list<string>  $headers
     */
    private static function score(array $headers): int
    {
        $suggestion = ImportFields::suggest($headers, null);

        return count(array_filter($suggestion, fn (?int $index): bool => $index !== null));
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
                $size = (int) $stat['size'];
                $total += $size;
                if ($total > self::MAX_UNCOMPRESSED_BYTES || ($size > 1024 * 1024 && $size > max(1, (int) $stat['comp_size']) * self::MAX_RATIO)) {
                    throw new ImportFileException(self::TOO_LARGE);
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
    private function lines(Sheet $sheet): \Generator
    {
        $line = 0;
        $empty = 0;
        foreach ($sheet->getRowIterator() as $row) {
            $line++;
            $cells = $this->cells($row);
            // formatierte, aber leere Zeilen bis ans Blattende (bis Zeile 1'048'576) nicht alle lesen
            $empty = implode('', array_map('trim', $cells)) === '' ? $empty + 1 : 0;
            if ($empty > self::MAX_EMPTY_LINES) {
                return;
            }
            if ($line > self::MAX_LINES) {
                throw new ImportFileException('Das Tabellenblatt hat zu viele (auch leere) Zeilen. Bitte nur die Schülerliste in eine neue Arbeitsmappe kopieren.');
            }
            yield $line => $cells;
        }
    }

    /**
     * @return list<string>
     */
    private function cells(Row $row): array
    {
        $cells = [];
        $count = min($row->getNumCells(), self::MAX_COLUMNS);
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
