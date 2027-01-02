<?php

namespace App\Escola\Lists;

use App\Transition\Import\ImportFields;
use App\Transition\Import\ImportGroups;

/**
 * Positivliste der Spalten aus Escola (#896, Entscheid Projektverantwortliche:r 29.12.2026: alle Angaben wie beim Import
 * ab Datei, U42). Die Namen sind so gewählt, dass der Import jede Spalte sicher zuordnet. Alles andere wird verworfen und
 * nur mit seinem Namen gemeldet. Gleiche Liste wie im Vertrag mit EduKSX-Connectors.
 */
final class EscolaListColumns
{
    private const STUDENT = [
        'S_Name', 'S_Vorname', 'S_Geburtsdatum', 'Escola-ID', 'S_AHV-Nummer', 'S_Geschlecht', 'S_Nationalität', 'S_Erstsprache',
        'S_Umgangssprache', 'S_Anrede', 'S_Titel', 'S_Rufname', 'S_Vornamen', 'S_E-Mail', 'S_Telefon mobil', 'S_Telefon privat',
        'S_Adressart', 'S_Strasse', 'S_PLZ', 'S_Ort', 'S_Land', 'S_Herkunftsland', 'S_Heimatort', 'S_Zuzugsdatum', 'S_Bildverwendung',
        'Schulhaus', 'Klasse', 'Klassenlehrplan', 'Abteilung', 'Lehrplanstatus', 'Lehrperson', 'Externe Schule', 'Eintrittsdatum',
        'Eintritt Kindergarten', 'Schulort Vorjahr', 'BISTA-Code',
        'Notfallnummer 1', 'Notfallperson 1', 'Notfallnummer 2', 'Notfallperson 2',
        'ISR', 'Konfession', 'Beschwerden', 'Allergien', 'Medikamente', 'Bemerkungen', 'Ernährungsform', 'Schweinefleisch-Verzicht',
        'Lebensmittel-Allergien', 'Bemerkungen Ernährung',
        'KLP Name', 'KLP Vorname', 'KLP Telefon', 'KLP E-Mail',
    ];

    private const GUARDIAN = [
        'Beziehung', 'Name', 'Vorname', 'E-Mail', 'Mobile', 'Anrede', 'Titel', 'Rufname', 'Vornamen', 'Geschlecht', 'Geburtsdatum',
        'Telefon privat', 'Telefon Geschäft', 'E-Mail Geschäft', 'c/o', 'Strasse', 'PLZ', 'Ort', 'Adressart', 'Sorgeberechtigt',
        'Korrespondenzberechtigt',
    ];

    /** Stufe des Kindes: nur zum Weglassen anderer Stufen, kommt nie in den Import */
    public const GRADE = 'Stufe';

    /** Feldgruppen, die nur mit ausdrücklicher Wahl geladen werden (Auflage 2281, KONZEPT-PLATTFORM CP6, #1058) */
    public const OPTIONAL = ['social_security_number', 'special_details'];

    /** @return list<string> */
    public static function all(): array
    {
        return [...self::STUDENT, ...self::guardian('A'), ...self::guardian('B')];
    }

    /** @return list<string> Spalten einer erziehungsberechtigten Person («A» oder «B»), gleiche Reihenfolge */
    public static function guardian(string $prefix): array
    {
        return array_map(fn (string $name): string => $prefix.'_'.$name, self::GUARDIAN);
    }

    /**
     * Spalten ohne die nicht gewählten Feldgruppen.
     *
     * @param  list<string>  $without  Schlüssel aus {@see self::OPTIONAL}
     * @return list<string>
     */
    public static function requested(array $without): array
    {
        $closed = array_flip(ImportGroups::fields($without));
        $all = self::all();
        $map = array_flip(array_filter(ImportFields::suggest($all, null), fn (?int $index): bool => $index !== null));

        return array_values(array_filter($all, fn (string $column, int $index): bool => ! isset($closed[$map[$index] ?? '']), ARRAY_FILTER_USE_BOTH));
    }
}
