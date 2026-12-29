<?php

namespace App\Escola\Lists;

use App\Transition\Import\ListTemplate;
use EduKSX\Core\Spreadsheet\Download;
use Symfony\Component\HttpFoundation\Response;

/**
 * Geladene Liste als Excel im Format der Vorlage (#896): nur deren Spalten, also mit AHV-Nummer und ISR, ohne Gesundheit
 * und Konfession. Entsteht nur für diese Antwort und wird nicht gespeichert. Alle Zellen sind Text, Formeln werden
 * entschärft (Auflage 2286).
 */
final class EscolaListExcel
{
    public const NAME = 'klassenliste-escola';

    /**
     * @param  list<string>  $requested
     * @return list<string> Spalten der Vorlage, die auch verlangt sind
     */
    public static function columns(array $requested): array
    {
        // «Sorgeberechtigt» braucht der Filter, in der Datei steht es nicht
        return array_values(array_intersect($requested, [...array_keys(ListTemplate::COLUMNS), 'A_Sorgeberechtigt', 'B_Sorgeberechtigt']));
    }

    public static function response(EscolaListTable $table): Response
    {
        $header = array_keys(ListTemplate::COLUMNS);
        $positions = array_flip($table->columns);
        $rows = array_map(fn (array $cells): array => array_map(
            fn (string $column): string => self::safe($cells[$positions[$column] ?? -1] ?? ''), $header), $table->rows);

        return Download::table('xlsx', $header, $rows, self::NAME, 'Liste');
    }

    private static function safe(string $value): string
    {
        return preg_match('/^\s*[=+\-@\t]/u', $value) === 1 ? "'".$value : $value;
    }
}
