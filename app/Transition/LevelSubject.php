<?php

namespace App\Transition;

/**
 * Fach mit Anforderungsstufen (Niveaufach) nach den VSA-Formularen ZE1/ZE2 (KONZEPT-MANDANTEN § 5, #124). Welche
 * Fächer eine Schule führt, steht im Sek-Modell; Reihenfolge wie auf den Formularen.
 */
enum LevelSubject: string
{
    case Mathematics = 'mathematics';
    case German = 'german';
    case French = 'french';
    case English = 'english';

    public function label(): string
    {
        return match ($this) {
            self::Mathematics => 'Mathematik',
            self::German => 'Deutsch',
            self::French => 'Französisch',
            self::English => 'Englisch',
        };
    }
}
