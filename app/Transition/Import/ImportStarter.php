<?php

namespace App\Transition\Import;

use App\Casts\SpecialDetailsEncrypted;
use App\Escola\Lists\EscolaListTable;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Transition\ImportStatus;
use App\Transition\RoundLock;
use App\Transition\SocialSecurityNumbers;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Schritt «Datei»: Inhalt aus dem PHP-Temp lesen und als verschlüsselten Zwischenstand ablegen. Die Datei selbst wird
 * nie gespeichert; vom Lauf bleiben nur SHA-256, Format, Kodierung und Spaltennamen (Datenschutz-Auflage 22).
 * Das Format (CSV oder Excel .xlsx, #24) wird am Inhalt erkannt, nicht an der Dateiendung.
 */
final class ImportStarter
{
    /** AHV-Nummer irgendwo in einer Zelle, auch in einer anders benannten Spalte */
    private const AHV = '/756[.\s\x{2010}-\x{2015}-]{0,3}\d{4}[.\s\x{2010}-\x{2015}-]{0,3}\d{4}[.\s\x{2010}-\x{2015}-]{0,3}\d{2}/u';

    /**
     * @param  string  $path  Pfad der hochgeladenen Datei im PHP-Temp
     * @param  list<string>  $deniedGroups  Feldgruppen ohne Schreibrecht ({@see ImportGroups}); ihre Spalten werden nie gespeichert
     */
    public function start(TransitionRound $round, SendingMunicipality $municipality, string $path, ?string $userId, array $deniedGroups = []): ImportRun
    {
        self::assertKey();
        $content = (string) file_get_contents($path);
        $maxRows = (int) config('registry.import.max_rows', 2000);
        if (XlsxReader::looksLikeOle($content)) {
            throw new ImportFileException('Die Datei ist im alten Excel-Format (.xls) oder mit einem Passwort geschützt. Bitte in Excel als «Excel-Arbeitsmappe (.xlsx)» ohne Passwort speichern.');
        }
        $format = XlsxReader::looksLikeXlsx($content) ? 'xlsx' : 'csv';
        $parsed = $format === 'xlsx'
            ? (new XlsxReader($maxRows))->read($path)
            : (new CsvReader($maxRows))->read($content);

        return self::store($round, $municipality, $parsed, $format, hash('sha256', $content), $userId, $deniedGroups);
    }

    /**
     * Aus Escola geladene Liste (#896) statt einer Datei: gleiche Prüfungen, gleicher Zwischenstand. Ohne Feldgruppen, weil
     * nur die Primarverwaltung lädt und alle liefert (RS9).
     */
    public function startFromEscola(TransitionRound $round, SendingMunicipality $municipality, EscolaListTable $table, string $userId): ImportRun
    {
        self::assertKey();
        // Zeilennummern wie in einer Tabelle: Kopfzeile = 1
        $rows = [];
        foreach ($table->rows as $i => $cells) {
            $rows[$i + 2] = $cells;
        }

        return self::store($round, $municipality, new ParsedFile($table->columns, $rows, 'utf-8', ''), 'csv',
            hash('sha256', (string) json_encode([$table->columns, $table->rows])), $userId, [], $table->omitted, 'escola');
    }

    /** Schlüssel K5 vor dem Upload prüfen: sonst scheitert erst die Übernahme (#159 Teil B). */
    private static function assertKey(): void
    {
        try {
            SpecialDetailsEncrypted::encrypter();
        } catch (RuntimeException) {
            throw new ImportFileException('Der Import ist zurzeit nicht möglich: der Schlüssel für besondere Angaben fehlt oder ist ungültig. Bitte Administration informieren.');
        }
    }

    /**
     * @param  list<string>  $deniedGroups
     * @param  list<string>  $dropped  schon vorher weggelassene Spalten, nur Namen
     */
    private static function store(TransitionRound $round, SendingMunicipality $municipality, ParsedFile $parsed, string $format, string $sha256, ?string $userId, array $deniedGroups, array $dropped = [], string $source = 'file'): ImportRun
    {
        // ohne Bestätigung der Schule führt die Registry das Feld nicht (Auflage 2748), auch nicht aus der Lieferung der Gemeinde
        if (! SocialSecurityNumbers::enabled()) {
            $deniedGroups = array_values(array_unique([...$deniedGroups, 'social_security_number']));
        }
        // Datei ohne Kopfzeile: Die erste Zeile gälte als Spaltennamen und bliebe am Lauf stehen (Auflage 1429)
        $columns = array_map(fn (string $header, int $i): string => self::hasAhv($header) ? 'Spalte '.($i + 1) : $header, $parsed->headers, array_keys($parsed->headers));
        // unzulässige Spalten sofort verwerfen, bevor ein Zwischenstand entsteht
        $keep = [];
        $allowed = $deniedGroups === [] ? null : self::allowedColumns($columns, $municipality, $deniedGroups);
        foreach ($columns as $index => $header) {
            if (ImportFields::isForbiddenColumn($header) || ($allowed !== null && ! in_array($index, $allowed, true))) {
                $dropped[] = $header;
            } else {
                $keep[] = $index;
            }
        }
        $headers = array_map(fn (int $i): string => $columns[$i], $keep);
        $withoutAhv = in_array('social_security_number', $deniedGroups, true);
        $rows = [];
        foreach ($parsed->rows as $line => $cells) {
            $rows[$line] = array_map(fn (int $i): string => $withoutAhv && self::hasAhv($cells[$i] ?? '') ? '' : ($cells[$i] ?? ''), $keep);
        }

        return DB::transaction(function () use ($round, $municipality, $source, $sha256, $format, $parsed, $headers, $rows, $dropped, $userId, $deniedGroups): ImportRun {
            RoundLock::assertWritable(TransitionRound::query()->whereKey($round->id)->sharedLock()->firstOrFail(), 'file');
            $run = ImportRun::query()->create([
                'transition_round_id' => $round->id,
                'sending_municipality_id' => $municipality->id,
                'started_by_id' => $userId,
                'file_sha256' => $sha256,
                'source' => $source,
                'file_format' => $format,
                'file_encoding' => $parsed->encoding,
                'status' => ImportStatus::Mapping,
                'source_columns' => $headers,
                'dropped_columns' => $dropped === [] ? null : $dropped,
                'denied_groups' => $deniedGroups === [] ? null : $deniedGroups,
                'row_count' => count($rows),
            ]);
            foreach ($rows as $line => $cells) {
                $run->rows()->create(['line_number' => $line, 'values' => $cells]);
            }

            return $run;
        });
    }

    /** Nicht prüfbarer Text gilt vorsichtshalber als Treffer. */
    public static function hasAhv(string $text): bool
    {
        return preg_match(self::AHV, $text) !== 0;
    }

    /**
     * Fehlt ein Schreibrecht, bleiben nur Spalten, deren Name eindeutig zu einem erlaubten Feld gehört. Eine unklar benannte
     * Spalte könnte die abgewiesenen Angaben enthalten (RS8); sie wird mit Namen gemeldet wie jede verworfene. Das Profil der
     * Gemeinde öffnet keine Spalte, die nach ihrem Namen oder nach dem Profil zu einer abgewiesenen Gruppe gehört (1428).
     *
     * @param  list<string>  $headers
     * @param  list<string>  $deniedGroups
     * @return list<int>
     */
    private static function allowedColumns(array $headers, SendingMunicipality $municipality, array $deniedGroups): array
    {
        $denied = array_flip(ImportGroups::fields($deniedGroups));
        $suggestion = ImportFields::suggestWithCertainty($headers, $municipality->import_column_map);
        $map = array_filter($suggestion['map'], fn (?int $index): bool => $index !== null);
        $allowed = array_values(array_diff_key($map, $denied, array_flip($suggestion['uncertain'])));
        // jede Spalte für sich nach dem Namen, auch ähnlich oder unsicher
        $allowed = array_values(array_filter($allowed, fn (int $index): bool => array_filter(
            array_intersect_key(ImportFields::suggest([$headers[$index]], null), $denied), fn (?int $match): bool => $match !== null) === []));
        // ohne erkannte Pflichtspalten sind die Spaltennamen vielleicht Angaben eines Kindes: nichts speichern (1429)
        $missing = array_filter(ImportFields::required(), fn (string $field): bool => ! in_array($map[$field] ?? null, $allowed, true));
        if ($missing !== []) {
            throw new ImportFileException('Diese Pflichtspalten fehlen oder heissen nicht eindeutig: '.implode(', ', array_map(ImportFields::label(...), array_values($missing))).'. Bitte die Spalten in der Datei so benennen und neu hochladen. Es wurde nichts gespeichert.');
        }

        return $allowed;
    }
}
