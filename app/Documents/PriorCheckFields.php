<?php

namespace App\Documents;

/**
 * Angaben für die Vorabkontrolle und Datenschutz-Folgenabschätzung (#1070, AD123). Der Schlüssel ist zugleich der Platzhalter der Vorlage
 * `vorabkontrolle`; zu jeder Angabe in `DATA` gehören Auswahl und Begründung, daraus entsteht `vk_angabe_…`. Nur Funktionen, keine Namen.
 *
 * @phpstan-type Field array{section: string, label: string, hint: string, type: string, max: int, example: string, default?: string}
 */
final class PriorCheckFields
{
    public const TEXT = 'text';

    public const LINES = 'lines';

    /** genutzt oder aus */
    public const FUNCTION = 'function';

    /** erfassen oder weglassen */
    public const CAPTURE = 'capture';

    /** Auswahl => [Wert => Beschriftung] */
    public const CHOICES = [
        self::FUNCTION => ['used' => 'genutzt', 'off' => 'aus'],
        self::CAPTURE => ['capture' => 'erfassen', 'omit' => 'weglassen'],
    ];

    public const SECTIONS = [
        'project' => 'Zuständigkeit und Vorhaben',
        'functions' => 'Genutzte Funktionen',
        'data' => 'Begründung je Angabe',
        'rules' => 'Regeln der Schule',
        'security' => 'Informationssicherheit',
        'own' => 'Eigene Themen der Schule',
    ];

    /** @var array<string, array{0: string, 1: string}> Angabe => [Beschriftung, Vorschlag der Begründung] */
    public const DATA = [
        'ahv' => ['AHV-Nummer', 'Schulstatistik, Übergabe an die Schulverwaltungssoftware (CMI, Escola), Kontrolle der Richtigkeit durch Klassenlehrperson und Erziehungsberechtigte, auch auf Papier.'],
        'nationalitaet' => ['Nationalität', 'Pflichtangabe der Schulstatistik.'],
        'erstsprache' => ['Erstsprache', 'Pflichtangabe der Schulstatistik, Sprachförderung, Übersetzung bei Elterngesprächen.'],
        'sonderschulung' => ['Integrierte Sonderschulung', 'Pflichtangabe der Schulstatistik, Planung der Förderung.'],
        'gesundheit' => ['Allergien, Medikamente, Beschwerden', 'Sicherheit des Kindes im Unterricht, in Lagern und im Notfall.'],
        'ernaehrung' => ['Lebensmittel-Allergien, Ernährungsform', 'Verpflegung in Hauswirtschaft, Mittagstisch und Lagern.'],
        'schweinefleisch' => ['Verzicht auf Schweinefleisch', 'Verpflegung in Hauswirtschaft, Mittagstisch und Lagern.'],
        'konfession' => ['Konfession', ''],
        'bemerkungen' => ['Bemerkungen (Freitext)', 'Hinweise, für die kein Feld besteht.'],
        'wuensche' => ['Zuteilungswünsche der Eltern', 'Wünsche bei der Einteilung der Klassen berücksichtigen.'],
    ];

    /** Platzhalter, deren Text aus Auswahl oder Bestand entsteht: [Beschreibung, Beispiel] */
    private const DERIVED = [
        'vk_gemeinden' => ['Namen der Primarschulgemeinden', 'Musterhausen, Musterdorf und Mustertal'],
        'vk_gemeinden_zahl' => ['Anzahl Primarschulgemeinden', '3'],
    ];

    /** Platzhalter aus dem Betriebsvertrag */
    public const CONTRACT = ['traegerschaft', 'behoerde', 'firma', 'beauftragte_schule', 'beauftragte_firma'];

    private const NO_NAMES = 'Nur Funktionen, keine Namen.';

