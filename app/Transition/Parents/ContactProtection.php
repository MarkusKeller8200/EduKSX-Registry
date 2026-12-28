<?php

namespace App\Transition\Parents;

use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;

/**
 * Schutz der Kontaktangaben (#841, U121, Auflage 2214): Adresse, Telefon, E-Mail und Notfallkontakte des Kindes und die Angaben der
 * anderen erziehungsberechtigten Person bleiben im Elternzugang für alle verborgen, sobald die Verwaltung das Kind schützt oder bei
 * einer Person «keine Zustellung» oder «kein Elternzugang» vermerkt ist. Diese Vermerke tragen keinen Grund und können ein
 * Kontaktverbot bedeuten; im Zweifel gilt darum der Schutz. Bei jeder Anfrage geprüft, nach aussen nie erkennbar.
 */
final class ContactProtection
{
    public static function applies(TransitionStudent $student): bool
    {
        return TransitionStudent::query()->whereKey($student->id)->whereNotNull('contact_protected_at')->exists()
            || TransitionGuardian::query()->where('transition_student_id', $student->id)->whereNotNull('no_delivery_at')->exists()
            || ParentAccess::query()->where('transition_student_id', $student->id)->whereNotNull('no_access_at')->exists();
    }
}
