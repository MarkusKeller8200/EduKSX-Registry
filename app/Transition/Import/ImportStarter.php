<?php

namespace App\Transition\Import;

use App\Casts\SpecialDetailsEncrypted;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Transition\ImportStatus;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Schritt «Datei»: Inhalt aus dem PHP-Temp lesen und als verschlüsselten Zwischenstand ablegen. Die Datei selbst wird
 * nie gespeichert; vom Lauf bleiben nur SHA-256, Format, Kodierung und Spaltennamen (Datenschutz-Auflage 22).
 * Das Format (CSV oder Excel .xlsx, #24) wird am Inhalt erkannt, nicht an der Dateiendung.
 */
final class ImportStarter
{
    /** @param  string  $path  Pfad der hochgeladenen Datei im PHP-Temp */
    public function start(TransitionRound $round, SendingMunicipality $municipality, string $path, ?string $userId): ImportRun
    {
        // Schlüssel K5 vor dem Upload prüfen: sonst scheitert erst die Übernahme (#159 Teil B)
        try {
            SpecialDetailsEncrypted::encrypter();
        } catch (RuntimeException) {
            throw new ImportFileException('Der Import ist zurzeit nicht möglich: der Schlüssel für besondere Angaben fehlt oder ist ungültig. Bitte Administration informieren.');
        }
        $content = (string) file_get_contents($path);
        $maxRows = (int) config('registry.import.max_rows', 2000);
        if (XlsxReader::looksLikeOle($content)) {
            throw new ImportFileException('Die Datei ist im alten Excel-Format (.xls) oder mit einem Passwort geschützt. Bitte in Excel als «Excel-Arbeitsmappe (.xlsx)» ohne Passwort speichern.');
        }
        $format = XlsxReader::looksLikeXlsx($content) ? 'xlsx' : 'csv';
        $parsed = $format === 'xlsx'
            ? (new XlsxReader($maxRows))->read($path)
            : (new CsvReader($maxRows))->read($content);
        // unzulässige Spalten sofort verwerfen, bevor ein Zwischenstand entsteht
        $keep = [];
        $dropped = [];
        foreach ($parsed->headers as $index => $header) {
            if (ImportFields::isForbiddenColumn($header)) {
                $dropped[] = $header;
            } else {
                $keep[] = $index;
            }
        }
        $headers = array_map(fn (int $i): string => $parsed->headers[$i], $keep);
        $rows = [];
        foreach ($parsed->rows as $line => $cells) {
            $rows[$line] = array_map(fn (int $i): string => $cells[$i] ?? '', $keep);
        }

        return DB::transaction(function () use ($round, $municipality, $content, $format, $parsed, $headers, $rows, $dropped, $userId): ImportRun {
            $run = ImportRun::query()->create([
                'transition_round_id' => $round->id,
                'sending_municipality_id' => $municipality->id,
                'started_by_id' => $userId,
                'file_sha256' => hash('sha256', $content),
                'file_format' => $format,
                'file_encoding' => $parsed->encoding,
                'status' => ImportStatus::Mapping,
                'source_columns' => $headers,
                'dropped_columns' => $dropped === [] ? null : $dropped,
                'row_count' => count($rows),
            ]);
            foreach ($rows as $line => $cells) {
                $run->rows()->create(['line_number' => $line, 'values' => $cells]);
            }

            return $run;
        });
    }
}
