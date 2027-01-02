<?php

namespace App\Transition\Parents;

use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Parents\Slots\AppointmentSight;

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
        // Listen haben alles schon geladen (keine Abfragen je Person)
        if ($student->relationLoaded('guardians') && $student->relationLoaded('parentAccesses')) {
            return $student->contact_protected_at !== null
                || $student->guardians->contains(fn (TransitionGuardian $g): bool => $g->no_delivery_at !== null)
                || $student->parentAccesses->contains(fn (ParentAccess $a): bool => $a->no_access_at !== null);
        }

        return TransitionStudent::query()->whereKey($student->id)->whereNotNull('contact_protected_at')->exists()
            || TransitionGuardian::query()->where('transition_student_id', $student->id)->whereNotNull('no_delivery_at')->exists()
            || ParentAccess::query()->where('transition_student_id', $student->id)->whereNotNull('no_access_at')->exists();
    }

    /**
     * Aufrufen, sobald einer der drei Vermerke gesetzt ist, und bevor er mit einer Person gelöscht wird: Was der Schutz dauerhaft
     * ändert, geschieht hier (Auflagen 2699, 2725, 2735).
     */
    public static function imposed(string $studentId): void
    {
        $student = TransitionStudent::query()->find($studentId);
        if ($student === null || ! self::applies($student)) {
            return;
        }
        DeliveredState::keepProtection($studentId);
        AppointmentSight::restrict($studentId);
    }

    /**
     * Dieselbe Regel für viele Kinder, mit je einer Abfrage.
     *
     * @param  array<array-key, mixed>  $ids
     * @return array<string, true>
     */
    public static function among(array $ids): array
    {
        return array_fill_keys(array_map('strval', array_merge(
            TransitionStudent::query()->whereIn('id', $ids)->whereNotNull('contact_protected_at')->pluck('id')->all(),
            TransitionGuardian::query()->whereIn('transition_student_id', $ids)->whereNotNull('no_delivery_at')->pluck('transition_student_id')->all(),
            ParentAccess::query()->whereIn('transition_student_id', $ids)->whereNotNull('no_access_at')->pluck('transition_student_id')->all(),
        )), true);
    }
}
