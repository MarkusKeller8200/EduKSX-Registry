<?php

namespace App\Transition\Parents;

use App\Models\ParentAccess;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Support\PrivacyNotice;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\LoginWithoutLetter;

/**
 * Gemeinsame Angaben der Seiten des Elternzugangs (#838, U120): Kopf mit Vornamen des Kindes und Schuljahr, Kontakt zur
 * Klassenlehrperson. Nie Nachname, Klasse oder Schule (Auflage 737).
 */
final class ParentPortal
{
    /**
     * Angaben der Seite «Datenschutz in Kürze» (#891): nur Funktionsangaben der Schule.
     *
     * @return array{school: array{name: string, office: string, street: string, locality: string, phone: string, email: string, website: string}, contact: string, schoolUrl: string|null, notice: array{version: string, updated: string}}
     */
    public static function privacy(): array
    {
        $school = RegistrySettings::schoolContact();

        return ['school' => $school, 'contact' => RegistrySettings::privacyContact() ?: $school['email'],
            'schoolUrl' => RegistrySettings::privacyUrl(), 'notice' => PrivacyNotice::edition()];
    }

    /** @return array{given_name: string, school_year: string} */
    public static function header(ParentAccess $access): array
    {
        $student = $access->student;

        return ['given_name' => trim($student->given_name), 'school_year' => $student->round->schoolYearLabel('lang')];
    }

    /**
     * Klassenlehrpersonen des Kindes mit Name und dienstlicher E-Mail-Adresse, nie Telefon oder Notiz (Auflage 2210). Ohne Brief
     * (#745) null: Dort weist nur das Postfach aus, und wer unterrichtet, verrät die Klasse. Bei geschützten Kontaktangaben leer (#884).
     *
     * @return list<array{name: string, email: string}>|null
     */
    public static function teachers(ParentAccess $access): ?array
    {
        if (LoginWithoutLetter::applies($access)) {
            return null;
        }
        // leer wie bei einer Klasse ohne zugeteilte Lehrperson, der Schutz bleibt unerkannt (Auflage 2214)
        if (ContactProtection::applies($access->student)) {
            return [];
        }

        return array_values($access->student->transitionClass->teachers
            ->sortBy(fn (TransitionTeacher $t): string => $t->family_name.' '.$t->given_name)
            ->map(fn (TransitionTeacher $t): array => ['name' => trim($t->given_name.' '.$t->family_name), 'email' => $t->email])
            ->all());
    }

    /**
     * Ort eines Gesprächs oder freien Termins; bei geschützten Kontaktangaben null (#884, Auflage 2242): Er ist meist das Schulhaus. Den Schutz
     * verrät die Seite nicht, der Ort fehlt auch sonst, wenn keiner eingetragen ist.
     */
    public static function place(TransitionStudent $student, ?string $place): ?string
    {
        return $place === null || ContactProtection::applies($student) ? null : $place;
    }
}
