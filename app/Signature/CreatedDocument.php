<?php

namespace App\Signature;

/** Antwort beim Anlegen: Dokument-ID beim Dienst und je unterzeichnende Person (in Eingabereihenfolge) die Kennung. */
final readonly class CreatedDocument
{
    /** @param  list<string|null>  $signeeRefs */
    public function __construct(
        public string $documentId,
        public array $signeeRefs,
    ) {}
}
