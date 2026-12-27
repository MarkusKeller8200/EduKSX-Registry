<?php

namespace App\Transition\Form;

/**
 * Anlass, ein Formular nach einer Änderung nochmals zu prüfen (#691, Auflagen 1900–1902): neutral, ohne Quelle, Feld oder
 * Wert. Gespeichert in `transition_forms.review_cause`, geleert beim Prüfen und Zurücknehmen.
 */
enum ReviewCause: string
{
    /** Rückfrage der Sek-Verwaltung */
    case Query = 'query';
    /** ohne Rückfrage wieder geöffnet oder Personalien nach der Prüfung geändert */
    case Change = 'change';

    public function label(): string
    {
        return match ($this) {
            self::Query => 'Rückfrage',
            self::Change => 'Nachträgliche Änderung',
        };
    }
}
