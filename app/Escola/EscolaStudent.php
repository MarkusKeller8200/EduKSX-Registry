<?php

namespace App\Escola;

/**
 * Treffer bei der Zuordnung Kind → Escola (Auflage 158): nur ID, Name, Geburtsdatum und Klasse bzw. Stand; wird nur
 * angezeigt, nie gespeichert oder protokolliert.
 */
final readonly class EscolaStudent
{
    public function __construct(
        public int $id,
        public string $familyName,
        public string $givenName,
        public ?string $bornOn = null,
        public ?string $className = null,
    ) {}

    /** @return array{id: int, family_name: string, given_name: string, born_on: string|null, class_name: string|null} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'family_name' => $this->familyName,
            'given_name' => $this->givenName,
            'born_on' => $this->bornOn,
            'class_name' => $this->className,
        ];
    }
}
