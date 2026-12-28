<?php

namespace App\Transition\Parents;

use App\Models\ParentAccess;
use App\Models\TransitionTeacher;
use App\Transition\Parents\Access\LoginWithoutLetter;

/**
 * Gemeinsame Angaben der Seiten des Elternzugangs (#838, U120): Kopf mit Vornamen des Kindes und Schuljahr, Kontakt zur
 * Klassenlehrperson. Nie Nachname, Klasse oder Schule (Auflage 737).
 */
final class ParentPortal
{
    /** @return array{given_name: string, school_year: string} */
    public static function header(ParentAccess $access): array
    {
        $student = $access->student;

        return ['given_name' => trim($student->given_name), 'school_year' => $student->round->schoolYearLabel('lang')];
    }

    /**
     * Klassenlehrpersonen des Kindes mit Name und dienstlicher E-Mail-Adresse, nie Telefon oder Notiz (Auflage 2210). Ohne Brief
     * (#745) null: Dort weist nur das Postfach aus, und wer unterrichtet, verrät die Klasse.
     *
     * @return list<array{name: string, email: string}>|null
     */
    public static function teachers(ParentAccess $access): ?array
    {
        if (LoginWithoutLetter::applies($access)) {
            return null;
        }

        return array_values($access->student->transitionClass->teachers
            ->sortBy(fn (TransitionTeacher $t): string => $t->family_name.' '.$t->given_name)
            ->map(fn (TransitionTeacher $t): array => ['name' => trim($t->given_name.' '.$t->family_name), 'email' => $t->email])
            ->all());
    }
}