    /** @return array<string, Field> */
    public static function all(): array
    {
        $text = fn (string $section, string $label, string $example, string $hint = '', ?string $default = null, string $type = self::TEXT, int $max = 200): array => [
            'section' => $section, 'label' => $label, 'hint' => $hint, 'type' => $type, 'max' => $max, 'example' => $example,
        ] + ($default === null ? [] : ['default' => $default]);
        $lines = fn (string $section, string $label, string $example, string $hint = '', ?string $default = null): array => $text($section, $label, $example, $hint, $default, self::LINES, 1500);
        $function = fn (string $label, string $example = 'aus'): array => $text('functions', $label, $example, type: self::FUNCTION, max: 10);

        $fields = [
            'vk_kontakt' => $text('project', 'Kontakt für die Datenschutzbeauftragte', 'Leitung Schulverwaltung', self::NO_NAMES, 'Leitung Schulverwaltung'),
            'vk_meldung' => $text('project', 'Zeitpunkt der Meldung', 'mit den fertigen Unterlagen', 'Beim ersten Kontakt nach der Dauer fragen.', 'mit den fertigen Unterlagen'),
            'vk_bisher' => $text('project', 'Bisheriges Verfahren', 'Excel-Listen, Papier und E-Mail'),
            'vk_kinder' => $text('project', 'Anzahl Kinder pro Jahrgang', 'rund 100', 'Ungefähr, zum Beispiel «rund 100».', max: 50),
            'vk_beginn' => $text('project', 'Erster Übertritt auf das Schuljahr', '2027/28', max: 20),
            'vk_schulverwaltung' => $text('project', 'Schulverwaltung der Sekundarschule', 'Muster Schulverwaltung, als Datei.', 'Produkt und Weg: als Datei oder über eine Schnittstelle.'),
            'vk_mail' => $text('project', 'Versand der E-Mails', 'Muster Mail AG, Schweiz, nur Versand.', 'Anbieter, Land und ob Antworten möglich sind.'),
            'vk_f_signatur' => $function('Digitale Unterschrift'),
            'vk_f_schnittstelle' => $function('Schnittstelle zur Schulverwaltung'),
            'vk_f_eltern' => $function('Online-Zugang für Eltern'),
            'vk_f_entscheidmail' => $function('Zuteilungsentscheid per E-Mail'),
            'vk_f_klassen' => $function('Klasseneinteilung', 'genutzt'),
            'vk_f_laufbahn' => $function('Schullaufbahn'),
        ];
        foreach (self::DATA as $key => [$label, $reason]) {
            $fields['vk_d_'.$key] = $text('data', $label, 'erfassen', type: self::CAPTURE, max: 10);
            $fields['vk_g_'.$key] = $text('data', 'Begründung: '.$label, $reason, $reason === '' ? 'Aufgabe und Rechtsgrundlage nennen. Im Zweifel weglassen.' : '', $reason, max: 500);
        }

        return $fields + [
            'vk_listenangaben' => $lines('rules', 'Wozu braucht es die weiteren Angaben der Liste?', 'Aufnahme in die Schule und Kontakt im Notfall.', 'Geschlecht, Herkunft, Umgangssprache, Zuzugsdatum, Bildverwendung, bisherige Schullaufbahn, Sorgerecht, Notfallkontakte.'),
            'vk_recht_foerderung' => $lines('rules', 'Rechtsgrundlage der Fördermassnahmen', 'Volksschulgesetz und Verordnung über die sonderpädagogischen Massnahmen, Bestimmungen durch die Schule geprüft.', 'Genaue Bestimmungen nennen.', 'Volksschulgesetz und Verordnung über die sonderpädagogischen Massnahmen (VSM)'),
            'vk_foerder_weg' => $lines('rules', 'Wie gelangen Fördermassnahmen in die Registry?', 'auf Papier.', 'Auf Papier oder mit einem zweiten Faktor, der nicht vom Postfach abhängt.'),
            'vk_freitext' => $lines('rules', 'Was gehört in Freitexte und was nicht?', 'keine Diagnosen und keine Angaben zu Dritten.'),
            'vk_export' => $lines('rules', 'Ablage und Löschung von Exportdateien', 'geschützter Ordner der Schulverwaltung, Löschung nach der Übernahme.'),
            'vk_berichtigung' => $lines('rules', 'Massgebendes System und Weg für Berichtigungen', 'bis zum Abschluss die Registry, danach die Schulverwaltung.'),
            'vk_adresse' => $lines('rules', 'Briefe bei getrennten Haushalten', 'je Person ein eigener Brief ohne die andere Adresse.'),
            'vk_papier' => $lines('rules', 'Transport, Ablage und Vernichtung von Papier', 'persönliche Übergabe, abgeschlossener Schrank, Aktenvernichter.'),
            'vk_loeschkontrolle' => $text('rules', 'Wer kontrolliert vor der Löschung das Schülerdossier?', 'Leitung Schulverwaltung.', self::NO_NAMES),
            'vk_archiv' => $lines('rules', 'Aufbewahrung nach dem Übertritt und Archiv', 'Massgebendes kommt ins Schülerdossier; das Gemeindearchiv hat das bestätigt.'),
            'vk_elterntext' => $text('rules', 'Wer verteilt die Information an die Eltern?', 'durch die Primarschulen, vor der ersten Lieferung.'),
            'vk_standort' => $text('security', 'Standort der Server', 'Server der Schule bei der Muster Hosting AG, Schweiz'),
            'vk_trennung' => $text('security', 'Trennung von anderen Schulen', 'eigener Server, eigene Datenbank, eigene Schlüssel, eigener Sicherungsspeicher'),
            'vk_verbindung' => $text('security', 'Verbindung', 'verschlüsselt, keine Dienste Dritter dazwischen'),
            'vk_serverzugang' => $text('security', 'Zugang zum Server', 'nur über VPN und mit persönlichem Schlüssel'),
            'vk_protokolle' => $lines('security', 'Protokolle: Arten, Ort und Fristen', 'Zugriffe auf den Server 90 Tage auf dem Überwachungsserver; Sicherheitsprotokoll in der Registry.'),
            'vk_sicherung' => $text('security', 'Aufbewahrung der Sicherungen', 'höchstens 30 Tage, verschlüsselt.'),
            'vk_wiederherstellung' => $text('security', 'Letzte geübte Wiederherstellung', 'am 15.01.2027, erfolgreich.', 'Datum und Ergebnis.'),
            'vk_eigene' => $lines('own', 'Was ist an Ihrer Schule anders?', 'Keine eigenen Themen.', 'Digitale Unterschrift, Online-Zugang für Eltern und Schullaufbahn hier beschreiben, wenn genutzt: Datenfluss, Anbieter, Zugriff, Löschung. Je Thema: was es für Daten und Risiken bedeutet und welche Massnahme gilt. Gibt es keines: «Keine eigenen Themen.» Keine Namen.'),
        ];
    }

    /** @return list<string> eigene Platzhalter der Vorlage */
    public static function placeholders(): array
    {
        $own = array_filter(array_keys(self::all()), fn (string $key): bool => ! self::partOfData($key));

        return [...array_values($own), ...array_keys(self::DERIVED), ...array_map(fn (string $key): string => 'vk_angabe_'.$key, array_keys(self::DATA))];
    }

    /** @return array<string, array{0: string, 1: string}> Beschreibung und erfundenes Beispiel je Platzhalter */
    public static function descriptions(): array
    {
        $descriptions = self::DERIVED;
        foreach (self::all() as $key => $field) {
            $descriptions[$key] = [$field['label'], $field['example']];
        }
        foreach (self::DATA as $key => [$label, $reason]) {
            $descriptions['vk_angabe_'.$key] = [$label, $reason === '' ? self::OMITTED : $reason];
        }

        return $descriptions;
    }

    public const OMITTED = 'Wird nicht erfasst.';

    /** Auswahl und Begründung stehen nicht selbst im Dokument, sondern als `vk_angabe_…`. */
    private static function partOfData(string $key): bool
    {
        return str_starts_with($key, 'vk_d_') || str_starts_with($key, 'vk_g_');
    }
}
