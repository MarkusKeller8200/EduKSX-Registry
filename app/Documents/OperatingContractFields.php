<?php

namespace App\Documents;

/**
 * Angaben, die der Betriebsvertrag (#1061) zusätzlich zu den Einstellungen der Schule braucht. Der Schlüssel ist zugleich der Platzhalter der
 * Vorlage. Die Seite baut ihr Formular daraus; neue Felder gehören nur hierher und in den Vorlagentext.
 *
 * @phpstan-type Field array{section: string, label: string, hint: string, type: string, max: int, example: string, default?: string}
 */
final class OperatingContractFields
{
    public const TEXT = 'text';

    public const LINES = 'lines';

    /** ganze Zahl 1 bis 365 */
    public const NUMBER = 'number';

    /** Betrag in Franken */
    public const MONEY = 'money';

    public const SECTIONS = [
        'parties' => 'Vertragsparteien',
        'operation' => 'Betrieb und Beauftragte',
        'terms' => 'Fristen und Haftung',
        'fees' => 'Vergütung und Leistungszeiten',
    ];

    private const PROVIDER = 'Je Zeile ein Anbieter mit Aufgabe, Standort und was er sieht. Gibt es keinen: «keine».';

    /** @var array<string, Field> */
    public const FIELDS = [
        'traegerschaft' => ['section' => 'parties', 'label' => 'Trägerschaft der Schule', 'hint' => 'Rechtlicher Name, z. B. der Schulgemeinde.', 'type' => self::TEXT, 'max' => 150, 'example' => 'Sekundarschulgemeinde Musterhausen'],
        'behoerde' => ['section' => 'parties', 'label' => 'Behörde', 'hint' => 'Vertritt die Trägerschaft und genehmigt den Vertrag.', 'type' => self::TEXT, 'max' => 100, 'example' => 'Schulpflege', 'default' => 'Schulpflege'],
        'firma' => ['section' => 'parties', 'label' => 'Firma', 'hint' => 'Name und Rechtsform der Firma, welche die Registry betreibt.', 'type' => self::TEXT, 'max' => 150, 'example' => 'Muster Betrieb, Einzelfirma'],
        'firma_strasse' => ['section' => 'parties', 'label' => 'Strasse der Firma', 'hint' => '', 'type' => self::TEXT, 'max' => 100, 'example' => 'Musterweg 2'],
        'firma_plz_ort' => ['section' => 'parties', 'label' => 'PLZ und Ort der Firma', 'hint' => '', 'type' => self::TEXT, 'max' => 100, 'example' => '8888 Musterhausen'],
        'adresse_produktion' => ['section' => 'operation', 'label' => 'Adresse der Produktion', 'hint' => 'Ohne https://.', 'type' => self::TEXT, 'max' => 150, 'example' => 'registry.schule.example'],
        'adresse_test' => ['section' => 'operation', 'label' => 'Adresse des Tests', 'hint' => 'Ohne https://.', 'type' => self::TEXT, 'max' => 150, 'example' => 'registry-test.schule.example'],
        'beauftragte_schule' => ['section' => 'operation', 'label' => 'Direkt von der Schule beauftragt', 'hint' => self::PROVIDER, 'type' => self::LINES, 'max' => 2000, 'example' => "Muster Hosting AG: Server und Sicherung, Schweiz, technisch möglich\nMuster Mail AG: Versand der E-Mails, Schweiz, sieht Adressen und Inhalt"],
        'beauftragte_firma' => ['section' => 'operation', 'label' => 'Unterauftragnehmer der Firma', 'hint' => self::PROVIDER, 'type' => self::LINES, 'max' => 2000, 'example' => 'Muster Hosting AG: Überwachungsserver, Schweiz, nur IP-Adressen und Anmeldungen am Server'],
        'hilfsdienste' => ['section' => 'operation', 'label' => 'Hilfsdienste ohne Personendaten', 'hint' => self::PROVIDER, 'type' => self::LINES, 'max' => 2000, 'example' => 'Muster Code Inc.: Programmcode, USA, keine Personendaten', 'default' => "Cloudflare: Namensauflösung der Adressen und Zugang zu Verwaltungsseiten der Firma, USA und weltweites Netz; sieht DNS-Abfragen, nicht den Verkehr der Registry\nGitHub: Programmcode, Einstellungen und verschlüsselte Zugangsdaten, USA\n1Password: Aufbewahrung der Schlüssel, Kanada und USA; nur verschlüsselt\nAnthropic: KI-Werkzeug der Firma für Entwicklung und Betrieb, USA; Programmcode und Einstellungen, keine echten Daten\nLet’s Encrypt: Zertifikate für die verschlüsselte Verbindung, USA; nur die öffentliche Adresse"],
        'offene_massnahmen' => ['section' => 'operation', 'label' => 'Noch nicht umgesetzte Massnahmen', 'hint' => 'Je Zeile eine Massnahme aus Anhang 3 mit Termin. Ist alles umgesetzt: «keine».', 'type' => self::LINES, 'max' => 2000, 'example' => 'Verschlüsselung der Datenträger beim Anbieter klären: bis 31.03.2027'],
        'gesuch_tage' => ['section' => 'terms', 'label' => 'Gesuche weiterleiten (Arbeitstage)', 'hint' => '', 'type' => self::NUMBER, 'max' => 3, 'example' => '3', 'default' => '3'],
        'nachweis_monate' => ['section' => 'terms', 'label' => 'Nachweise zu Vorfällen löschen (Monate)', 'hint' => '', 'type' => self::NUMBER, 'max' => 3, 'example' => '12', 'default' => '12'],
        'kuendigung_monate' => ['section' => 'terms', 'label' => 'Kündigungsfrist (Monate)', 'hint' => 'Auf das Ende eines Schuljahrs.', 'type' => self::NUMBER, 'max' => 3, 'example' => '6', 'default' => '6'],
        'rueckgabe_tage' => ['section' => 'terms', 'label' => 'Rückgabe der Daten (Tage)', 'hint' => '', 'type' => self::NUMBER, 'max' => 3, 'example' => '30', 'default' => '30'],
        'haftung_obergrenze' => ['section' => 'terms', 'label' => 'Obergrenze der Haftung (CHF)', 'hint' => 'Gilt nur bei leichter Fahrlässigkeit.', 'type' => self::MONEY, 'max' => 15, 'example' => '100’000'],
        'konventionalstrafe' => ['section' => 'terms', 'label' => 'Konventionalstrafe je Fall (CHF)', 'hint' => '', 'type' => self::MONEY, 'max' => 15, 'example' => '5’000'],
        'gerichtsstand' => ['section' => 'terms', 'label' => 'Gerichtsstand', 'hint' => 'In der Regel der Sitz der Schule.', 'type' => self::TEXT, 'max' => 100, 'example' => 'Musterhausen'],
        'pauschale' => ['section' => 'fees', 'label' => 'Pauschale pro lernende Person und Schuljahr (CHF)', 'hint' => '', 'type' => self::MONEY, 'max' => 15, 'example' => '10'],
        'zaehlstand' => ['section' => 'fees', 'label' => 'Stand der Zählung', 'hint' => 'Tag oder Ereignis, z. B. «15. September».', 'type' => self::TEXT, 'max' => 100, 'example' => '15. September'],
        'stundenansatz' => ['section' => 'fees', 'label' => 'Ansatz pro Stunde für weitere Leistungen (CHF)', 'hint' => '', 'type' => self::MONEY, 'max' => 15, 'example' => '120'],
        'mehrwertsteuer' => ['section' => 'fees', 'label' => 'Mehrwertsteuer', 'hint' => 'Z. B. «inbegriffen», «zuzüglich» oder «nicht steuerpflichtig».', 'type' => self::TEXT, 'max' => 100, 'example' => 'inbegriffen'],
        'wartungszeiten' => ['section' => 'fees', 'label' => 'Wartungszeiten', 'hint' => '', 'type' => self::TEXT, 'max' => 200, 'example' => 'werktags nach 18 Uhr, nach Ankündigung'],
        'reaktionszeit' => ['section' => 'fees', 'label' => 'Reaktion auf Störungen', 'hint' => '', 'type' => self::TEXT, 'max' => 200, 'example' => 'innert eines Arbeitstags'],
    ];

