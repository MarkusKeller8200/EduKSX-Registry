<?php

namespace App\Transition\Import;

/**
 * Zentrale Feldliste des Imports als Allowlist (Auflage 51): nur diese Felder werden übernommen, alle anderen Spalten
 * der Datei verworfen und nur mit ihrem Namen gemeldet. Seit #159 Teil B (Entscheid Markus 09.12.2026) umfasst sie alle
 * Spalten der Vorlage der Sek («SUS Eintritt (CMI Import)») und des Escola-Exports der Primar, weil die Angaben später
 * in Escola gebraucht werden (Auflagen 450–457).
 *
 * Je Feld: Gruppe, Kategorie (K1 Grunddaten, K2 erweiterte Personalien, K3 AHV, K5 besondere Angaben der Gemeindeliste),
 * Typ, Pflicht, Höchstlänge, Ablage (store), BISTA-Pflichtfeld, abgelehnte Muster und Spaltennamen für den Vorschlag.
 * Spaltennamen werden normalisiert verglichen; ein Präfix wie «S_», «A_», «B_» oder «Vertreter 1» legt die Person fest.
 * Ein Spaltenname mit «?» davor passt nur unsicher (Zuordnung mit «!», muss bestätigt werden).
 *
 * Typen: text, date (Geburtsdatum mit Plausibilität), any_date (Datum ohne Plausibilität), email, ahv (Format Pflicht,
 * falsche Prüfziffer nur Hinweis), country (ISO 3166 Alpha-2 oder Name), language (ISO 639 oder Name), relationship
 * (Mutter, Vater, andere), gender (männlich/weiblich), yesno (Ja/Nein), isr (integratives Sonderschulsetting).
 *
 * Ablage: student (Spalte am Kind), gender/isr (eigene verschlüsselte Spalte der Details), personal/schooling/special
 * (verschlüsselte Blöcke in transition_student_details), guardian/guardian_details (Erziehungsberechtigte), school,
 * class, teacher. Übernahme in Tabellen: ImportApplier.
 */
final class ImportFields
{
    public const GROUPS = [
        'student' => 'Kind',
        'school' => 'Schule und Klasse',
        'guardian1' => 'Erziehungsberechtigte Person 1',
        'guardian2' => 'Erziehungsberechtigte Person 2',
        'emergency' => 'Notfall',
        'special' => 'Besondere Angaben (Ansicht nur Sekretariat und Administration)',
        'teacher' => 'Klassenlehrperson',
    ];

    /** Felder, die für die Bildungsstatistik (BISTA) je Kind erfasst sein müssen (Entscheid Markus 09.12.2026). */
    public const BISTA = ['social_security_number', 'family_name', 'given_name', 'gender', 'born_on', 'nationality_code', 'first_language_code', 'isr'];

