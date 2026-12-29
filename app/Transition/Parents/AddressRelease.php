<?php

namespace App\Transition\Parents;

use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;

/**
 * Haken «Darf die Adresse des Kindes im Elternzugang sehen» je erziehungsberechtigte Person (#874, U124, Auflage 2229): setzt nur die
 * Schulverwaltung der Primarschule, Vorgabe aus, ohne Grund. Er zeigt nur Strasse, PLZ und Ort, nur zum Lesen
 * ({@see Details\DetailRights}); Briefe und Formulare ändern sich nicht. Der Schutz der Kontaktangaben geht immer vor. Der Haken fällt
 * weg, wenn sich die Adresse des Kindes oder die Person ändert oder das Kind geschützt wird.
 */
final class AddressRelease
{
    public static function set(TransitionGuardian $guardian, bool $released, ?Actor $actor = null): bool
    {
        if (($guardian->address_released_at !== null) === $released) {
            return false;
        }
        $guardian->forceFill(['address_released_at' => $released ? now() : null])->save();
        SecurityLog::record('guardian.address_released', Organization::id(), [
            'student_id' => $guardian->transition_student_id, 'guardian_id' => $guardian->id, 'set' => $released,
        ], actor: $actor);

        return true;
    }

    public static function forget(TransitionStudent $student): void
    {
        $count = TransitionGuardian::query()->where('transition_student_id', $student->id)->whereNotNull('address_released_at')
            ->toBase()->update(['address_released_at' => null]);
        if ($count > 0) {
            SecurityLog::record('guardian.address_released', Organization::id(), ['student_id' => $student->id, 'set' => false]);
        }
    }
}
