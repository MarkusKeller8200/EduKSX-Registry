<?php

namespace App\Escola\Lists;

/** Geladene Liste (#896): Spaltennamen und Zellen je Kind. */
final readonly class EscolaListTable
{
    /**
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     * @param  list<string>  $omitted  Namen weggelassener Spalten, nie Werte
     */
    public function __construct(
        public array $columns,
        public array $rows,
        public array $omitted = [],
        /** weggelassene Kinder ohne Stufe in gemischten Klassen */
        public int $studentsWithoutGrade = 0,
        /** weggelassene Personen ohne bestätigtes Sorgerecht */
        public int $guardiansWithoutCustody = 0,
        /** geleerte Texte, weil eine abgewählte AHV-Nummer darin stand */
        public int $textsWithAhv = 0,
    ) {}
}
