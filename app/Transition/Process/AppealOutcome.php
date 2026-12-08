<?php

namespace App\Transition\Process;

/**
 * Ergebnis des Rekurses gegen den Entscheid der Schulpflege (#66, U38). Gespeichert verschlüsselt
 * (placement_decisions.appeal_outcome, Datenschutz-Auflage 196), deshalb ohne CHECK: geprüft wird hier.
 */
enum AppealOutcome: string
{
    case Confirmed = 'confirmed';
    case Changed = 'changed';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => 'Entscheid der Schulpflege bestätigt',
            // Abteilung oder Anforderungsstufen (#124)
            self::Changed => 'Zuteilung geändert',
        };
    }
}
