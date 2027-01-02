<?php

namespace App\Transition\Export;

use App\Career\TransitionTakeover;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Features;
use App\Support\RegistrySettings;
use App\Support\SchoolYear;
use App\Transition\GuardianAuthority;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Parents\ImageConsent;
use App\Transition\Process\EffectivePlacement;
use App\Transition\RelationshipType;
use App\Transition\SocialSecurityNumbers;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Importdateien für CMI und Escola nach Abschluss der Klasseneinteilung (#142, Paket X, Plan p142 und p142-teil2).
 * Zwei feste Spaltenfolgen (Entscheid Markus 12.12.2026: für CMI und Escola): «escola» wie der Escola-Export der
 * Primar (Format B, 64 Spalten wie die Kopfzeile in ImportVorlagenTest, ohne Abteilung, Auflage 783) und «cmi» wie die
 * Vorlage der Sek «SUS Eintritt (CMI Import)» (Format A, 102 Spalten mit leeren Trennspalten). Kopfzeilen exakt wie
 * die Originale (auch deren Schreibfehler); am Ende beider Formate die Registry-ID (eindeutige, unveränderliche
 * Kennung des Kindes, dieselbe wie in den Dateinamen der PDFs der Verwaltung). Keine Plattform-ID (Entscheid Markus
 * 12.12.2026: aktuell ohne Nutzen, Auflage 852).
 *
 * Zeilen wie #116: nur eintretende Kinder mit massgebender Abteilung, sortiert nach Sek-Schulhaus, Sek-Klasse, Name,
 * Vorname. Werte nur über die feste Zuordnung je Spalte (Allowlist, Auflage 782), nie aus allen Feldern der Details.
 * Besondere Angaben (K5) gehören dazu (Auflage 780). Die AHV-Nummer (K3) steht nur in der Datei des Sekretariats; in der Datei der
 * Administration fehlt die Spalte ganz (#1081, Auflagen 2751, 2752). Nie: Rückseite K4, Bemerkungen der Zuteilung, Elternerklärung, Wünsche, Quelle
 * der Zuteilung, platform_id.
 */
final class EscolaImportFile
{
    public const FORMATS = ['escola', 'cmi'];

    /** Kennung am Ende beider Formate (#142, Entscheide Markus 12.12.2026) */
    public const ID_COLUMNS = ['Registry-ID'];

    /** Spalte der AHV-Nummer je Format */
    private const NUMBER_COLUMNS = ['AHV-Nummer', 'S_Sozialversicherungsnummer'];

    /** Escola-Export der Primar (Format B), Reihenfolge wie im Original. */
    public const ESCOLA_COLUMNS = [
        'ID', 'Name', 'Vorname', 'Geschlecht', 'SuS-Nummer', 'Strasse', 'PLZ', 'Ort', 'Land', 'Telefon',
        'Notfall-Telefon: Nummer', 'Notfall-Telefon: Person', 'Notfall-Telefon 2: Nummer', 'Notfall-Telefon 2: Person',
        'Heimatort', 'Nationalität', 'Umgangssprache', 'Erstsprache', 'Konfession', 'AHV-Nummer', 'Geburtstag',
        'E-Mail Geschäft', 'Escola-ID', 'Klasse', 'Jahrgangsstufe', 'Jahrgangsstufe kommendes SJ', 'Vertreter 1 Vorname',
        'Vertreter 1 Name', 'Vertreter 1 Geschlecht', 'Vertreter 2 Vorname', 'Vertreter 2 Name', 'Vertreter 2 Geschlecht',
        'Vertreter zusammengefasst', 'Vertreter 1 E-Mail privat', 'Vertreter 1 E-Mail Geschäft', 'Vertreter 1 Telefon privat',
        'Vertreter 1 Telefon Geschäft', 'Vertreter 1 Mobiltelefon', 'Vertreter 1 Strasse', 'Vertreter 1 PLZ', 'Vertreter 1 Ort',
        'Vertreter 2 E-Mail privat', 'Vertreter 2 E-Mail Geschäft', 'Vertreter 2 Telefon privat', 'Vertreter 2 Telefon Geschäft',
        'Vertreter 2 Mobiltelefon', 'Vertreter 2 Strasse', 'Vertreter 2 PLZ', 'Vertreter 2 Ort', 'Allergien allgemein',
        'nimmt selbständig folgende Medikamente', 'Weitere Bemerkungen (Ernährung)', 'Ernährungsform',
        'Schweinefleisch-Verzicht', 'Lebensmittel-Allergien', 'Erstelldatum', 'Eintritt', 'Eintritt Kindergarten',
        'Benutzername', 'Schulort Vorjahr', 'Lehrplanstatus', 'Integrierte Sonderschulung', 'Bista-Code SA/Schulart',
        'Bildverwendung',
    ];

    /** Vorlage der Sek «SUS Eintritt (CMI Import)» (Format A), leere Trennspalten als ''. */
    public const CMI_COLUMNS = [
        'Schulgemeinde', 'Gemeinde', '', 'aktuelles Schulhaus', 'Klassenlehrplan', 'Abteilung', 'Klasse', '',
        'S_Anrede', 'S_Titel', 'S_Briefanrede', 'S_Name', 'S_Vorname', 'S_Rufname', 'S_Vornamen', 'S_Geschlecht',
        'S_Konfession', 'S_Geb-Datum', '', 'S_Sozialversicherungsnummer', 'S_EMail', 'S_Telefon_Mobil', 'S_Telefon_Privat',
        'S_Adressart', 'S_Strasse', 'S_PLZ', 'S_Ort', 'S_Land', 'S_Umgangssprache', 'S_Sprache', 'S_Herkunfstsland',
        'S_Heimatort', 'S_Nationalität', 'S_Aufenthaltsbewilligung', 'S_Zuzugsdatum', '', 'Vertreter_zusammengefasst', '',
        'A_Parentkey', 'A_Anrede', 'A_Titel', 'A_Briefanrede', 'A_Name', 'A_Vorname', 'A_Rufname', 'A_Vornamen',
        'A_Geschlecht', 'A_Geb.datum', 'A_Telefon_Privat', 'A_Telefon_Geschäft', 'A_Mobil', 'A_Email_Privat',
        'A_Email_Geschäft', 'A_CO', 'A_Strasse', 'A_PLZ', 'A_Ort', 'A_Adressart', 'A_Bezieungsart', 'A_Sorgeberechtigt',
        'A_Korrespondenzberechtigt', '', 'B_Parentkey', 'B_Anrede', 'B_Titel', 'B_Briefanrede', 'B_Name', 'B_Vorname',
        'B_Rufname', 'B_Vornamen', 'B_Geschlecht', 'B_Geb.datum', 'B_Telefon_Privat', 'B_Telefon_Geschäft', 'B_Mobil',
        'B_Email_Privat', 'B_Email_Geschäft', 'B_CO', 'B_Strasse', 'B_PLZ', 'B_Ort', 'B_Adressart', 'B_Bezieungsart',
        'B_Sorgeberechtigt', 'B_Korrespondenzberechtigt', '', 'Notfall_Nummer_1', 'Notfall_Person_1', 'Notfall_Nummer_2',
        'Notfall_Person_2', '', 'Externe Schule', '', 'Eintrittsdatum', 'Erstelldatum', '', 'LP', 'ISR', 'Beschwerden',
        'Allergien', 'Medikamente', 'Bemerkungen',
    ];

    /** Spalte → Wert (Schlüssel aus values()); fehlende Spalten bleiben leer (berechnet in Escola bzw. unbekannt). */
    private const ESCOLA_MAP = [
        'ID' => 'escola_id', 'Name' => 'family_name', 'Vorname' => 'given_name', 'Geschlecht' => 'gender',
        'Strasse' => 'street_address', 'PLZ' => 'postal_code', 'Ort' => 'locality', 'Land' => 'country', 'Telefon' => 'phone',
        'Notfall-Telefon: Nummer' => 'emergency1_phone', 'Notfall-Telefon: Person' => 'emergency1_person',
        'Notfall-Telefon 2: Nummer' => 'emergency2_phone', 'Notfall-Telefon 2: Person' => 'emergency2_person',
        'Heimatort' => 'place_of_origin', 'Nationalität' => 'nationality', 'Umgangssprache' => 'colloquial_language',
        'Erstsprache' => 'first_language', 'Konfession' => 'religion', 'AHV-Nummer' => 'social_security_number',
        'Geburtstag' => 'born_on', 'E-Mail Geschäft' => 'email', 'Escola-ID' => 'escola_id', 'Klasse' => 'secondary_class',
        'Vertreter 1 Vorname' => 'g1_first_name', 'Vertreter 1 Name' => 'g1_last_name', 'Vertreter 1 Geschlecht' => 'g1_gender',
        'Vertreter 2 Vorname' => 'g2_first_name', 'Vertreter 2 Name' => 'g2_last_name', 'Vertreter 2 Geschlecht' => 'g2_gender',
        'Vertreter zusammengefasst' => 'guardians_combined',
        'Vertreter 1 E-Mail privat' => 'g1_email', 'Vertreter 1 E-Mail Geschäft' => 'g1_work_email',
        'Vertreter 1 Telefon privat' => 'g1_phone', 'Vertreter 1 Telefon Geschäft' => 'g1_work_phone',
        'Vertreter 1 Mobiltelefon' => 'g1_mobile_phone', 'Vertreter 1 Strasse' => 'g1_street_address',
        'Vertreter 1 PLZ' => 'g1_postal_code', 'Vertreter 1 Ort' => 'g1_locality',
        'Vertreter 2 E-Mail privat' => 'g2_email', 'Vertreter 2 E-Mail Geschäft' => 'g2_work_email',
        'Vertreter 2 Telefon privat' => 'g2_phone', 'Vertreter 2 Telefon Geschäft' => 'g2_work_phone',
        'Vertreter 2 Mobiltelefon' => 'g2_mobile_phone', 'Vertreter 2 Strasse' => 'g2_street_address',
        'Vertreter 2 PLZ' => 'g2_postal_code', 'Vertreter 2 Ort' => 'g2_locality',
        'Allergien allgemein' => 'allergies', 'nimmt selbständig folgende Medikamente' => 'medication',
        'Weitere Bemerkungen (Ernährung)' => 'diet_remarks', 'Ernährungsform' => 'diet', 'Schweinefleisch-Verzicht' => 'no_pork',
        'Lebensmittel-Allergien' => 'food_allergies', 'Erstelldatum' => 'created_on', 'Eintritt' => 'entry_on', 'Eintritt Kindergarten' => 'kindergarten_entry_on',
        'Schulort Vorjahr' => 'primary_school', 'Lehrplanstatus' => 'curriculum_status', 'Integrierte Sonderschulung' => 'isr_text',
        'Bista-Code SA/Schulart' => 'bista_school_type', 'Bildverwendung' => 'image_use',
    ];

    private const CMI_MAP = [
        'Schulgemeinde' => 'municipality', 'aktuelles Schulhaus' => 'secondary_house', 'Klassenlehrplan' => 'curriculum',
        'Abteilung' => 'division', 'Klasse' => 'secondary_class',
        'S_Anrede' => 'salutation', 'S_Titel' => 'title', 'S_Briefanrede' => 'letter_salutation', 'S_Name' => 'family_name',
        'S_Vorname' => 'given_name', 'S_Rufname' => 'call_name', 'S_Vornamen' => 'all_given_names', 'S_Geschlecht' => 'gender',
        'S_Konfession' => 'religion', 'S_Geb-Datum' => 'born_on', 'S_Sozialversicherungsnummer' => 'social_security_number',
        'S_EMail' => 'email', 'S_Telefon_Mobil' => 'mobile_phone', 'S_Telefon_Privat' => 'phone', 'S_Adressart' => 'address_type',
        'S_Strasse' => 'street_address', 'S_PLZ' => 'postal_code', 'S_Ort' => 'locality', 'S_Land' => 'country',
        'S_Umgangssprache' => 'colloquial_language', 'S_Sprache' => 'first_language', 'S_Herkunfstsland' => 'origin_country',
        'S_Heimatort' => 'place_of_origin', 'S_Nationalität' => 'nationality', 'S_Aufenthaltsbewilligung' => 'residence_permit',
        'S_Zuzugsdatum' => 'moved_in_on', 'Vertreter_zusammengefasst' => 'guardians_combined',
        'Notfall_Nummer_1' => 'emergency1_phone', 'Notfall_Person_1' => 'emergency1_person',
        'Notfall_Nummer_2' => 'emergency2_phone', 'Notfall_Person_2' => 'emergency2_person',
        'Externe Schule' => 'external_school', 'Eintrittsdatum' => 'entry_on', 'Erstelldatum' => 'created_on', 'LP' => 'secondary_class_teacher', 'ISR' => 'isr', 'Beschwerden' => 'complaints',
        'Allergien' => 'allergies', 'Medikamente' => 'medication', 'Bemerkungen' => 'remarks',
    ];

    /** Felder je erziehungsberechtigter Person in der Vorlage (Präfix A_ = Person 1, B_ = Person 2). */
    private const CMI_GUARDIAN = [
        'Anrede' => 'salutation', 'Titel' => 'title', 'Briefanrede' => 'letter_salutation', 'Name' => 'last_name',
        'Vorname' => 'first_name', 'Rufname' => 'call_name', 'Vornamen' => 'all_given_names', 'Geschlecht' => 'gender',
        'Geb.datum' => 'born_on', 'Telefon_Privat' => 'phone', 'Telefon_Geschäft' => 'work_phone', 'Mobil' => 'mobile_phone',
        'Email_Privat' => 'email', 'Email_Geschäft' => 'work_email', 'CO' => 'care_of', 'Strasse' => 'street_address',
        'PLZ' => 'postal_code', 'Ort' => 'locality', 'Adressart' => 'address_type', 'Bezieungsart' => 'relationship',
        'Sorgeberechtigt' => 'custody', 'Korrespondenzberechtigt' => 'correspondence',
    ];

    /**
     * Schützenswerte Angaben (Wertschlüssel): AHV-Nummer, besondere Angaben (K5), Sprache und Herkunft. Nur zur Kennzeichnung
     * im Vergleich der Dateien (#644).
     */
    private const SENSITIVE = [
        'social_security_number', 'isr', 'isr_text', 'religion', 'complaints', 'allergies', 'medication', 'remarks', 'diet', 'no_pork',
        'food_allergies', 'diet_remarks', 'first_language', 'colloquial_language', 'nationality', 'place_of_origin', 'origin_country',
    ];

    /**
     * Spalten der Datei ohne die leeren Trennspalten: schützenswert, und ob die Registry die Spalte nie füllt.
     *
     * @return list<array{name: string, sensitive: bool, empty: bool}>
     */
    public static function fields(string $format, bool $number = false): array
    {
        $fields = [];
        $keys = self::columnMap($format, $number);
        foreach (self::columns($format, $number) as $i => $name) {
            if ($name !== '') {
                $fields[] = [
                    'name' => $name,
                    'sensitive' => in_array($keys[$i], self::SENSITIVE, true),
                    // Aufenthaltsbewilligung wird nicht weitergegeben (RS7, 1427)
                    'empty' => $keys[$i] === null || $keys[$i] === 'residence_permit',
                ];
            }
        }

        return $fields;
    }

    /**
     * @param  bool  $number  mit der Spalte der AHV-Nummer (nur Sekretariat); sonst fehlt sie, statt leer zu sein: Eine leere Spalte könnte
     *                        beim Einlesen eine vorhandene Nummer löschen
     * @return list<string>
     */
    public static function columns(string $format, bool $number = false): array
    {
        $columns = [...($format === 'cmi' ? self::CMI_COLUMNS : self::ESCOLA_COLUMNS), ...self::ID_COLUMNS];

        return $number ? $columns : array_values(array_filter($columns, fn (string $column): bool => ! in_array($column, self::NUMBER_COLUMNS, true)));
    }

    /**
     * Export nur nach Abschluss der Klasseneinteilung (#31, F8). Ruht die Klasseneinteilung (#344), stehen die Dateien
     * jederzeit bereit; Schulhaus und Klasse der Sek bleiben dann leer (Entscheid Markus vom 17.12.2026).
     */
    public static function available(TransitionRound $round): bool
    {
        return ! Features::classAssignment() || $round->placement_completed_at !== null;
    }

    /**
     * Zeilen der Datei (ohne Kopfzeile).
     *
     * @return list<array{student: TransitionStudent, row: list<string>}>
     */
    public static function rows(TransitionRound $round, string $format, bool $number = false): array
    {
        $map = self::columnMap($format, $number);
        $today = now()->format('d.m.Y');
        // Beginn des Schuljahres wie beim Eintritt in die Schullaufbahn (TransitionTakeover)
        $entry = TransitionTakeover::schoolYearBegin($round)->format('d.m.Y');
        $entries = [];
        foreach (self::students($round) as $student) {
            // Eintritt an eine andere Schule (#324, Auflage 1233) wie «nicht eintretend»
            $placement = ! $student->isNotPlaced() ? EffectivePlacement::of($student) : null;
            if ($placement === null) {
                continue;
            }
            $values = self::values($student, $placement->division->value, $today, $entry);
            $entries[] = [
                'student' => $student,
                'sort' => [
                    self::sortKey($values['secondary_house']), self::sortKey($values['secondary_class']),
                    self::sortKey($student->family_name), self::sortKey($student->given_name), $student->id,
                ],
                'row' => array_map(fn (?string $key): string => $key === null ? '' : ($values[$key] ?? ''), $map),
            ];
        }
        usort($entries, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_map(fn (array $e): array => ['student' => $e['student'], 'row' => $e['row']], $entries);
    }

    /** Dateiname ohne Namen, z. B. «escola-import-sj-27-28.csv» bzw. «cmi-import-sj-27-28.csv» (Auflage 784). */
    public static function fileName(TransitionRound $round, string $format, bool $number = false): string
    {
        $year = Str::slug(str_replace(['/', "\u{00A0}"], ['-', ' '], SchoolYear::format($round->school_year_start)));

        return ($format === 'cmi' ? 'cmi-import-' : 'escola-import-').($number ? 'ahv-' : '').$year.'.csv';
    }

    /**
     * Wertschlüssel je Spalte in Spaltenfolge (null = leer).
     *
     * @return list<string|null>
     */
    private static function columnMap(string $format, bool $number): array
    {
        $map = [];
        foreach (self::columns($format, $number) as $column) {
            if (in_array($column, self::ID_COLUMNS, true)) {
                $map[] = 'registry_id';

                continue;
            }
            if ($format === 'escola') {
                $map[] = self::ESCOLA_MAP[$column] ?? null;

                continue;
            }
            if (preg_match('/^([AB])_(.+)$/', $column, $m) === 1 && isset(self::CMI_GUARDIAN[$m[2]])) {
                $map[] = ($m[1] === 'A' ? 'g1_' : 'g2_').self::CMI_GUARDIAN[$m[2]];

                continue;
            }
            $map[] = self::CMI_MAP[$column] ?? null;
        }

        return $map;
    }

    /**
     * Alle Werte eines Kindes als Text (Allowlist: nur diese Schlüssel, Auflage 782).
     *
     * @return array<string, string>
     */
    private static function values(TransitionStudent $student, string $division, string $today, string $entry): array
    {
        $details = $student->details;
        $personal = HandoverConsent::limit($student, 'transition_student_details.personal', $details->personal ?? []);
        $schooling = HandoverConsent::limit($student, 'transition_student_details.schooling', $details->schooling ?? []);
        $special = HandoverConsent::limit($student, 'transition_student_details.special', $details->special ?? []);
        $p = fn (string $key): string => (string) ($personal[$key] ?? '');
        $s = fn (string $key): string => (string) ($schooling[$key] ?? '');
        $k5 = fn (string $key): string => (string) ($special[$key] ?? '');
        $gender = $details?->gender;
        $isr = HandoverConsent::allows($student) ? $details?->isr : null;
        $escolaId = $student->escola_link_confirmed_at !== null && $student->escola_student_id !== null ? (string) $student->escola_student_id : '';

        $values = [
            'registry_id' => $student->id,
            'escola_id' => $escolaId,
            'family_name' => $student->family_name,
            'given_name' => $student->given_name,
            'born_on' => $student->born_on->format('d.m.Y'),
            'gender' => self::gender($gender),
            'social_security_number' => (string) SocialSecurityNumbers::output($student),
            'nationality' => $p('nationality_text') !== '' ? $p('nationality_text') : (string) $student->nationality_code,
            'first_language' => $p('first_language_text') !== '' ? $p('first_language_text') : (string) $student->first_language_code,
            'street_address' => (string) $student->street_address,
            'postal_code' => (string) $student->postal_code,
            'locality' => (string) $student->locality,
            'phone' => (string) $student->phone,
            'salutation' => $p('salutation'),
            'title' => $p('title'),
            'letter_salutation' => match ($gender) {
                'female' => 'Liebe '.$student->given_name,
                'male' => 'Lieber '.$student->given_name,
                default => '',
            },
            'call_name' => $p('call_name'),
            'all_given_names' => $p('all_given_names'),
            'email' => $p('email'),
            'mobile_phone' => $p('mobile_phone'),
            'address_type' => $p('address_type'),
            'country' => $p('country'),
            'colloquial_language' => $p('colloquial_language'),
            'origin_country' => $p('origin_country'),
            'place_of_origin' => $p('place_of_origin'),
            'residence_permit' => null,   // wird nicht weitergegeben (RS7, 1427): die Spalte der Vorlage bleibt leer
            'moved_in_on' => self::date($p('moved_in_on')),
            // Antworten im Elternzugang gehen der Angabe der Gemeinde vor (#878)
            'image_use' => ImageConsent::text($student) ?? $p('image_use'),
            'emergency1_phone' => $p('emergency1_phone'),
            'emergency1_person' => $p('emergency1_person'),
            'emergency2_phone' => $p('emergency2_phone'),
            'emergency2_person' => $p('emergency2_person'),
            // Schule: Sek aus der Klasseneinteilung, Primar als Herkunft
            'municipality' => $student->municipality->name,
            'primary_school' => $student->schoolName(),
            // ruht die Klasseneinteilung (#344), bleiben beide Spalten leer, auch bei früheren Einteilungen
            'secondary_house' => Features::classAssignment() ? ($student->classAssignment?->house->name ?? '') : '',
            'secondary_class' => Features::classAssignment() ? ($student->classAssignment?->secondaryClass->name ?? '') : '',
            // vorgesehene Klassenlehrperson der Sek (#736); nur CMI, leer ohne Klasse oder ohne erfasste Lehrperson
            'secondary_class_teacher' => Features::classAssignment() ? (string) $student->classAssignment?->secondaryClass?->teacher_name : '',
            'division' => $division,
            'curriculum' => $s('curriculum'),
            'curriculum_status' => $s('curriculum_status'),
            'external_school' => $s('external_school'),
            'kindergarten_entry_on' => self::date($s('kindergarten_entry_on')),
            'bista_school_type' => $s('bista_school_type'),
            'created_on' => $today,
            'entry_on' => $entry,
            // besondere Angaben (K5)
            'isr' => self::yesNo($isr),
            'isr_text' => $k5('isr_text') !== '' ? $k5('isr_text') : self::yesNo($isr),
            'religion' => $k5('religion'),
            'complaints' => $k5('complaints'),
            'allergies' => $k5('allergies'),
            'medication' => $k5('medication'),
            'remarks' => $k5('remarks'),
            'diet' => $k5('diet'),
            'no_pork' => self::yesNo($k5('no_pork')),
            'food_allergies' => self::yesNo($k5('food_allergies')),
            'diet_remarks' => $k5('diet_remarks'),
        ];

        $names = [];
        foreach ([1, 2] as $position) {
            // weder erziehungs- noch informationsberechtigt (#877): nicht als Vertretung weitergeben
            $guardian = $student->guardians->first(fn (TransitionGuardian $g): bool => $g->position === $position && $g->authority !== GuardianAuthority::None);
            foreach (self::guardianValues($guardian) as $key => $value) {
                $values['g'.$position.'_'.$key] = $value;
            }
            if ($guardian instanceof TransitionGuardian) {
                $names[] = trim(($guardian->first_name ?? '').' '.$guardian->last_name);
            }
        }
        $values['guardians_combined'] = implode(' und ', $names);

        return $values;
    }

    /** @return array<string, string> */
    private static function guardianValues(?TransitionGuardian $guardian): array
    {
        if ($guardian === null) {
            return [];
        }
        $d = $guardian->details ?? [];
        $v = fn (string $key): string => (string) ($d[$key] ?? '');
        $gender = $v('gender') !== '' ? $v('gender') : (string) $guardian->relationship_type->gender();

        return [
            'salutation' => $v('salutation'),
            'title' => $v('title'),
            'letter_salutation' => match ($gender) {
                'female' => 'Sehr geehrte Frau '.$guardian->last_name,
                'male' => 'Sehr geehrter Herr '.$guardian->last_name,
                default => '',
            },
            'last_name' => $guardian->last_name,
            'first_name' => (string) $guardian->first_name,
            'call_name' => $v('call_name'),
            'all_given_names' => $v('all_given_names'),
            'gender' => self::gender($gender),
            'born_on' => self::date($v('born_on')),
            'phone' => $v('phone'),
            'work_phone' => $v('work_phone'),
            'mobile_phone' => (string) $guardian->mobile_phone,
            'email' => (string) $guardian->email,
            'work_email' => $v('work_email'),
            'care_of' => $v('care_of'),
            'street_address' => $v('street_address'),
            'postal_code' => $v('postal_code'),
            'locality' => $v('locality'),
            'address_type' => $v('address_type'),
            'relationship' => match ($guardian->relationship_type) {
                RelationshipType::Mother => 'Mutter',
                RelationshipType::Father => 'Vater',
                default => 'andere',
            },
            'custody' => self::yesNo($v('custody')),
            'correspondence' => self::yesNo($v('correspondence')),
        ];
    }

    private static function gender(?string $gender): string
    {
        return match ($gender) {
            'male' => 'männlich',
            'female' => 'weiblich',
            'diverse' => RegistrySettings::escolaDiverse(),
            default => '',
        };
    }

    private static function yesNo(?string $value): string
    {
        return match ($value) {
            'yes' => 'Ja',
            'no' => 'Nein',
            default => '',
        };
    }

    /** «2015-03-04» → «04.03.2015»; andere Formen unverändert. */
    private static function date(string $value): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1 ? $m[3].'.'.$m[2].'.'.$m[1] : $value;
    }

    /** @return Collection<int, TransitionStudent> */
    private static function students(TransitionRound $round): Collection
    {
        return TransitionStudent::query()
            ->where('transition_round_id', $round->id)
            ->with(['transitionClass.school', 'municipality', 'placementDecisions', 'form', 'details', 'guardians',
                'classAssignment.house', 'classAssignment.secondaryClass'])
            ->get();
    }

    private static function sortKey(string $value): string
    {
        return Str::lower(Str::ascii($value));
    }
}
