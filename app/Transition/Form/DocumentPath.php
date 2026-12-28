<?php

namespace App\Transition\Form;

/**
 * Neutrale Bezeichnung der beiden Zuteilungsentscheide in Adressen (#716, Auflage 1914): Die Adresse einer Seite oder Datei
 * eines Kindes steht im Verlauf des Browsers und im Zugriffsprotokoll und soll nicht nennen, dass es einen
 * Zuteilungsentscheid 2 gibt. Gleich in `resources/js/lib/document-path.ts`.
 */
final class DocumentPath
{
    public const FIRST = 'a';

    public const SECOND = 'b';

    /** Pfadteile der beiden Entscheide, für `whereIn` der Routen */
    public const DECISIONS = [self::FIRST, self::SECOND];

    private const DOCUMENTS = [self::FIRST => DocumentCodes::FIRST_DECISION, self::SECOND => DocumentCodes::SECOND_DECISION];

    public static function stage(string $path): int
    {
        return $path === self::SECOND ? 2 : 1;
    }

    /** Dokumentart zum Pfadteil; Formular und Rückseite heissen in der Adresse wie das Dokument */
    public static function document(string $path): string
    {
        return self::DOCUMENTS[$path] ?? $path;
    }

    public static function of(string $document): string
    {
        return array_search($document, self::DOCUMENTS, true) ?: $document;
    }
}
