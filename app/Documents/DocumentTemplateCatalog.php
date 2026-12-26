<?php

namespace App\Documents;

use App\Mail\Templates\MailTemplateCatalog;

/**
 * Katalog der Dokumentvorlagen (#585, AD46): Briefe und Vereinbarungen, die Registry als PDF erzeugt. Text als Vorgabe
 * hier, geändert unter Administration › Mail - Kommunikation › Dokumente (Einstellung `document.template.<vorlage>.body`).
 * Der Vorlagen-Designer (#579) baut darauf auf.
 *
 * Platzhalter wie in `MailTemplateCatalog`; eigene stehen in PLACEHOLDERS. Auszeichnung: siehe `DocumentMarkup`.
 */
final class DocumentTemplateCatalog
{
    /** Vereinbarung mit einer Primarschulgemeinde (Auflage 257). */
    public const AGREEMENT = 'vereinbarung-primar';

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
        'gemeinde' => ['Name der Primarschulgemeinde', 'Primarschule Musterdorf'],
        'gemeinde_empfaenger' => ['Empfänger in Briefen (leer erfasst: Name der Schulgemeinde)', 'Schulverwaltung Primarschule Musterdorf'],
        'gemeinde_strasse' => ['Strasse oder Postfach der Schulgemeinde', 'Dorfstrasse 5'],
        'gemeinde_plz_ort' => ['PLZ und Ort der Schulgemeinde', '8000 Musterdorf'],
        'gemeinde_email' => ['Funktions-E-Mail der Schulgemeinde', 'schulverwaltung@ps-musterdorf.example'],
        'gemeinde_telefon' => ['Telefon der Schulgemeinde (Funktionsnummer)', '044 000 00 01'],
        'datum' => ['Datum, an dem das Dokument erzeugt wird', '15.01.2027'],
        self::SIGNATURES => ['Block mit den Unterschriften beider Parteien (eigene Zeile)', ''],
    ];

    /** @return array<string, array{label: string, recipients: string, usage: string, file: string, placeholders: list<string>, body: string}> */
    public static function all(): array
    {
        return [
            self::AGREEMENT => [
                'label' => 'Vereinbarung mit der Primarschulgemeinde',
                'recipients' => 'Primarschulgemeinde',
                'usage' => 'Übertritt › Schulgemeinde, Abschnitt «Vereinbarung»: als PDF herunterladen oder an die Funktions-E-Mail senden.',
                'file' => 'Vereinbarung-Uebertritt',
                'placeholders' => ['gemeinde', 'gemeinde_empfaenger', 'gemeinde_strasse', 'gemeinde_plz_ort', 'gemeinde_email', 'gemeinde_telefon', 'datum', self::SIGNATURES],
                'body' => trim((string) file_get_contents(resource_path('documents/vereinbarung-primar.txt'))),
            ],
        ];
    }

    /** @return array{label: string, recipients: string, usage: string, file: string, placeholders: list<string>, body: string}|null */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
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

    /** @return array{0: string, 1: string} Beschreibung und Beispiel */
    public static function describe(string $name): array
    {
        return self::PLACEHOLDERS[$name] ?? MailTemplateCatalog::PLACEHOLDERS[$name] ?? [$name, ''];
    }
}
