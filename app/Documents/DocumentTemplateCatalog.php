<?php

namespace App\Documents;

use App\Mail\Templates\MailTemplateCatalog;
use App\Models\LetterTemplate;

/**
 * Katalog der Dokumentvorlagen (#585, AD46): Briefe und Vereinbarungen, die Registry als PDF erzeugt. Text als Vorgabe
 * hier, geändert unter Administration › Mail - Kommunikation › Dokumente (Einstellung `document.template.<vorlage>.body`).
 * Bearbeiten lassen sie sich im Vorlagen-Designer (#579).
 *
 * Platzhalter wie in `MailTemplateCatalog`; die der Vereinbarung stehen in PLACEHOLDERS, die der Briefe (#579) in
 * `LetterPlaceholders`. Eigene Vorlagen der Schule (#640) liegen in `LetterTemplate` und gelten wie Briefe; `all()` nennt
 * nur die mitgelieferten. Auszeichnung: siehe `DocumentMarkup`. Vorgabetexte liegen in `resources/documents/`.
 *
 * @phpstan-type Template array{label: string, recipients: string, usage: string, file: string, signatures: bool, placeholders: list<string>, body: string}
 */
final class DocumentTemplateCatalog
{
    /** Vereinbarung mit einer Primarschulgemeinde (Auflage 257). */
    public const AGREEMENT = 'vereinbarung-primar';

    /** Betriebsvertrag der Schule mit der Firma, welche die Registry betreibt (#1061, AD122). */
    public const CONTRACT = 'vertrag-betrieb';

    /** Vorabkontrolle und Datenschutz-Folgenabschätzung (#1070, AD123). */
    public const PRIOR_CHECK = 'vorabkontrolle';

    /** Entscheid der Schulpflege an eine erziehungsberechtigte Person (#740), nur je Kind (`BoardDecisionLetter`). */
    public const BOARD_DECISION = 'entscheid-schulpflege';

    /** Platzhalter des Entscheids der Schulpflege: Angaben zu einem Kind gibt es nur in dieser Vorlage. */
    public const BOARD_DECISION_PLACEHOLDERS = ['eltern_name', 'eltern_adresse', 'kind_name', 'kind_geburtsdatum', 'entscheid', 'zuteilung', 'anhoerung_am', 'begruendung', 'bezirksrat', 'waehrend_rekurs'];

    /** Klassenzuteilung an die Eltern (#739), nur als Serie je Sek-Klasse (`ClassLetters`). */
    public const CLASS_ASSIGNMENT = 'klassenzuteilung-eltern';

    /** Platzhalter der Klassenzuteilung; Abteilung und Wünsche gibt es dort bewusst nicht. */
    public const CLASS_ASSIGNMENT_PLACEHOLDERS = ['eltern_name', 'eltern_adresse', 'kind_name', 'sek_klasse', 'sek_schulhaus', 'sek_klassenlehrperson'];

    /** Vorlagen mit Angaben zu einem Kind: Sie entstehen nicht unter «Korrespondenzvorlagen». */
    public const ABOUT_CHILD = [self::BOARD_DECISION, self::CLASS_ASSIGNMENT];

    /** Briefe (#579): Schlüssel => [Bezeichnung, Empfänger, Dateiname]; sie gelten für eine Einschulung. */
    public const LETTERS = [
        'vorinformation-primar' => ['Vorinformation Schulverwaltungen Primar', 'Schulverwaltungen der Primarschulen', 'Vorinformation-Primarschulverwaltungen'],
        'vorinformation-lehrpersonen' => ['Vorinformation Klassenlehrpersonen', 'Lehrpersonen der 6. Klassen', 'Vorinformation-Lehrpersonen'],
        'terminplan' => ['Terminplan', 'Primarschulen und Lehrpersonen', 'Terminplan-Uebertritt'],
    ];

    /** Platzhalter für den Block mit den Unterschriften; eigene Zeile, fehlt er, folgt er am Schluss. */
    public const SIGNATURES = 'unterschriften';

    /** Angaben der Sekundarschule, gleich wie in den Mails (ohne Signatur). */
    public const COMMON = ['schule', 'kontaktstelle', 'strasse', 'plz_ort', 'adresse', 'telefon', 'email_schule', 'kontakt'];

