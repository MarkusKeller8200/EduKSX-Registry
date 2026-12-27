<?php

namespace App\Transition\Form;

use App\Models\TransitionForm;

/**
 * Prüfstatus eines Formulars durch die Sek-Verwaltung (#113, Plan P1 E4; fünf Status #691), berechnet statt gespeichert
 * (Auflage 12): «geprüft» ⇔ abgeschlossen und reviewed_at gesetzt; «mit Rückfrage» ⇔ wieder geöffnet und noch nicht
 * erneut abgeschlossen; sonst nach dem Anlass ({@see ReviewCause}) «Antwort erhalten», «erneut prüfen» oder «ungeprüft».
 * Wiederöffnen leert die Prüfung in derselben Transaktion ({@see FormReopener}), erneutes Abschliessen ist damit nie
 * geprüft (kein Zeitvergleich, der in derselben Sekunde versagt).
 * «none»: noch kein abgeschlossenes Formular (kein Prüfstatus).
 */
enum ReviewState: string
{
    case None = 'none';
    case Unreviewed = 'unreviewed';
    case Answered = 'answered';
    case Changed = 'changed';
    case Query = 'query';
    case Reviewed = 'reviewed';

    /** Bearbeitungsstand: was die Verwaltung prüfen muss zuerst, dann was bei der Klassenlehrperson liegt, dann Geprüftes */
    public const ORDER = [self::Answered, self::Changed, self::Unreviewed, self::Query, self::Reviewed];

    public static function of(?TransitionForm $form): self
    {
        if ($form === null) {
            return self::None;
        }
        if ($form->submitted_at === null) {
            return $form->reopened_at !== null ? self::Query : self::None;
        }
        if ($form->reviewed_at !== null) {
            return self::Reviewed;
        }

        return match ($form->review_cause) {
            ReviewCause::Query => self::Answered,
            ReviewCause::Change => self::Changed,
            null => self::Unreviewed,
        };
    }

    /** Wartet das Formular auf die Prüfung durch die Verwaltung? */
    public function pending(): bool
    {
        return in_array($this, [self::Unreviewed, self::Answered, self::Changed], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::None => 'Noch nicht abgeschlossen',
            self::Unreviewed => 'Ungeprüft',
            self::Answered => 'Antwort erhalten',
            self::Changed => 'Erneut prüfen',
            self::Query => 'Mit Rückfrage',
            self::Reviewed => 'Geprüft',
        };
    }
}