    /** Felder der Kind-Seite ohne Erziehungsberechtigte und Klassenlehrperson. */
    private const STUDENT_FIELDS = [
        // Kind (K1)
        'family_name' => ['Name', 'student', 'K1', 'text', true, 100, 'student', ['name', 'nachname', 'familienname', 'namesus', 'schuelername']],
        'given_name' => ['Vorname', 'student', 'K1', 'text', true, 100, 'student', ['vorname', 'vornamesus', 'schuelervorname', '?rufname']],
        'born_on' => ['Geburtsdatum', 'student', 'K1', 'date', true, 30, 'student', ['geburtsdatum', 'gebdatum', 'geboren', 'geburtstag']],
        // Kennung der Gemeinde; eine AHV-Nummer gehört nicht in dieses Feld (Auflage 39: nie als Schlüssel)
        'external_ref' => ['Externe ID (z. B. Escola-ID)', 'student', 'K1', 'text', false, 64, 'student', ['escolaid', 'externeid', 'schuelerid', 'susid', 'id', 'nummer', 'schuelernummer']],
        'social_security_number' => ['AHV-Nummer', 'student', 'K3', 'ahv', false, 20, 'student', ['ahv', 'ahvnummer', 'ahvnr', 'sozialversicherungsnummer', 'svnr']],
        // Kind (K2)
        'gender' => ['Geschlecht', 'student', 'K2', 'gender', false, 20, 'gender', ['geschlecht']],
        'nationality_code' => ['Nationalität', 'student', 'K2', 'country', false, 60, 'student', ['nationalitaet', 'staatsangehoerigkeit', 'nation']],
        'first_language_code' => ['Erstsprache', 'student', 'K2', 'language', false, 60, 'student', ['erstsprache', 'muttersprache', '?sprache']],
        'colloquial_language' => ['Umgangssprache', 'student', 'K2', 'text', false, 60, 'personal', ['umgangssprache']],
        'salutation' => ['Anrede', 'student', 'K2', 'text', false, 40, 'personal', ['anrede']],
        'title' => ['Titel', 'student', 'K2', 'text', false, 40, 'personal', ['titel']],
        'call_name' => ['Rufname', 'student', 'K2', 'text', false, 100, 'personal', ['rufname']],
        'all_given_names' => ['Alle Vornamen', 'student', 'K2', 'text', false, 200, 'personal', ['vornamen']],
        'email' => ['E-Mail', 'student', 'K2', 'email', false, 254, 'personal', ['email', '?emailgeschaeft'], ['?emailgeschaeft']],
        'mobile_phone' => ['Telefon mobil', 'student', 'K2', 'text', false, 40, 'personal', ['telefonmobil', 'mobil', 'mobile', 'natel']],
        'phone' => ['Telefon privat', 'student', 'K2', 'text', false, 40, 'student', ['telefonprivat', 'telefon', 'tel']],
        'address_type' => ['Adressart', 'student', 'K2', 'text', false, 40, 'personal', ['adressart']],
        'street_address' => ['Adresse', 'student', 'K2', 'text', false, 200, 'student', ['strasse', 'adresse', 'strasseundnr', 'wohnadresse']],
        'postal_code' => ['PLZ', 'student', 'K2', 'text', false, 10, 'student', ['plz', 'postleitzahl']],
        'locality' => ['Ort', 'student', 'K2', 'text', false, 100, 'student', ['ort', 'wohnort']],
        'country' => ['Land', 'student', 'K2', 'text', false, 60, 'personal', ['land']],
        'origin_country' => ['Herkunftsland', 'student', 'K2', 'text', false, 60, 'personal', ['herkunftsland']],
        'place_of_origin' => ['Heimatort', 'student', 'K2', 'text', false, 100, 'personal', ['heimatort']],
        'moved_in_on' => ['Zuzugsdatum', 'student', 'K2', 'any_date', false, 30, 'personal', ['zuzugsdatum']],
        'image_use' => ['Bildverwendung', 'student', 'K2', 'text', false, 100, 'personal', ['bildverwendung']],
        // Schule und Klasse
        // Schulhaus, Klasse und KLP freiwillig (Entscheid Markus 09.12.2026, Paket I2): Abgleich mit Bestehendem
        'school' => ['Schulhaus', 'school', 'K1', 'text', false, 120, 'school', ['schulhaus', 'aktuellesschulhaus', 'schule', 'schulort', 'standort']],
        'class' => ['Klasse', 'school', 'K1', 'text', false, 40, 'class', ['klasse', 'klassenname', 'klassenbezeichnung']],
        'curriculum' => ['Klassenlehrplan', 'school', 'K2', 'text', false, 60, 'schooling', ['klassenlehrplan', 'lehrplan']],
        'division' => ['Abteilung (Niveau)', 'school', 'K2', 'text', false, 20, 'schooling', ['abteilung', 'niveau']],
        'curriculum_status' => ['Lehrplanstatus', 'school', 'K2', 'text', false, 100, 'schooling', ['lehrplanstatus']],
        'teacher_text' => ['Lehrperson (Text)', 'school', 'K1', 'text', false, 120, 'schooling', ['lp', 'lehrperson']],
        'external_school' => ['Externe Schule', 'school', 'K2', 'text', false, 120, 'schooling', ['externeschule']],
        'entry_on' => ['Eintrittsdatum', 'school', 'K2', 'any_date', false, 30, 'schooling', ['eintrittsdatum', 'eintritt']],
        'kindergarten_entry_on' => ['Eintritt Kindergarten', 'school', 'K2', 'any_date', false, 30, 'schooling', ['eintrittkindergarten']],
        'previous_school_location' => ['Schulort Vorjahr', 'school', 'K2', 'text', false, 120, 'schooling', ['schulortvorjahr']],
        'bista_school_type' => ['BISTA-Code Schulart', 'school', 'K2', 'text', false, 20, 'schooling', ['bistacodesaschulart', 'bistacode']],
        // Notfall (Dritte)
        'emergency1_phone' => ['Notfall 1: Nummer', 'emergency', 'K2', 'text', false, 40, 'personal', ['notfallnummer1', 'notfalltelefonnummer']],
        'emergency1_person' => ['Notfall 1: Person', 'emergency', 'K2', 'text', false, 120, 'personal', ['notfallperson1', 'notfalltelefonperson']],
        'emergency2_phone' => ['Notfall 2: Nummer', 'emergency', 'K2', 'text', false, 40, 'personal', ['notfallnummer2', 'notfalltelefon2nummer']],
        'emergency2_person' => ['Notfall 2: Person', 'emergency', 'K2', 'text', false, 120, 'personal', ['notfallperson2', 'notfalltelefon2person']],
        // Besondere Angaben (K5, eigener Schlüssel, Ansicht nur Sekretariat, in der Liste der Schulgemeinde auch Administration, U187)
        'isr' => ['ISR (integratives Sonderschulsetting)', 'special', 'K5', 'isr', false, 200, 'isr', ['isr', 'integriertesonderschulung', 'integrativessonderschulsetting', 'sonderschulung']],
        'religion' => ['Konfession', 'special', 'K5', 'text', false, 60, 'special', ['konfession', 'religion', 'bekenntnis']],
        'complaints' => ['Beschwerden', 'special', 'K5', 'text', false, 500, 'special', ['beschwerden']],
        'allergies' => ['Allergien', 'special', 'K5', 'text', false, 500, 'special', ['allergien', 'allergienallgemein']],
        'medication' => ['Medikamente', 'special', 'K5', 'text', false, 500, 'special', ['medikamente', 'nimmtselbstaendigfolgendemedikamente']],
        'remarks' => ['Bemerkungen', 'special', 'K5', 'text', false, 1000, 'special', ['bemerkungen']],
        'diet' => ['Ernährungsform', 'special', 'K5', 'text', false, 100, 'special', ['ernaehrungsform', 'ernaehrung']],
        'no_pork' => ['Schweinefleisch-Verzicht', 'special', 'K5', 'yesno', false, 20, 'special', ['schweinefleischverzicht']],
        'food_allergies' => ['Lebensmittel-Allergien', 'special', 'K5', 'yesno', false, 20, 'special', ['lebensmittelallergien']],
        'diet_remarks' => ['Bemerkungen Ernährung', 'special', 'K5', 'text', false, 500, 'special', ['weiterebemerkungenernaehrung', 'bemerkungenernaehrung']],
    ];