    /**
     * Beschreibung und erfundener Beispielwert.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const PLACEHOLDERS = [
        'gemeinde' => ['Name der Primarschulgemeinde', 'Primarschule Musterhausen'],
        'gemeinde_empfaenger' => ['Empfänger in Briefen (leer erfasst: Name der Schulgemeinde)', 'Schulverwaltung Primarschule Musterhausen'],
        'gemeinde_strasse' => ['Strasse oder Postfach der Schulgemeinde', 'Musterweg 1'],
        'gemeinde_plz_ort' => ['PLZ und Ort der Schulgemeinde', '8888 Musterhausen'],
        'gemeinde_email' => ['Funktions-E-Mail der Schulgemeinde', 'schulverwaltung@ps-musterhausen.example'],
        'gemeinde_telefon' => ['Telefon der Schulgemeinde (Funktionsnummer)', '044 000 00 01'],
        'dritte' => ['Beigezogene Dritte mit Zweck und Ort (Einstellungen)', "Muster Hosting AG, Betrieb der Server, Schweiz\nMuster Mail AG, Versand der E-Mails, Schweiz"],
        'schuljahr' => ['Schuljahr, auf das übergetreten wird (neuste nicht abgeschlossene Einschulung)', '2027/28'],
        'datum' => ['Datum, an dem das Dokument erzeugt wird', '15.01.2027'],
        'eltern_name' => ['Name der erziehungsberechtigten Person', 'Erika Muster'],
        'eltern_adresse' => ['Adresse dieser Person', "Musterweg 1\n8888 Musterhausen"],
        'kind_name' => ['Vorname und Name des Kindes', 'Kim Muster'],
        'kind_geburtsdatum' => ['Geburtsdatum des Kindes', '12.03.2015'],
        'entscheid' => ['Datum des Entscheids, mit Geschäftsnummer, falls erfasst', '20.05.2027, Geschäft 2027-14'],
        'zuteilung' => ['Abteilung und Anforderungsstufen gemäss Entscheid', 'Abteilung B, Mathematik II'],
        'anhoerung_am' => ['Datum der Anhörung', '12.05.2027'],
        'begruendung' => ['Begründung, erst in Word schreiben', ''],
        'bezirksrat' => ['Zuständiger Bezirksrat mit Adresse (Einstellungen)', 'Musterbezirk, Musterplatz 1, 8888 Musterhausen'],
        'waehrend_rekurs' => ['Abteilung bis zum Rekursentscheid, erst in Word schreiben', ''],
        'sek_klasse' => ['Klasse der Sekundarschule', '1a'],
        'sek_schulhaus' => ['Schulhaus der Sekundarschule', 'Schulhaus Ahorn'],
        'sek_klassenlehrperson' => ['Vorgesehene Klassenlehrperson; ist keine erfasst, fällt die Zeile weg', 'Robin Muster'],
        self::SIGNATURES => ['Block mit den Unterschriften beider Parteien (eigene Zeile)', ''],
    ];

    /** @return array<string, Template> */
    public static function all(): array
    {
        $text = fn (string $key): string => trim((string) file_get_contents(resource_path("documents/{$key}.txt")));
        $letters = [];
        foreach (self::LETTERS as $key => [$label, $recipients, $file]) {
            $letters[$key] = self::letter($label, $recipients, $file, $text($key));
        }

        return [
            self::AGREEMENT => [
                'label' => 'Vereinbarung mit der Primarschulgemeinde',
                'recipients' => 'Primarschulgemeinde',
                'usage' => 'Übertritt › Schulgemeinde, Reiter «Vereinbarung»: als PDF herunterladen oder an die Funktions-E-Mail senden.',
                'file' => 'Vereinbarung-Uebertritt',
                'signatures' => true,
                'placeholders' => ['gemeinde', 'gemeinde_empfaenger', 'gemeinde_strasse', 'gemeinde_plz_ort', 'gemeinde_email', 'gemeinde_telefon', 'dritte', 'schuljahr', 'datum', self::SIGNATURES],
                'body' => $text(self::AGREEMENT),
            ],
            self::CONTRACT => [
                'label' => 'Betriebsvertrag',
                'recipients' => 'Trägerschaft der Schule und Firma, welche die Registry betreibt',
                'usage' => 'Administration › Betriebsvertrag: Angaben erfassen, als PDF oder Word herunterladen und unterschreiben lassen.',
                'file' => 'Betriebsvertrag-Registry',
                'signatures' => true,
                'placeholders' => [...OperatingContractFields::placeholders(), 'datum', self::SIGNATURES],
                'body' => $text(self::CONTRACT),
            ],
            self::PRIOR_CHECK => [
                'label' => 'Vorabkontrolle',
                'recipients' => 'Datenschutzbeauftragte des Kantons, eingereicht durch die Schule',
                'usage' => 'Administration › Vorabkontrolle: Angaben erfassen, als PDF oder Word herunterladen und einreichen.',
                'file' => 'Vorabkontrolle-Registry',
                'signatures' => true,
                'placeholders' => [...PriorCheckFields::CONTRACT, ...PriorCheckFields::placeholders(), 'datum', self::SIGNATURES],
                'body' => $text(self::PRIOR_CHECK),
            ],
            self::BOARD_DECISION => [
                'label' => 'Entscheid der Schulpflege',
                'recipients' => 'Eltern, je Person ein Brief',
                'usage' => 'Übertritt › Schulpflege und Rekurse: beim Entscheid eines Kindes als Word herunterladen, Begründung und was während eines Rekurses gilt ergänzen und selbst zustellen.',
                'file' => 'Brief-Uebertritt',
                'signatures' => false,
                'placeholders' => [...self::BOARD_DECISION_PLACEHOLDERS, 'schuljahr', 'ort', 'datum'],
                'body' => $text(self::BOARD_DECISION),
            ],
            self::CLASS_ASSIGNMENT => [
                'label' => 'Klassenzuteilung',
                'recipients' => 'Eltern, je Adresse ein Brief',
                'usage' => 'Übertritt › Lernende einteilen, nach dem Abschluss der Einteilung: Briefe je Klasse als PDF herunterladen, drucken und selbst zustellen.',
                'file' => 'Brief-Uebertritt',
                'signatures' => false,
                'placeholders' => [...self::CLASS_ASSIGNMENT_PLACEHOLDERS, 'schuljahr', 'ort', 'datum'],
                'body' => $text(self::CLASS_ASSIGNMENT),
            ],
        ] + $letters;
    }

