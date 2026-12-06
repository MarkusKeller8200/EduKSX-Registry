<?php

namespace App\Escola;

/** Ergebnis eines Uploads bzw. Probelaufs: Ordner, Dateiname, Grösse und (nur echt) die ID der Datei in Escola. */
final readonly class EscolaUpload
{
    public function __construct(
        public int $folderId,
        public string $fileName,
        public int $size,
        public ?int $fileId = null,
    ) {}
}