    /**
     * Felder je erziehungsberechtigter Person (Präfix guardian1_/guardian2_); Spaltennamen ohne Präfix.
     *
     * @var array<string, array{0: string, 1: string, 2: int, 3: string, 4: list<string>}>
     */
    private const GUARDIAN_BASE = [
        'relationship' => ['Beziehung', 'relationship', 40, 'guardian', ['beziehungsart', 'beziehung']],
        'last_name' => ['Name', 'text', 100, 'guardian', ['name', 'nachname']],
        'first_name' => ['Vorname', 'text', 100, 'guardian', ['vorname', '?rufname']],
        'email' => ['E-Mail', 'email', 254, 'guardian', ['emailprivat', 'email']],
        'mobile_phone' => ['Mobile', 'text', 40, 'guardian', ['mobil', 'mobile', 'mobiltelefon', 'natel']],
        'salutation' => ['Anrede', 'text', 40, 'guardian_details', ['anrede']],
        'title' => ['Titel', 'text', 40, 'guardian_details', ['titel']],
        'call_name' => ['Rufname', 'text', 100, 'guardian_details', ['rufname']],
        'all_given_names' => ['Alle Vornamen', 'text', 200, 'guardian_details', ['vornamen']],
        'gender' => ['Geschlecht', 'gender', 20, 'guardian_details', ['geschlecht']],
        'born_on' => ['Geburtsdatum', 'any_date', 30, 'guardian_details', ['gebdatum', 'geburtsdatum']],
        'phone' => ['Telefon privat', 'text', 40, 'guardian_details', ['telefonprivat', 'telefon']],
        'work_phone' => ['Telefon Geschäft', 'text', 40, 'guardian_details', ['telefongeschaeft']],
        'work_email' => ['E-Mail Geschäft', 'email', 254, 'guardian_details', ['emailgeschaeft']],
        'care_of' => ['c/o', 'text', 100, 'guardian_details', ['co']],
        'street_address' => ['Adresse', 'text', 200, 'guardian_details', ['strasse', 'adresse']],
        'postal_code' => ['PLZ', 'text', 10, 'guardian_details', ['plz']],
        'locality' => ['Ort', 'text', 100, 'guardian_details', ['ort']],
        'address_type' => ['Adressart', 'text', 40, 'guardian_details', ['adressart']],
        'custody' => ['Sorgeberechtigt', 'yesno', 20, 'guardian_details', ['sorgeberechtigt']],
        'correspondence' => ['Korrespondenzberechtigt', 'yesno', 20, 'guardian_details', ['korrespondenzberechtigt']],
    ];

