<?php

namespace App\Escola\Lists;

use Illuminate\Support\Str;

/**
 * Antwort von Escola auf das Erlaubte kürzen (#896), auch wenn EduKSX-Connectors schon filtert: nur verlangte Spalten, nur
 * Kinder der 6. Klasse, nur sorgeberechtigte Personen (unbekannt gilt als nicht berechtigt). Es bleiben nie Werte einer
 * weggelassenen Spalte, Person oder Zeile zurück.
 */
final class EscolaListFilter
{
    private const GRADE = '6';

    /** @param  list<string>  $requested */
    public static function apply(EscolaListTable $table, array $requested): EscolaListTable
    {
        $positions = array_flip($table->columns);
        $columns = array_values(array_filter($requested, fn (string $column): bool => isset($positions[$column])));
        $custody = ['A' => $positions['A_Sorgeberechtigt'] ?? null, 'B' => $positions['B_Sorgeberechtigt'] ?? null];
        $rows = [];
        foreach ($table->rows as $cells) {
            $grade = trim($cells[$positions[EscolaListColumns::GRADE] ?? -1] ?? '');
            if ($grade !== '' && $grade !== self::GRADE) {
                continue;
            }
            $values = [];
            foreach ($columns as $column) {
                $values[$column] = trim($cells[$positions[$column]] ?? '');
            }
            $allowed = array_values(array_filter(['A', 'B'], fn (string $prefix): bool => $custody[$prefix] !== null && Str::lower(trim($cells[$custody[$prefix]] ?? '')) === 'ja'));
            // sorgeberechtigte Personen aufrücken lassen, übrige Plätze leeren
            $kept = array_map(fn (string $prefix): array => array_map(fn (string $column): string => $values[$column] ?? '', EscolaListColumns::guardian($prefix)), $allowed);
            foreach (['A', 'B'] as $place => $prefix) {
                foreach (EscolaListColumns::guardian($prefix) as $i => $column) {
                    if (isset($values[$column])) {
                        $values[$column] = $kept[$place][$i] ?? '';
                    }
                }
            }
            $rows[] = array_values($values);
        }
        $unknown = array_diff($table->columns, $requested, [EscolaListColumns::GRADE]);

        return new EscolaListTable($columns, $rows, array_values(array_unique(array_map(self::name(...), [...$table->omitted, ...$unknown]))));
    }

    /** Spaltenname für die Meldung: kurz und ohne Ziffernfolgen, falls Escola einen Wert statt eines Namens schickt. */
    private static function name(string $column): string
    {
        return Str::limit((string) preg_replace('/\d{4,}/', '…', trim(strip_tags($column))), 60, '');
    }
}
