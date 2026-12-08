<?php

namespace App\Transition\Form;

use App\Models\TransitionForm;

/**
 * Prüfstand eines Formulars durch die Sek-Verwaltung (#113, Plan P1 E4), berechnet statt gespeichert (Auflage 12):
 * «geprüft» ⇔ abgeschlossen und reviewed_at >= submitted_at; «Rückfrage» ⇔ wieder geöffnet und noch nicht erneut
 * abgeschlossen; sonst «ungeprüft». Erneutes Abschliessen macht eine Prüfung damit von selbst ungültig.
 * «none»: noch kein abgeschlossenes Formular (kein Prüfstand).
 */
enum ReviewState: string
{
    case None = 'none';
    case Unreviewed = 'unreviewed';
    case Reviewed = 'reviewed';
    case Query = 'query';

    public static function of(?TransitionForm $form): self
    {
        if ($form === null) {
            return self::None;
        }
        if ($form->submitted_at === null) {
            return $form->reopened_at !== null ? self::Query : self::None;
        }

        return $form->reviewed_at !== null && $form->reviewed_at->greaterThanOrEqualTo($form->submitted_at)
            ? self::Reviewed
            : self::Unreviewed;
    }

    public function label(): string
    {
        return match ($this) {
            self::None => 'Noch nicht abgeschlossen',
            self::Unreviewed => 'Ungeprüft',
            self::Reviewed => 'Geprüft',
            self::Query => 'Rückfrage',
        };
    }
}