    /** Platzhalter, deren Text aus Auswahl oder Personen entsteht: [Beschreibung, Beispiel] */
    public const DERIVED = [
        'server_regelung' => ['Auf wessen Servern die Registry läuft (nach der Auswahl)', 'Sie läuft auf Servern der Schule.'],
        'dienstleister_regelung' => ['Wer die technischen Dienstleister beauftragt (nach der Auswahl)', 'Die Schule beauftragt die technischen Dienstleister selbst.'],
        'kosten_regelung' => ['Wer die technischen Dienstleister bezahlt (nach der Auswahl)', 'Die Schule bezahlt die technischen Dienstleister direkt.'],
        'server_ende' => ['Was am Vertragsende mit den Servern geschieht (nach der Auswahl)', 'Server und Sicherungsspeicher bleiben im Konto der Schule.'],
        'kontakt_schule' => ['Leitung der Schulverwaltung mit Telefon', 'Kim Muster, 044 000 00 01'],
        'kontakt_schule_vertretung' => ['Vertretung der Schule mit Telefon', 'Robin Muster, 044 000 00 02'],
        'kontakt_firma' => ['Kontakt der Firma mit Telefon', 'Sascha Muster, 044 000 00 03'],
        'kontakt_firma_vertretung' => ['Vertretung der Firma mit Telefon', 'Alex Muster, 044 000 00 04'],
    ];

    /** @return list<string> alle Platzhalter ausser den Angaben der Schule */
    public static function placeholders(): array
    {
        return [...array_keys(self::FIELDS), ...array_keys(self::DERIVED)];
    }

    /** @return array<string, array{0: string, 1: string}> Beschreibung und erfundenes Beispiel je Platzhalter */
    public static function descriptions(): array
    {
        return array_map(fn (array $field): array => [$field['label'], $field['example']], self::FIELDS) + self::DERIVED;
    }

    /** Betrag wie «12’500» oder «12’500.50»; Eingaben mit Apostroph, Leerzeichen oder Komma. null = kein Betrag */
    public static function money(string $input): ?string
    {
        $plain = str_replace([',', '’', "'", ' ', "\u{00A0}"], ['.', '', '', '', ''], trim($input));
        if (preg_match('/^\d{1,9}(\.\d{1,2})?$/', $plain) !== 1) {
            return null;
        }

        return number_format((float) $plain, str_contains($plain, '.') ? 2 : 0, '.', '’');
    }
}