    /**
     * Frühere Spaltennamen ohne Präfix (Formular Sek, Stories A1–A3).
     *
     * @var array<int, array<string, list<string>>>
     */
    private const GUARDIAN_LEGACY = [
        1 => ['relationship' => ['beziehung1', 'eb1beziehung'], 'last_name' => ['mutter', 'namemutter', 'mutternachname', 'eb1name', 'erziehungsberechtigte1name'],
            'first_name' => ['vornamemutter', 'muttervorname', 'eb1vorname', 'erziehungsberechtigte1vorname'], 'email' => ['emailmutter', 'mailmutter', 'eb1email'],
            'mobile_phone' => ['mobilemutter', 'natelmutter', 'eb1mobile']],
        2 => ['relationship' => ['beziehung2', 'eb2beziehung'], 'last_name' => ['vater', 'namevater', 'vaternachname', 'eb2name', 'erziehungsberechtigte2name'],
            'first_name' => ['vornamevater', 'vatervorname', 'eb2vorname', 'erziehungsberechtigte2vorname'], 'email' => ['emailvater', 'mailvater', 'eb2email'],
            'mobile_phone' => ['mobilevater', 'natelvater', 'eb2mobile']],
    ];

    private const TEACHER_FIELDS = [
        'teacher_family_name' => ['Name', 'teacher', 'K1', 'text', false, 100, 'teacher', ['klpname', 'klpnachname', 'lehrpersonname', 'klassenlehrpersonname', 'lehrername']],
        'teacher_given_name' => ['Vorname', 'teacher', 'K1', 'text', false, 100, 'teacher', ['klpvorname', 'lehrpersonvorname', 'klassenlehrpersonvorname', 'lehrervorname']],
        'teacher_phone' => ['Telefon', 'teacher', 'K1', 'text', false, 40, 'teacher', ['klptelefon', 'klptel', 'lehrpersontelefon']],
        'teacher_email' => ['E-Mail', 'teacher', 'K1', 'email', false, 254, 'teacher', ['klpemail', 'klpmail', 'lehrpersonemail', 'klassenlehrpersonemail', 'email', 'mail']],
    ];

    /**
     * Spalten der Vorlagen, die bewusst nicht gespeichert werden, weil sie berechnet oder doppelt sind (werden beim
     * Escola-Export neu gebildet). Sie erscheinen bei «nicht übernommen» ohne «!».
     */
    public const KNOWN_IGNORED = [
        'schulgemeinde', 'gemeinde', 'sbriefanrede', 'abriefanrede', 'bbriefanrede', 'briefanrede', 'vertreterzusammengefasst',
        'aparentkey', 'bparentkey', 'parentkey', 'erstelldatum', 'id', 'susnummer', 'benutzername', 'jahrgangsstufe',
        'jahrgangsstufekommendessj',
    ];

    /**
     * Spaltennamen, die nie übernommen werden dürfen, weil sie in keiner Vorlage vorkommen (Diagnosen, Abklärungen,
     * Förderangaben), und die Aufenthaltsbewilligung (ab Werk nicht erfasst, DB-Standard RS7, #322). Solche Spalten werden schon beim Lesen verworfen, bevor ein Zwischenstand entsteht; gemeldet wird
     * nur der Spaltenname. Geschlecht, Konfession, Allergien und Medikamente sind seit #159 Teil B Felder (K2/K5).
     */
    public const FORBIDDEN_COLUMN_PARTS = [
        'diagnose', 'gesundheit', 'krankheit', 'behinderung', 'therapie', 'iq', 'abklaerung', 'spd', 'foerderplan', 'massnahme',
        'aufenthalt', 'niederlassungsbewilligung', 'auslaenderausweis',
    ];

    /** @var array<string, array{label: string, group: string, category: string, type: string, required: bool, max: int, store: string, bista: bool, reject?: array<string, string>, synonyms: list<string>, unscoped: list<string>}>|null */
    private static ?array $fields = null;

