<?php

namespace App\Transition\Import;

/**
 * Fehler- und Abweichungscodes des Imports mit Text für Vorschau und Fehlerliste. Codes und Texte enthalten nie
 * Werte aus der Datei (Datenschutz-Auflage 23: Fehlerliste ohne Namen).
 */
final class ImportErrors
{
    private const MESSAGES = [
        'school.missing' => 'Schulhaus fehlt.',
        'class.missing' => 'Klasse fehlt.',
        'family_name.missing' => 'Name fehlt.',
        'family_name.too_long' => 'Name ist länger als 100 Zeichen.',
        'given_name.missing' => 'Vorname fehlt.',
        'given_name.too_long' => 'Vorname ist länger als 100 Zeichen.',
        'born_on.missing' => 'Geburtsdatum fehlt.',
        'born_on.invalid' => 'Geburtsdatum ist kein gültiges Datum (TT.MM.JJJJ).',
        'born_on.implausible' => 'Geburtsdatum passt nicht zur 6. Klasse dieser Einschulung.',
        'social_security_number.invalid' => 'Hinweis: AHV-Nummer hat nicht das Format 756.xxxx.xxxx.xx und wird nicht übernommen (BISTA).',
        'social_security_number.check_digit' => 'Hinweis: Prüfziffer der AHV-Nummer stimmt nicht; bitte prüfen; korrigieren kann die Schulverwaltung.',
        'nationality_code.unmapped' => 'Hinweis: Nationalität ohne bekannten Ländercode; der Wortlaut wird übernommen (BISTA prüfen).',
        'first_language_code.unmapped' => 'Hinweis: Erstsprache ohne bekannten Sprachcode; der Wortlaut wird übernommen (BISTA prüfen).',
        'isr.interpreted' => 'Hinweis: ISR-Angabe als «ja» gelesen; bitte prüfen.',
        'gender.invalid' => 'Hinweis: Geschlecht nicht erkannt (männlich/weiblich/divers) und nicht übernommen (BISTA).',
        'guardian1_relationship.invalid' => 'Hinweis: Beziehung der erziehungsberechtigten Person 1 nicht erkannt, als «erziehungsberechtigt» übernommen.',
        'guardian2_relationship.invalid' => 'Hinweis: Beziehung der erziehungsberechtigten Person 2 nicht erkannt, als «erziehungsberechtigt» übernommen.',
        'external_ref.too_long' => 'Externe ID ist länger als 64 Zeichen.',
        'external_ref.ahv_not_allowed' => 'Externe ID sieht aus wie eine AHV-Nummer; diese wird nicht übernommen.',
        'teacher_family_name.missing' => 'Name der Klassenlehrperson fehlt.',
        'teacher_family_name.too_long' => 'Hinweis: Name der Klassenlehrperson ist länger als 100 Zeichen und wird nicht übernommen.',
        'teacher_given_name.missing' => 'Vorname der Klassenlehrperson fehlt.',
        'teacher_given_name.too_long' => 'Hinweis: Vorname der Klassenlehrperson ist länger als 100 Zeichen und wird nicht übernommen.',
        'teacher_phone.too_long' => 'Hinweis: Telefon der Klassenlehrperson ist länger als 40 Zeichen und wird nicht übernommen.',
        'teacher_email.missing' => 'E-Mail der Klassenlehrperson fehlt.',
        'teacher_email.invalid' => 'Hinweis: E-Mail der Klassenlehrperson ist ungültig und wird nicht übernommen.',
        'row.column_count' => 'Die Zeile hat weniger Spalten als die Kopfzeile.',
        // Paket I2 (#159 Teil B): mindestens eine erziehungsberechtigte Person; Abgleich Schulhaus/Klasse/KLP
        'guardian.missing' => 'Keine erziehungsberechtigte Person angegeben (mindestens eine nötig).',
        'school.too_long' => 'Hinweis: Schulhaus ist länger als 120 Zeichen und wird nicht übernommen.',
        'class.too_long' => 'Hinweis: Klasse ist länger als 40 Zeichen und wird nicht übernommen; das Kind kommt unter «ohne Klasse».',
        'school.similar' => 'Hinweis: Schulhaus ähnlich wie ein bestehendes («!»); Vorschlag unten prüfen, sonst wird es neu angelegt.',
        'class.similar' => 'Hinweis: Klasse ähnlich wie eine bestehende («!»); Vorschlag unten prüfen, sonst wird sie neu angelegt.',
        'class.no_school' => 'Hinweis: Klasse ohne Schulhaus und ohne passende bestehende Klasse; das Kind kommt unter «ohne Klasse».',
        'class.ambiguous' => 'Hinweis: Klasse ohne Schulhaus passt auf mehrere Klassen; das Kind kommt unter «ohne Klasse».',
        'teacher.similar' => 'Hinweis: Klassenlehrperson nur ähnlich gefunden («!»); Vorschlag unten prüfen, sonst ohne Klassenlehrperson.',
        'teacher.ambiguous' => 'Hinweis: Klassenlehrperson passt auf mehrere Lehrpersonen der Schulgemeinde; keine Zuordnung.',
        'teacher.not_found' => 'Hinweis: Klassenlehrperson nicht gefunden; ohne E-Mail wird keine neue angelegt.',
        'teacher.incomplete' => 'Hinweis: Klassenlehrperson mit E-Mail, aber ohne Name und Vorname; es wird keine neue angelegt.',
        // Abweichungen gegenüber einem früheren Import (nur Hinweis, nichts wird überschrieben)
        'family_name.changed' => 'Name weicht vom früheren Import ab.',
        'given_name.changed' => 'Vorname weicht vom früheren Import ab.',
        'born_on.changed' => 'Geburtsdatum weicht vom früheren Import ab.',
        'class.changed' => 'Klasse weicht vom früheren Import ab.',
        'school.changed' => 'Schulhaus weicht vom früheren Import ab.',
    ];

    public static function message(string $code): string
    {
        if (isset(self::MESSAGES[$code])) {
            return self::MESSAGES[$code];
        }
        // allgemeiner Text für neue Felder der zentralen Feldliste
        [$field, $problem] = array_pad(explode('.', $code, 2), 2, '');
        $label = ImportFields::label($field);

        return match ($problem) {
            'missing' => $label.' fehlt.',
            'too_long' => $label.' ist zu lang.',
            'invalid' => $label.' ist ungültig und wird nicht übernommen.',
            'unmapped' => 'Hinweis: '.$label.' ohne bekannten Code; der Wortlaut wird übernommen.',
            'changed' => $label.' weicht vom früheren Import ab.',
            default => $label.': Wert wird nicht übernommen ('.$problem.').',
        };
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::MESSAGES);
    }
}
