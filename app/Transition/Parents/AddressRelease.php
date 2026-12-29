<?php

namespace App\Transition\Parents;

use App\Models\TransitionGuardian;
use App\Support\Organization;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;

/**
 * Haken «Darf die Adresse des Kindes im Elternzugang sehen» je erziehungsberechtigte Person (#874, U124, Auflage 2229): setzt nur die
 * Schulverwaltung der Primarschule, Vorgabe aus, ohne Grund. Er zeigt nur Strasse, PLZ und Ort, nur zum Lesen
 * ({@see Details\DetailRights}); Briefe und Formulare ändern sich nicht. Der Schutz der Kontaktangaben geht immer vor. Der Haken fällt
 * weg, wenn sich die Adresse des Kindes oder die Person ändert die Schulgemeinde wechselt oder ein Schutz gesetzt wird (auch «keine Zustellung» und «kein Elternzugang»).
 */
final class AddressRelease
{
    public static function set(TransitionGuardian $guardian, bool $released, ?Actor $actor = null): bool
    {
        if (($guardian->address_released_at !== null) === $released) {
            return false;
        }
        $guardian->forceFill(['address_released_at' => $released ? now() : null])->save();
        self::log($guardian->transition_student_id, $guardian->id, $released, $actor);

        return true;
    }

    /** Haken aller Personen des Kindes löschen, je Person mit Eintrag im Protokoll. */
    public static function forget(string $studentId): void
    {
        $guardians = TransitionGuardian::query()->where('transition_student_id', $studentId)->whereNotNull('address_released_at')->get();
        foreach ($guardians as $guardian) {
            self::set($guardian, false);
        }
    }

    public static function log(string $studentId, string $guardianId, bool $released, ?Actor $actor = null): void
    {
        SecurityLog::record('guardian.address_released', Organization::id(), [
            'student_id' => $studentId, 'guardian_id' => $guardianId, 'set' => $released,
        ], actor: $actor);
    }
}