    /**
     * Alle Felder in fester Reihenfolge.
     *
     * @return array<string, array{label: string, group: string, category: string, type: string, required: bool, max: int, store: string, bista: bool, reject?: array<string, string>, synonyms: list<string>, unscoped: list<string>}>
     */
    public static function all(): array
    {
        if (self::$fields !== null) {
            return self::$fields;
        }
        $fields = [];
        // Typ als Hinweis: die Konstanten sind für phpstan zu gross, um die Form einzeln herzuleiten
        /** @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: bool, 5: int, 6: string, 7: list<string>, 8?: list<string>}> $own */
        $own = [...self::STUDENT_FIELDS];
        /** @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: bool, 5: int, 6: string, 7: list<string>, 8?: list<string>}> $teacher */
        $teacher = [...self::TEACHER_FIELDS];
        foreach ($own as $key => $definition) {
            $fields[$key] = self::entry($key, $definition);
        }
        foreach ([1, 2] as $position) {
            foreach (self::GUARDIAN_BASE as $name => [$label, $type, $max, $store, $synonyms]) {
                $legacy = self::GUARDIAN_LEGACY[$position][$name] ?? [];
                // ohne Präfix nur die früheren, eindeutigen Namen («Name Mutter»), nie «Name» oder «Strasse»
                $fields['guardian'.$position.'_'.$name] = self::entry('guardian'.$position.'_'.$name, [$label, 'guardian'.$position, 'K2', $type, false, $max, $store, $synonyms, $legacy]);
            }
        }
        foreach ($teacher as $key => $definition) {
            $fields[$key] = self::entry($key, $definition);
        }

        return self::$fields = $fields;
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3: string, 4: bool, 5: int, 6: string, 7: list<string>, 8?: list<string>}  $d
     * @return array{label: string, group: string, category: string, type: string, required: bool, max: int, store: string, bista: bool, reject?: array<string, string>, synonyms: list<string>, unscoped: list<string>}
     */
    private static function entry(string $key, array $d): array
    {
        $entry = [
            'label' => $d[0], 'group' => $d[1], 'category' => $d[2], 'type' => $d[3], 'required' => $d[4], 'max' => $d[5],
            'store' => $d[6], 'bista' => in_array($key, self::BISTA, true), 'synonyms' => $d[7], 'unscoped' => $d[8] ?? $d[7],
        ];
        if ($key === 'external_ref') {
            $entry['reject'] = ['ahv_not_allowed' => '/^756[.\s-]?\d{4}[.\s-]?\d{4}[.\s-]?\d{2}$/'];
        }

        return $entry;
    }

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
    public const GUARDIAN_FIELDS = ['relationship', 'last_name', 'first_name', 'email', 'mobile_phone', 'salutation', 'title', 'call_name',
        'all_given_names', 'gender', 'born_on', 'phone', 'work_phone', 'work_email', 'care_of', 'street_address', 'postal_code', 'locality',
        'address_type', 'custody', 'correspondence'];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** @return list<string> */
    public static function required(): array
    {
        return array_keys(array_filter(self::all(), fn (array $field): bool => $field['required']));
    }

    /** @return list<string> Felder mit dieser Ablage */
    public static function stored(string $store): array
    {
        return array_keys(array_filter(self::all(), fn (array $field): bool => $field['store'] === $store));
    }

    /** Beschriftung mit Gruppe, z. B. «Erziehungsberechtigte Person 1: E-Mail». */
    public static function label(string $key): string
    {
        $field = self::all()[$key] ?? null;
        if ($field === null) {
            return $key;
        }

        return in_array($field['group'], ['student', 'school', 'special'], true) ? $field['label'] : self::GROUPS[$field['group']].': '.$field['label'];
    }

    /**
     * Vorschlag Zielfeld → Spalte (nur Indizes).
     *
     * @param  list<string>  $headers
     * @param  array<string, string>|null  $profile  Zielfeld → Spaltenname
     * @return array<string, int|null>
     */
    public static function suggest(array $headers, ?array $profile): array
    {
        return self::suggestWithCertainty($headers, $profile)['map'];
    }

