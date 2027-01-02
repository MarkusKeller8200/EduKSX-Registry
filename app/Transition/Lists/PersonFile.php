<?php

namespace App\Transition\Lists;

use App\Models\TransitionRound;
use App\Support\MemoryXlsx;
use App\Support\SchoolYear;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Excel-Datei einer Liste von Personen (#1029, #1031): nur im Arbeitsspeicher, nie zwischengespeichert, Dateiname ohne Gemeinde.
 *
 * @phpstan-import-type Column from StudentTable
 * @phpstan-import-type Row from StudentTable
 */
final class PersonFile
{
    /** @param  array{columns: list<Column>, rows: list<Row>}  $table */
    public static function response(string $sheet, string $name, TransitionRound $round, array $table): Response
    {
        $rows = array_map(fn (array $row): array => array_map(fn (array $column): string|int|null => $row[$column['key']] ?? null, $table['columns']), $table['rows']);
        $year = Str::slug(str_replace(['/', "\u{00A0}"], ['-', ' '], SchoolYear::format($round->school_year_start)));

        return response(MemoryXlsx::bytes($sheet, $table['columns'], $rows), 200, [
            'Cache-Control' => 'no-store, private',
            'Content-Type' => MemoryXlsx::MIME,
            'Content-Disposition' => 'attachment; filename="'.$name.'-'.$year.'.xlsx"',
        ]);
    }
}
