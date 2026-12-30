<?php

namespace App\Escola\Lists;

use App\Escola\EscolaException;
use App\Transition\Import\ImportStarter;
use Illuminate\Support\Str;

/**
 * Antwort von Escola auf das Erlaubte kürzen (#896), auch wenn EduKSX-Connectors schon filtert: nur verlangte Spalten, nur
 * Kinder der 6. Klasse, nur sorgeberechtigte Personen (unbekannt gilt als nicht berechtigt). Es bleiben nie Werte einer
 * weggelassenen Spalte, Person oder Zeile zurück.
 */
final class EscolaListFilter
{
    private const GRADE = '6';

    /**
     * @param  list<string>  $requested
     * @param  bool  $mixed  gemischte Klasse gewählt: Kinder ohne Stufe weglassen, sonst kämen auch jüngere mit
     * @param  bool  $withoutAhv  auch Texte leeren, in denen eine AHV-Nummer steht (ganzer Text, wie beim Import ab Datei)
     *
     * @throws EscolaException
     */
    public static function apply(EscolaListTable $table, array $requested, bool $mixed = false, bool $withoutAhv = false): EscolaListTable
    {
        $positions = array_flip($table->columns);
        $gradeAt = $positions[EscolaListColumns::GRADE] ?? throw new EscolaException('invalid_response');
        $withoutGrade = $withoutCustody = $withAhv = 0;
        // Spalten der Person A auch dann, wenn Escola nur jene der Person B liefert: Sie rückt vielleicht auf (#948)
        $promoted = [];
        foreach (array_combine(EscolaListColumns::guardian('A'), EscolaListColumns::guardian('B')) as $first => $second) {
            if (isset($positions[$second]) && in_array($second, $requested, true)) {
                $promoted[] = $first;
            }
        }
        $columns = array_values(array_filter($requested, fn (string $column): bool => isset($positions[$column]) || in_array($column, $promoted, true)));
        $custody = ['A' => $positions['A_Sorgeberechtigt'] ?? null, 'B' => $positions['B_Sorgeberechtigt'] ?? null];
        $rows = [];
        foreach ($table->rows as $cells) {
            $grade = trim($cells[$gradeAt] ?? '');
            if ($grade === '' && $mixed) {
                $withoutGrade++;

                continue;
            }
            if ($grade !== '' && $grade !== self::GRADE) {
                continue;
            }
            $values = [];
            foreach ($columns as $column) {
                $value = isset($positions[$column]) ? trim($cells[$positions[$column]] ?? '') : '';
                if ($withoutAhv && ImportStarter::hasAhv($value)) {
                    $withAhv++;
                    $value = '';
                }
                $values[$column] = $value;
            }
            $allowed = array_values(array_filter(['A', 'B'], fn (string $prefix): bool => $custody[$prefix] !== null && Str::lower(trim($cells[$custody[$prefix]] ?? '')) === 'ja'));
            foreach (array_diff(['A', 'B'], $allowed) as $prefix) {
                $withoutCustody += ($values[$prefix.'_Name'] ?? '').($values[$prefix.'_Vorname'] ?? '') === '' ? 0 : 1;
            }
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

        return new EscolaListTable($columns, $rows, array_values(array_unique(array_map(self::name(...), [...$table->omitted, ...$unknown]))), $withoutGrade, $withoutCustody, $withAhv);
    }

    /** Spaltenname für die Meldung: kurz und ohne Ziffernfolgen, falls Escola einen Wert statt eines Namens schickt. */
    private static function name(string $column): string
    {
        return Str::limit((string) preg_replace('/\d{4,}/', '…', trim(strip_tags($column))), 60, '');
    }
}
