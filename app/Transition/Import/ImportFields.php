<?php

namespace App\Transition\Import;

/**
 * Zentrale Feldliste des Imports (Stories A1–A3, Formular Sek Bülach U12/U13) als Allowlist (Auflage 51): nur diese
 * Felder werden übernommen, alle anderen Spalten der Datei verworfen und nur mit ihrem Namen gemeldet. Je Feld: Gruppe,
 * Kategorie (K1 Grunddaten, K2 erweiterte Personalien, K3 AHV), Typ, Pflicht, Höchstlänge, abgelehnte Muster und
 * Spaltennamen für den Vorschlag. Neue Felder nur hier ergänzen; Übernahme in Tabellen: ImportApplier.
 *
 * Typen: text, date (Geburtsdatum TT.MM.JJJJ oder JJJJ-MM-TT), email, ahv (Format Pflicht, falsche Prüfziffer nur
 * Hinweis), country (ISO 3166 Alpha-2), language (ISO 639, 2–3 Buchstaben), relationship (Mutter, Vater, andere).
 */
final class ImportFields
{
    public const GROUPS = [
        'student' => 'Kind',
        'guardian1' => 'Erziehungsberechtigte Person 1',
        'guardian2' => 'Erziehungsberechtigte Person 2',
        'teacher' => 'Klassenlehrperson',
    ];

    /** @var array<string, array{label: string, group: string, category: string, type: string, required: bool, max: int, reject?: array<string, string>, synonyms: list<string>}> */
    public const FIELDS = [
        'school' => ['label' => 'Schulhaus', 'group' => 'student', 'category' => 'K1', 'type' => 'text', 'required' => true, 'max' => 120, 'synonyms' => ['schulhaus', 'schule', 'schulort', 'standort']],
        'class' => ['label' => 'Klasse', 'group' => 'student', 'category' => 'K1', 'type' => 'text', 'required' => true, 'max' => 40, 'synonyms' => ['klasse', 'klassenname', 'klassenbezeichnung']],
        'family_name' => ['label' => 'Name', 'group' => 'student', 'category' => 'K1', 'type' => 'text', 'required' => true, 'max' => 100, 'synonyms' => ['name', 'nachname', 'familienname', 'namesus', 'schuelername']],
        'given_name' => ['label' => 'Vorname', 'group' => 'student', 'category' => 'K1', 'type' => 'text', 'required' => true, 'max' => 100, 'synonyms' => ['vorname', 'vornamesus', 'schuelervorname', 'rufname']],
        'born_on' => ['label' => 'Geburtsdatum', 'group' => 'student', 'category' => 'K1', 'type' => 'date', 'required' => true, 'max' => 30, 'synonyms' => ['geburtsdatum', 'geboren', 'gebdatum', 'geburtstag']],
        // Kennung der Gemeinde; eine AHV-Nummer gehört nicht in dieses Feld (Auflage 39: nie als Schlüssel)
        'external_ref' => ['label' => 'Externe ID', 'group' => 'student', 'category' => 'K1', 'type' => 'text', 'required' => false, 'max' => 64,
            'reject' => ['ahv_not_allowed' => '/^756[.\s-]?\d{4}[.\s-]?\d{4}[.\s-]?\d{2}$/'],
            'synonyms' => ['id', 'externeid', 'schuelerid', 'susid', 'nummer', 'schuelernummer']],
        'social_security_number' => ['label' => 'AHV-Nummer', 'group' => 'student', 'category' => 'K3', 'type' => 'ahv', 'required' => false, 'max' => 20, 'synonyms' => ['ahv', 'ahvnummer', 'ahvnr', 'sozialversicherungsnummer', 'svnr']],
        'nationality_code' => ['label' => 'Nationalität', 'group' => 'student', 'category' => 'K2', 'type' => 'country', 'required' => false, 'max' => 2, 'synonyms' => ['nationalitaet', 'staatsangehoerigkeit', 'nation', 'land']],
        'first_language_code' => ['label' => 'Erstsprache', 'group' => 'student', 'category' => 'K2', 'type' => 'language', 'required' => false, 'max' => 3, 'synonyms' => ['erstsprache', 'muttersprache', 'sprache']],
        'street_address' => ['label' => 'Adresse', 'group' => 'student', 'category' => 'K2', 'type' => 'text', 'required' => false, 'max' => 200, 'synonyms' => ['adresse', 'strasse', 'strasseundnr', 'wohnadresse']],
        'postal_code' => ['label' => 'PLZ', 'group' => 'student', 'category' => 'K2', 'type' => 'text', 'required' => false, 'max' => 10, 'synonyms' => ['plz', 'postleitzahl']],
        'locality' => ['label' => 'Ort', 'group' => 'student', 'category' => 'K2', 'type' => 'text', 'required' => false, 'max' => 100, 'synonyms' => ['ort', 'wohnort']],
        'phone' => ['label' => 'Telefon', 'group' => 'student', 'category' => 'K2', 'type' => 'text', 'required' => false, 'max' => 40, 'synonyms' => ['telefon', 'tel', 'telefonprivat']],
        'guardian1_relationship' => ['label' => 'Beziehung', 'group' => 'guardian1', 'category' => 'K2', 'type' => 'relationship', 'required' => false, 'max' => 40, 'synonyms' => ['beziehung1', 'eb1beziehung']],
        'guardian1_last_name' => ['label' => 'Name', 'group' => 'guardian1', 'category' => 'K2', 'type' => 'text', 'required' => false, 'max' => 100, 'synonyms' => ['mutter', 'namemutter', 'mutternachname', 'eb1name', 'erziehungsberechtigte1name']],
        'guardian1_first_name' => ['label' => 'Vorname', 'group' => 'guardian1', 'category' => 'K2', 'type' => 'text', 'required' => false, 'max' => 100, 'synonyms' => ['vornamemutter', 'muttervorname', 'eb1vorname', 'erziehungsberechtigte1vorname']],
        'guardian1_email' => ['label' => 'E-Mail', 'group' => 'guardian1', 'category' => 'K2', 'type' => 'email', 'required' => false, 'max' => 254, 'synonyms' => ['emailmutter', 'mailmutter', 'eb1email']],
        'guardian1_mobile_phone' => ['label' => 'Mobile', 'group' => 'guardian1', 'category' => 'K2', 'type' => 'text', 'required' => false, 'max' => 40, 'synonyms' => ['mobilemutter', 'natelmutter', 'eb1mobile']],
        'guardian2_relationship' => ['label' => 'Beziehung', 'group' => 'guardian2', 'category' => 'K2', 'type' => 'relationship', 'required' => false, 'max' => 40, 'synonyms' => ['beziehung2', 'eb2beziehung']],
        'guardian2_last_name' => ['label' => 'Name', 'group' => 'guardian2', 'category' => 'K2', 'type' => 'text', 'required' => false, 'max' => 100, 'synonyms' => ['vater', 'namevater', 'vaternachname', 'eb2name', 'erziehungsberechtigte2name']],
        'guardian2_first_name' => ['label' => 'Vorname', 'group' => 'guardian2', 'category' => 'K2', 'type' => 'text', 'required' => false, 'max' => 100, 'synonyms' => ['vornamevater', 'vatervorname', 'eb2vorname', 'erziehungsberechtigte2vorname']],
        'guardian2_email' => ['label' => 'E-Mail', 'group' => 'guardian2', 'category' => 'K2', 'type' => 'email', 'required' => false, 'max' => 254, 'synonyms' => ['emailvater', 'mailvater', 'eb2email']],
        'guardian2_mobile_phone' => ['label' => 'Mobile', 'group' => 'guardian2', 'category' => 'K2', 'type' => 'text', 'required' => false, 'max' => 40, 'synonyms' => ['mobilevater', 'natelvater', 'eb2mobile']],
        'teacher_family_name' => ['label' => 'Name', 'group' => 'teacher', 'category' => 'K1', 'type' => 'text', 'required' => true, 'max' => 100, 'synonyms' => ['klpname', 'klpnachname', 'lehrpersonname', 'klassenlehrpersonname', 'lehrername']],
        'teacher_given_name' => ['label' => 'Vorname', 'group' => 'teacher', 'category' => 'K1', 'type' => 'text', 'required' => true, 'max' => 100, 'synonyms' => ['klpvorname', 'lehrpersonvorname', 'klassenlehrpersonvorname', 'lehrervorname']],
        'teacher_phone' => ['label' => 'Telefon', 'group' => 'teacher', 'category' => 'K1', 'type' => 'text', 'required' => false, 'max' => 40, 'synonyms' => ['klptelefon', 'klptel', 'lehrpersontelefon']],
        'teacher_email' => ['label' => 'E-Mail', 'group' => 'teacher', 'category' => 'K1', 'type' => 'email', 'required' => true, 'max' => 254, 'synonyms' => ['klpemail', 'klpmail', 'lehrpersonemail', 'klassenlehrpersonemail', 'email', 'mail']],
    ];