    /** @return Template|null */
    public static function get(string $key): ?array
    {
        $own = LetterTemplate::findByKey($key);

        return $own !== null ? self::letter($own->label, $own->recipients, $own->fileName(), $own->body) : (self::all()[$key] ?? null);
    }

    /** @return Template */
    private static function letter(string $label, string $recipients, string $file, string $body): array
    {
        return [
            'label' => $label,
            'recipients' => $recipients,
            'usage' => 'Übertritt › Korrespondenzvorlagen: je Einschulung als Word oder PDF herunterladen und selbst versenden.',
            'file' => $file,
            'signatures' => false,
            'placeholders' => array_keys(LetterPlaceholders::catalog()),
            'body' => $body,
        ];
    }

    /** Gilt die Vorlage für eine Einschulung, mitgeliefert oder eigen (nicht die Vereinbarung und keine Vorlage zu einem Kind)? */
    public static function isLetter(string $key): bool
    {
        return ! in_array($key, self::ABOUT_CHILD, true) && (self::get($key)['signatures'] ?? true) === false;
    }

    /**
     * Alle Platzhalter einer Vorlage (eigene und Angaben der Sekundarschule).
     *
     * @return list<string>
     */
    public static function placeholders(string $key): array
    {
        return [...(self::get($key)['placeholders'] ?? []), ...self::COMMON];
    }

    /**
     * Beschreibung und Beispiel. In Briefen ist z. B. {unterschriften} ein Termin, in der Vereinbarung der Block.
     *
     * @return array{0: string, 1: string}
     */
    public static function describe(string $name, bool $letter = false): array
    {
        $own = $letter ? (LetterPlaceholders::catalog()[$name] ?? null) : null;

        return $own !== null ? [$own[0], $own[1]] : (self::PLACEHOLDERS[$name] ?? OperatingContractFields::descriptions()[$name] ?? PriorCheckFields::descriptions()[$name] ?? MailTemplateCatalog::PLACEHOLDERS[$name] ?? [$name, '']);
    }

    /** Gruppe in der Legende. */
    public static function group(string $name, bool $letter = false): string
    {
        return match (true) {
            $letter && isset(LetterPlaceholders::catalog()[$name]) => LetterPlaceholders::catalog()[$name][2],
            in_array($name, self::COMMON, true) => 'Schule und Dokument',
            in_array($name, ['eltern_name', 'eltern_adresse', 'kind_name', 'kind_geburtsdatum'], true) => 'Kind und Eltern',
            in_array($name, self::BOARD_DECISION_PLACEHOLDERS, true) => 'Entscheid',
            in_array($name, self::CLASS_ASSIGNMENT_PLACEHOLDERS, true) => 'Klasse der Sekundarschule',
            in_array($name, OperatingContractFields::placeholders(), true) => 'Betriebsvertrag',
            in_array($name, PriorCheckFields::placeholders(), true) => 'Vorabkontrolle',
            str_starts_with($name, 'gemeinde') => 'Primarschulgemeinde',
            default => 'Schule und Dokument',
        };
    }
}
