<?php

namespace App\Transition\Form;

/**
 * Was eine Ausgabe der Formulare V8 enthalten darf (#825, Auflagen 2191–2194, 2197): nach dem Recht der abrufenden Person,
 * unabhängig davon, ob etwas erfasst ist. Zurückgehaltenes bleibt ganz leer, Nicht-Erfasstes zeigt «-».
 */
final readonly class FormView
{
    public function __construct(
        /** Personalien und Namen der Erziehungsberechtigten (K2) */
        public bool $personal = true,
        /** Bemerkungen und Unterschriften vor Ort (read_sensitive) */
        public bool $remarks = true,
        public bool $onsite = true,
        public bool $nationality = true,
        public bool $language = true,
        /** weitere Angaben der Gemeindeliste, nur fürs Sekretariat (Personaldaten) */
        public bool $office = false,
        /** Personaldaten für eine erziehungsberechtigte Person: nur ihr Block (Position 1 oder 2) */
        public ?int $guardian = null,
        public Output $output = Output::Document,
        /** AHV-Nummer, nur auf den Personaldaten eines einzelnen Kindes und nur im gedruckten Dokument (#1081, AH7, Auflage 2758) */
        public bool $socialSecurityNumber = false,
        /** Blatt zur Unterschrift, auf dem die Nummer wie nicht erfasst erscheint (Auflage 2764) */
        public bool $withoutNumber = false,
    ) {}
}
