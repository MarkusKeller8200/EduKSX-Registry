<?php

namespace App\Escola;

/**
 * Ordner im Escola-Dossier (Reiter «Dokumente») mit Sichtbarkeit für Eltern und Schüler:innen (null = unbekannt),
 * Unterordnern und den Namen der vorhandenen Dateien (mit Endung, für die Prüfung auf Doppel).
 */
final readonly class EscolaFolder
{
    /**
     * @param  list<string>  $path
     * @param  list<array{id: int, name: string, visible_to_guardians: bool|null, visible_to_students: bool|null}>  $subfolders
     * @param  list<string>  $fileNames
     */
    public function __construct(
        public int $id,
        public string $name,
        public array $path,
        public ?bool $visibleToGuardians,
        public ?bool $visibleToStudents,
        public array $subfolders = [],
        public array $fileNames = [],
    ) {}

    public function pathLabel(): string
    {
        return implode(' / ', $this->path !== [] ? $this->path : [$this->name]);
    }
}
