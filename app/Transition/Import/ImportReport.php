<?php

namespace App\Transition\Import;

use App\Models\ImportRow;
use App\Models\ImportRun;

/**
 * Importprotokoll (#627, Auflage 1682): je Zeile der Liste nur Zeilennummer, Ergebnis, Hinweiscodes und korrigierte Felder,
 * nie Namen oder Werte. Entsteht mit der Übernahme, bleibt am Lauf und wird mit ihm gelöscht (Auflage 965). Hinweise zu
 * besonderen Angaben stehen nie darin, auch nicht als Feldname (Auflage 1432).
 */
final class ImportReport
{
    private const RESULTS = [
        'imported' => 'Importiert',
        'included' => 'Importiert als eigenes Kind (Entscheid trotz möglicher Dublette)',
        'completed' => 'Schon vorhanden, fehlende Angaben ergänzt',
        'existing' => 'Schon vorhanden, unverändert',
        'duplicate' => 'Doppelt in der Liste, nicht importiert',
        'error' => 'Nicht importiert (Fehler)',
    ];

    /** @return array{0: int, 1: string, 2: list<string>, 3: list<string>} Zeile, Ergebnis, Codes, korrigierte Felder */
    public static function line(ImportRow $row, bool $imported): array
    {
        $result = match (true) {
            $imported => $row->duplicate_kind === null ? 'imported' : 'included',
            $row->hasErrors() => 'error',
            $row->duplicate_kind === 'existing' => 'existing',
            default => 'duplicate',
        };
        $special = ImportGroups::fields(['special_details']);
        $codes = [...($row->error_codes ?? []), ...($row->difference_codes ?? []), ...($row->warning_codes ?? [])];

        return [
            $row->line_number, $result,
            array_values(array_filter($codes, fn (string $code): bool => ! in_array(explode('.', $code)[0], $special, true))),
            array_values(array_diff($row->corrected_fields ?? [], $special)),
        ];
    }

    /** @return array<int, array<int, string>> Zeilen für die CSV-Datei */
    public static function csv(ImportRun $run): array
    {
        $report = $run->report ?? ['lines' => []];
        $lines = [
            ['Importprotokoll'],
            ['Schulgemeinde', self::text($run->municipality->name)],
            ['Einschulung', self::text($run->round->name)],
            ['Importiert am', (string) $run->applied_at?->timezone('Europe/Zurich')->format('d.m.Y H:i')],
            ['Zeilen in der Liste', (string) $run->row_count],
            ['Neu importierte Kinder', (string) $run->created_count],
            ['Davon ohne Klasse', (string) $run->unassigned_count],
            ['Davon mit fehlenden BISTA-Angaben', (string) $run->bista_incomplete_count],
            ['Nicht importierte Zeilen', (string) max(0, $run->row_count - $run->created_count)],
            [],
            ['Zeile', 'Ergebnis', 'Hinweise', 'Korrigierte Angaben'],
        ];
        foreach ($report['lines'] as [$number, $result, $codes, $corrected]) {
            $lines[] = [
                (string) $number, self::RESULTS[$result] ?? $result,
                implode(' ', array_map(ImportErrors::message(...), $codes)),
                implode(', ', array_map(ImportFields::label(...), $corrected)),
            ];
        }

        return $lines;
    }

    /** Namen der Schulgemeinde und Einschulung sind frei erfasst: In Excel dürfen sie keine Formel ergeben. */
    private static function text(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
