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
        'school.too_long' => 'Schulhaus ist länger als 120 Zeichen.',
        'class.missing' => 'Klasse fehlt.',
        'class.too_long' => 'Klasse ist länger als 40 Zeichen.',
        'family_name.missing' => 'Name fehlt.',
        'family_name.too_long' => 'Name ist länger als 100 Zeichen.',
        'given_name.missing' => 'Vorname fehlt.',
        'given_name.too_long' => 'Vorname ist länger als 100 Zeichen.',
        'birth_year.missing' => 'Jahrgang fehlt.',
        'birth_year.invalid' => 'Jahrgang ist kein Jahr und kein Datum.',
        'birth_year.implausible' => 'Jahrgang passt nicht zur 6. Klasse dieser Runde.',
        'external_ref.too_long' => 'Externe ID ist länger als 64 Zeichen.',
        'external_ref.ahv_not_allowed' => 'Externe ID sieht aus wie eine AHV-Nummer; diese wird nicht übernommen.',
        'teacher_family_name.missing' => 'Name der Klassenlehrperson fehlt.',
        'teacher_family_name.too_long' => 'Name der Klassenlehrperson ist länger als 100 Zeichen.',
        'teacher_given_name.missing' => 'Vorname der Klassenlehrperson fehlt.',
        'teacher_given_name.too_long' => 'Vorname der Klassenlehrperson ist länger als 100 Zeichen.',
        'teacher_phone.too_long' => 'Telefon der Klassenlehrperson ist länger als 40 Zeichen.',
        'teacher_email.missing' => 'E-Mail der Klassenlehrperson fehlt.',
        'teacher_email.invalid' => 'E-Mail der Klassenlehrperson ist ungültig.',
        'row.column_count' => 'Die Zeile hat weniger Spalten als die Kopfzeile.',
        // Abweichungen gegenüber einem früheren Import (nur Hinweis, nichts wird überschrieben)
        'family_name.changed' => 'Name weicht vom früheren Import ab.',
        'given_name.changed' => 'Vorname weicht vom früheren Import ab.',
        'birth_year.changed' => 'Jahrgang weicht vom früheren Import ab.',
        'class.changed' => 'Klasse weicht vom früheren Import ab.',
        'school.changed' => 'Schulhaus weicht vom früheren Import ab.',
        'teacher_email.changed' => 'Klassenlehrperson weicht vom früheren Import ab.',
    ];

    public static function message(string $code): string
    {
        if (isset(self::MESSAGES[$code])) {
            return self::MESSAGES[$code];
        }
        // allgemeiner Text für neue Felder der zentralen Feldliste
        [$field, $problem] = array_pad(explode('.', $code, 2), 2, '');
        $label = ImportFields::FIELDS[$field]['label'] ?? $field;

        return match ($problem) {
            'missing' => $label.' fehlt.',
            'too_long' => $label.' ist zu lang.',
            'invalid' => $label.' ist ungültig.',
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
