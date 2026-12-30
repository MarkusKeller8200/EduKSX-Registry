<?php

namespace App\Support;

/** Deutsche Namen zu den Kürzeln von Nationalität und Erstsprache auf Blättern und in der Eingabe (#825), aus {@see CodeList}. Unbekannte Kürzel bleiben, wie sie erfasst sind. */
final class CodeNames
{
    /** @return list<string> Vorschläge für die Eingabe */
    public static function countries(): array
    {
        return CodeList::suggestions(CodeList::COUNTRIES);
    }

    /** @return list<string> Vorschläge für die Eingabe */
    public static function languages(): array
    {
        return CodeList::suggestions(CodeList::LANGUAGES);
    }

    public static function country(?string $code): ?string
    {
        return CodeList::name(CodeList::COUNTRIES, $code);
    }

    public static function language(?string $code): ?string
    {
        return CodeList::name(CodeList::LANGUAGES, $code);
    }
}
