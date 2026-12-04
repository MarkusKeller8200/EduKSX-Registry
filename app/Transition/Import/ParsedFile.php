<?php

namespace App\Transition\Import;

/** Gelesene Datei: Spaltennamen, Zeilen (Zeilennummer → Zellen), Kodierung und Trennzeichen. */
final class ParsedFile
{
    /**
     * @param  list<string>  $headers
     * @param  array<int, list<string>>  $rows  Zeilennummer in der Datei (Kopfzeile = 1) → Zellen
     */
    public function __construct(
        public readonly array $headers,
        public readonly array $rows,
        public readonly string $encoding,
        public readonly string $delimiter,
    ) {}
}