    /**
     * Vorschlag Zielfeld → Spalte mit Sicherheit (#159 Teil B, «!»): zuerst das gespeicherte Profil der Gemeinde
     * (sicher), dann bekannte Spaltennamen (sicher), dann Namen mit «?» oder ähnliche Namen (unsicher, Abstand ≤ 2).
     * Ein Präfix («S_», «A_», «B_», «Vertreter 1») beschränkt die Felder auf die Person. Jede Spalte höchstens einmal.
     *
     * @param  list<string>  $headers
     * @param  array<string, string>|null  $profile
     * @return array{map: array<string, int|null>, uncertain: list<string>}
     */
    public static function suggestWithCertainty(array $headers, ?array $profile): array
    {
        $fields = self::all();
        $map = array_fill_keys(array_keys($fields), null);
        $usedColumns = [];
        $uncertain = [];

        // 1. Profil der Gemeinde (bestätigte Spaltennamen)
        $normalizedHeaders = array_map(self::normalize(...), $headers);
        foreach ($profile ?? [] as $field => $column) {
            if (! isset($fields[$field])) {
                continue;
            }
            $found = array_search(self::normalize($column), $normalizedHeaders, true);
            if ($found !== false && ! isset($usedColumns[$found])) {
                $map[$field] = $found;
                $usedColumns[$found] = true;
            }
        }

        // 2. Kandidaten: [Güte, Rang des Namens, Spalte, Feld]; Güte 0 = sicher, 1 = Name mit «?», 2 = ähnlich
        $candidates = [];
        foreach ($headers as $index => $header) {
            if (isset($usedColumns[$index])) {
                continue;
            }
            [$scope, $rest] = self::split($header);
            if ($rest === '') {
                continue;
            }
            foreach ($fields as $key => $field) {
                if ($map[$key] !== null || ! self::inScope($field['group'], $scope)) {
                    continue;
                }
                foreach ($scope === null ? $field['unscoped'] : $field['synonyms'] as $rank => $synonym) {
                    $unsure = str_starts_with($synonym, '?');
                    $synonym = ltrim($synonym, '?');
                    if ($synonym === $rest) {
                        $candidates[] = [$unsure ? 1 : 0, $rank, $index, $key];
                    } elseif (strlen($synonym) >= 6 && strlen($rest) >= 6 && levenshtein($synonym, $rest) <= 2
                        && preg_replace('/\D/', '', $synonym) === preg_replace('/\D/', '', $rest)) {
                        // ähnlich (Tippfehler), aber nie eine andere Nummer («Person 3» ≠ «Person 1»)
                        $candidates[] = [2, $rank, $index, $key];
                    }
                }
            }
        }
        usort($candidates, fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
        foreach ($candidates as [$quality, , $index, $key]) {
            if ($map[$key] !== null || isset($usedColumns[$index])) {
                continue;
            }
            $map[$key] = $index;
            $usedColumns[$index] = true;
            if ($quality > 0) {
                $uncertain[] = $key;
            }
        }

        return ['map' => $map, 'uncertain' => $uncertain];
    }

    /**
     * Präfix und Rest eines Spaltennamens: «S_Name» → [student, name], «A_Vorname» → [guardian1, vorname],
     * «Vertreter 2 Mobiltelefon» → [guardian2, mobiltelefon], «Klasse» → [null, klasse].
     *
     * @return array{0: string|null, 1: string}
     */
    public static function split(string $header): array
    {
        $header = trim($header);
        if (preg_match('/^([SAB])[_\s]+(.+)$/u', $header, $m) === 1) {
            return [['S' => 'student', 'A' => 'guardian1', 'B' => 'guardian2'][strtoupper($m[1])], self::normalize($m[2])];
        }
        if (preg_match('/^(?:vertreter(?:in)?|erziehungsberechtigte?r?|eb)[_\s]*([12])[_\s:]+(.+)$/iu', $header, $m) === 1) {
            return ['guardian'.$m[1], self::normalize($m[2])];
        }

        return [null, self::normalize($header)];
    }

    private static function inScope(string $group, ?string $scope): bool
    {
        return match ($scope) {
            null => true,
            'student' => ! in_array($group, ['guardian1', 'guardian2', 'teacher'], true),
            default => $group === $scope,
        };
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

    /** Spalte, die bewusst nicht gespeichert wird (berechnet oder doppelt), z. B. «S_Briefanrede». */
    public static function isKnownIgnored(string $header): bool
    {
        return in_array(self::normalize($header), self::KNOWN_IGNORED, true);
    }

    /** «KLP E-Mail» → «klpemail», «Schüler-ID» → «schuelerid». */
    public static function normalize(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = strtr($name, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'é' => 'e', 'è' => 'e', 'à' => 'a']);

        return (string) preg_replace('/[^a-z0-9]/', '', $name);
    }
}
