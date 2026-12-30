<?php

namespace App\Transition\Import;

use App\Support\CodeList;

/**
 * Namen → Codes für Nationalität (ISO 3166 Alpha-2) und Erstsprache (ISO 639) beim Import (#159 Teil B, BISTA), aus {@see CodeList}.
 * Ein Name ohne Eintrag bleibt als Text erhalten und wird mit «Code nicht erkannt» gemeldet.
 */
final class CodeLists
{
    public static function country(string $value): ?string
    {
        return preg_match('/^[A-Za-z]{2}$/', trim($value)) === 1 ? strtoupper(trim($value)) : CodeList::code(CodeList::COUNTRIES, $value);
    }

    public static function language(string $value): ?string
    {
        return CodeList::code(CodeList::LANGUAGES, $value)
            ?? (preg_match('/^[A-Za-z]{2,3}$/', trim($value)) === 1 ? strtolower(trim($value)) : null);
    }
}
