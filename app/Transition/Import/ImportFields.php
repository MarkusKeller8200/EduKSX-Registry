<?php

namespace App\Transition\Import;

/** Zielfelder des Imports (Stories A1–A3) mit Regeln und automatisch vorgeschlagenen Spaltennamen. */
final class ImportFields
{
    /**
     * Zentrale Feldliste: Typ (text, year, email), Pflicht, Höchstlänge, abgelehnte Muster und Spaltennamen für den
     * Vorschlag. Neue Zielfelder (z. B. aus dem kommenden Delta «Formular Sek Bülach») werden nur hier ergänzt; Prüfung,
     * Zuordnung und Vorschau lesen diese Liste. Übernahme in Tabellen: ImportApplier.
     *
     * TODO Delta «Formular Sek Bülach» (Entscheid Projektverantwortliche:r 2026-12-04): Geburtsdatum, AHV-Nummer,
     * Nationalität, Erstsprache, Adresse und Eltern als eigene Felder – mit Datenmodell und Datenschutzauflagen des
     * Deltas. Bis dahin gilt: «Jahrgang» nimmt aus einem Datum nur das Jahr, und eine AHV-Nummer ist keine externe ID.
     *
     * @var array<string, array{label: string, type: string, required: bool, max: int, reject?: array<string, string>, synonyms: list<string>}>
     */
    public const FIELDS = [
        'school' => ['label' => 'Schulhaus', 'type' => 'text', 'required' => true, 'max' => 120, 'synonyms' => ['schulhaus', 'schule', 'schulort', 'standort']],
        'class' => ['label' => 'Klasse', 'type' => 'text', 'required' => true, 'max' => 40, 'synonyms' => ['klasse', 'klassenname', 'klassenbezeichnung']],
        'family_name' => ['label' => 'Name', 'type' => 'text', 'required' => true, 'max' => 100, 'synonyms' => ['name', 'nachname', 'familienname', 'namesus', 'schuelername']],
        'given_name' => ['label' => 'Vorname', 'type' => 'text', 'required' => true, 'max' => 100, 'synonyms' => ['vorname', 'vornamesus', 'schuelervorname', 'rufname']],
        'birth_year' => ['label' => 'Jahrgang', 'type' => 'year', 'required' => true, 'max' => 30, 'synonyms' => ['jahrgang', 'geburtsjahr', 'geburtsdatum', 'geboren', 'gebdatum']],
        // Kennung der Gemeinde; eine AHV-Nummer gehört nicht in dieses Feld (Auflage 18; AHV als eigenes Feld: TODO Delta)
        'external_ref' => ['label' => 'Externe ID', 'type' => 'text', 'required' => false, 'max' => 64,
            'reject' => ['ahv_not_allowed' => '/^756[.\s-]?\d{4}[.\s-]?\d{4}[.\s-]?\d{2}$/'],
            'synonyms' => ['id', 'externeid', 'schuelerid', 'susid', 'nummer', 'schuelernummer']],
        'teacher_family_name' => ['label' => 'Klassenlehrperson Name', 'type' => 'text', 'required' => true, 'max' => 100, 'synonyms' => ['klpname', 'klpnachname', 'lehrpersonname', 'klassenlehrpersonname', 'lehrername']],
        'teacher_given_name' => ['label' => 'Klassenlehrperson Vorname', 'type' => 'text', 'required' => true, 'max' => 100, 'synonyms' => ['klpvorname', 'lehrpersonvorname', 'klassenlehrpersonvorname', 'lehrervorname']],
        'teacher_phone' => ['label' => 'Klassenlehrperson Telefon', 'type' => 'text', 'required' => false, 'max' => 40, 'synonyms' => ['klptelefon', 'klptel', 'lehrpersontelefon', 'telefon', 'tel']],
        'teacher_email' => ['label' => 'Klassenlehrperson E-Mail', 'type' => 'email', 'required' => true, 'max' => 254, 'synonyms' => ['klpemail', 'klpmail', 'lehrpersonemail', 'klassenlehrpersonemail', 'email', 'mail']],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::FIELDS);
    }

    /** @return list<string> */
    public static function required(): array
    {
        return array_keys(array_filter(self::FIELDS, fn (array $field): bool => $field['required']));
    }

    /**
     * Vorschlag Zielfeld → Spalte: zuerst das gespeicherte Profil der Gemeinde (Spaltennamen), sonst bekannte Namen.
     *
     * @param  list<string>  $headers
     * @param  array<string, string>|null  $profile  Zielfeld → Spaltenname
     * @return array<string, int|null>
     */
    public static function suggest(array $headers, ?array $profile): array
    {
        $normalized = array_map(self::normalize(...), $headers);
        $suggestion = [];
        $used = [];
        foreach (self::FIELDS as $key => $field) {
            $index = null;
            $wanted = $profile[$key] ?? null;
            if (is_string($wanted)) {
                $found = array_search(self::normalize($wanted), $normalized, true);
                $index = $found === false ? null : $found;
            }
            if ($index === null) {
                foreach ($field['synonyms'] as $synonym) {
                    $found = array_search($synonym, $normalized, true);
                    if ($found !== false && ! isset($used[$found])) {
                        $index = $found;
                        break;
                    }
                }
            }
            if ($index !== null) {
                $used[$index] = true;
            }
            $suggestion[$key] = $index;
        }

        return $suggestion;
    }

    /** «KLP E-Mail» → «klpemail», «Schüler-ID» → «schuelerid». */
    public static function normalize(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = strtr($name, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'é' => 'e', 'è' => 'e', 'à' => 'a']);

        return (string) preg_replace('/[^a-z0-9]/', '', $name);
    }
}
