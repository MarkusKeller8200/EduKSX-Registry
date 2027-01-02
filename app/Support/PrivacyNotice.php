<?php

namespace App\Support;

use App\Transition\SubjectAccess\SubjectAccessTexts;

/**
 * Angaben für die Seite `/datenschutz` (#397, W6): Zweck, Rechtsgrundlage und Löschfrist kommen aus denselben Texten wie die Auskunft
 * ({@see SubjectAccessTexts}), damit beide übereinstimmen. Neue Kategorie der Auskunft? Hier einordnen, sonst scheitert PublicPagesTest.
 * Ohne Personendaten.
 */
final class PrivacyNotice
{
    /**
     * Fassung der Texte auf `/datenschutz` (#924), auch auf der Kurzfassung für Eltern. Ändert sich der Inhalt, Version und Datum anpassen:
     * erste Zahl bei neuem Zweck, neuen Angaben oder Empfängern, sonst die zweite. PublicPagesTest erinnert daran.
     * Eigene Löschfristen einer Instanz (Konfiguration) ändern die Fassung nicht.
     */
    public const VERSION = '3.0';

    /** Letzte Änderung des Inhalts */
    public const UPDATED = '2027-01-02';

    /** Überschrift der Gruppe → Kategorie der Auskunft → Bezeichnung auf der Seite */
    public const GROUPS = [
        'Angaben zum Kind' => [
            'master' => 'Name, Geburtsdatum, Klasse und Schulhaus', 'personal' => 'Adresse und Kontakt', 'languages' => 'Sprachen', 'origins' => 'Heimatort und Staatsangehörigkeit',
            'details' => 'Weitere Angaben, zum Beispiel Geschlecht', 'ahv' => 'AHV-Nummer', 'special_details' => 'Besondere Angaben', 'special_needs' => 'Sonderpädagogische Massnahmen', 'delivered' => 'Liste der Primarschule über ihre Lieferung',
        ],
        'Angaben zu den Eltern' => [
            'guardians' => 'Name, Adresse und Kontakt', 'parent_access' => 'Elternzugang', 'parent_reports' => 'Gemeldete Korrekturen', 'parent_pending' => 'Noch nicht bestätigte Eingaben', 'waiver' => 'Verzicht auf einen Termin',
            'parent_mail' => 'Entscheid per E-Mail', 'wishes' => 'Wünsche zur Einteilung',
        ],
        'Gespräche und Entscheide' => [
            'form' => 'Übertrittsformular', 'provisional' => 'Voraussichtliche Zuteilung', 'preliminary' => 'Rückmeldung vor dem Gespräch', 'appointment' => 'Gesprächstermin',
            'attendance' => 'Anwesenheit am Gespräch',
            'placement' => 'Zuteilungsentscheid', 'second_talk' => 'Zweites Gespräch', 'second_talk_request' => 'Anfrage für ein zweites Gespräch', 'hearing' => 'Anhörung vor der Schulpflege',
            'board' => 'Entscheid der Schulpflege und Rekurs', 'class_assignment' => 'Einteilung in Schulhaus und Klasse',
        ],
        'Unterschriften und Dokumente' => [
            'signatures' => 'Digitale Unterschrift', 'onsite_signatures' => 'Unterschrift vor Ort', 'signed_documents' => 'Unterschriebene Dokumente', 'scans' => 'Eingelesene Papierformulare',
            'escola' => 'Ablage im Dossier der Schule',
        ],
        'Schullaufbahn in der Sekundarschule' => [
            'person' => 'Name und Geburtsdatum', 'career' => 'Eintritt, Wechsel und Austritt', 'career_measures' => 'Sonderpädagogische Massnahmen', 'restriction' => 'Eingeschränkte Bearbeitung',
        ],
    ];

    /** Kategorien mit gleichem Inhalt wie eine andere */
    public const SAME = ['guardian' => 'guardians'];

    /** @return array{version: string, updated: string} */
    public static function edition(): array
    {
        return ['version' => self::VERSION, 'updated' => self::UPDATED];
    }

    /** @return array{edition: array{version: string, updated: string}, groups: list<array{title: string, items: list<array{label: string, purpose: string, legal_basis: string, retention: string}>}>, staff: array{teacher_months: int, log_days: int, log_years: int}, earlier: string, provisional: string, contact: string, school_url: string|null, glossary: string|null} */
    public static function props(): array
    {
        return [
            'edition' => self::edition(),
            'groups' => array_map(fn (string $title, array $items): array => ['title' => $title, 'items' => array_map(
                fn (string $key, string $label): array => ['label' => $label] + SubjectAccessTexts::for($key), array_keys($items), $items)],
                array_keys(self::GROUPS), self::GROUPS),
            'staff' => ['teacher_months' => (int) config('registry.retention.teachers_months_after_cutoff'), 'log_days' => (int) config('eduksx.security_log.retention_days'),
                'log_years' => intdiv((int) config('eduksx.security_log.retention.roles'), 365)],
            'earlier' => SubjectAccessTexts::earlierNotice(),
            'provisional' => SubjectAccessTexts::PROVISIONAL_NOTICE,
            'contact' => RegistrySettings::privacyContact(),
            'school_url' => RegistrySettings::privacyUrl(),
            'glossary' => config('registry.glossary.enabled') ? (string) parse_url((string) config('registry.glossary.origin'), PHP_URL_HOST) : null,
        ];
    }
}