    /**
     * Spaltennamen, die nie übernommen werden dürfen (U7/U13: kein Geschlecht; keine Religion, Gesundheits- oder
     * Förderangaben aus der Gemeindeliste). Solche Spalten werden schon beim Lesen verworfen, bevor ein Zwischenstand
     * entsteht; gemeldet wird nur der Spaltenname. Vergleich mit normalisierten Namen (enthält).
     */
    public const FORBIDDEN_COLUMN_PARTS = [
        'geschlecht', 'gender', 'sex', 'religion', 'konfession', 'bekenntnis', 'diagnose', 'gesundheit', 'krankheit',
        'behinderung', 'therapie', 'medikament', 'allergie', 'iq', 'abklaerung', 'spd', 'foerderplan', 'massnahme',
    ];

    public static function isForbiddenColumn(string $header): bool
    {
        $normalized = self::normalize($header);
        foreach (self::FORBIDDEN_COLUMN_PARTS as $part) {
            if ($normalized === $part || (strlen($part) > 3 && str_contains($normalized, $part))) {
                return true;
            }
        }

        return false;
    }

    /** Felder je erziehungsberechtigter Person (Präfix guardian1_/guardian2_). */
    public const GUARDIAN_FIELDS = ['relationship', 'last_name', 'first_name', 'email', 'mobile_phone'];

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

    /** Beschriftung mit Gruppe, z. B. «Erziehungsberechtigte Person 1: E-Mail». */
    public static function label(string $key): string
    {
        $field = self::FIELDS[$key] ?? null;
        if ($field === null) {
            return $key;
        }

        return $field['group'] === 'student' ? $field['label'] : self::GROUPS[$field['group']].': '.$field['label'];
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

    /**
     * Spalten der Datei, die keinem Feld zugeordnet sind (werden verworfen und nur mit Namen gemeldet).
     *
     * @param  list<string>  $headers
     * @param  array<string, int|null>  $map
     * @return list<string>
     */
    public static function ignoredColumns(array $headers, array $map): array
    {
        $used = array_filter($map, fn (?int $index): bool => $index !== null);

        return array_values(array_diff_key($headers, array_flip($used)));
    }

    /** «KLP E-Mail» → «klpemail», «Schüler-ID» → «schuelerid». */
    public static function normalize(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = strtr($name, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'é' => 'e', 'è' => 'e', 'à' => 'a']);

        return (string) preg_replace('/[^a-z0-9]/', '', $name);
    }
}
