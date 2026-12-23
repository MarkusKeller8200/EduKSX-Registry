<?php

namespace Tests\Feature;

use App\Casts\SpecialDetailsEncrypted;
use App\Models\ImportRun;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Transition\Import\ImportFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Options as WriterOptions;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Import der beiden Formate der Gemeindelisten (#159 Teil B): Vorlage der Sek («SUS Eintritt (CMI Import)» mit
 * Anleitung und Auswahlliste) und Escola-Export der Primar. Nur die Spaltennamen entsprechen den echten Listen; alle
 * Werte sind erfunden. Prüft Blattwahl, Zuordnung mit «!», Ablage aller Felder (K5 mit eigenem Schlüssel) und BISTA.
 */
final class ImportVorlagenTest extends TestCase
{
    use RefreshDatabase;

    /** Kopfzeile der Vorlage der Sek (Reihenfolge wie im Original, leere Trennspalten als ''). */
    private const SEK_TEMPLATE = [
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

    /** Kopfzeile des Escola-Exports der Primar. */
    private const ESCOLA_EXPORT = [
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

    /** Klassenlehrperson als eigene Spalten (seit Paket I2 freiwillig): so ist die Zuordnung zur Klasse mitgeprüft. */
    private const KLP = ['KLP Name', 'KLP Vorname', 'KLP E-Mail'];

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->signIn('secretariat');
    }

    /** @return array<string, string> erfundenes Kind in der Vorlage der Sek */
    private function sekChild(string $family, string $given, array $override = []): array
    {
        return $override + [
            'Schulgemeinde' => 'Primarschule Beispielhausen', 'Gemeinde' => 'Beispielhausen', 'aktuelles Schulhaus' => 'Schulhaus Bühl',
            'Klassenlehrplan' => 'Lehrplan 21', 'Abteilung' => 'B', 'Klasse' => '6a', 'S_Anrede' => 'Frau', 'S_Briefanrede' => 'Liebe',
            'S_Name' => $family, 'S_Vorname' => $given, 'S_Rufname' => $given, 'S_Vornamen' => $given.' Erfunden',
            'S_Geschlecht' => 'weiblich', 'S_Konfession' => 'Erfundene-Konfession', 'S_Geb-Datum' => '12.03.2015',
            'S_Sozialversicherungsnummer' => '756.0000.0000.02', 'S_Strasse' => 'Musterweg 1', 'S_PLZ' => '8000',
            'S_Ort' => 'Beispielstadt', 'S_Land' => 'Schweiz', 'S_Aufenthaltsbewilligung' => 'MERK-AUFENTHALT', 'S_Umgangssprache' => 'Deutsch', 'S_Sprache' => 'Albanisch',
            'S_Herkunfstsland' => 'Kosovo', 'S_Heimatort' => 'Beispieldorf', 'S_Nationalität' => 'Kosovo',
            'Vertreter_zusammengefasst' => 'Erfunden zusammengefasst', 'A_Anrede' => 'Frau', 'A_Name' => $family, 'A_Vorname' => 'Erika',
            'A_Mobil' => '079 000 00 01', 'A_Email_Privat' => 'erika@example.org', 'A_Strasse' => 'Musterweg 1', 'A_PLZ' => '8000',
            'A_Ort' => 'Beispielstadt', 'A_Adressart' => 'Privat', 'A_Bezieungsart' => 'Mutter', 'A_Sorgeberechtigt' => 'Ja',
            'A_Korrespondenzberechtigt' => 'Ja', 'B_Anrede' => 'Herr', 'B_Name' => $family, 'B_Vorname' => 'Hans',
            'B_Strasse' => 'Andere Gasse 2', 'B_PLZ' => '8001', 'B_Ort' => 'Beispielstadt', 'B_Bezieungsart' => 'Vater',
            'B_Sorgeberechtigt' => 'Ja', 'B_Korrespondenzberechtigt' => 'Nein', 'Notfall_Nummer_1' => '044 000 00 09',
            'Notfall_Person_1' => 'Erfundene Nachbarin', 'LP' => 'Kälin Jürg', 'ISR' => 'Nein', 'Allergien' => 'Erfundene-Allergie',
            'Medikamente' => 'Erfundenes-Medikament',
            'KLP Name' => 'Kälin', 'KLP Vorname' => 'Jürg', 'KLP E-Mail' => 'k.kaelin@example.org',
        ];
    }

    /**
     * Arbeitsmappe wie die Vorlage: Anleitung vorne, Liste, Auswahlliste hinten.
     *
     * @param  list<string>  $header
     * @param  list<array<string, string>>  $children
     */
    private function sekWorkbook(array $header, array $children): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx-test');
        $writer = new Writer(new WriterOptions(SHOULD_USE_INLINE_STRINGS: false));
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('ANLEITUNG');
        foreach (['Anleitung:', 'Die orangen Spalten müssen eingeliefert werden.', 'Erfundener Hinweistext'] as $line) {
            $writer->addRow(Row::fromValues(['', $line]));
        }
        $writer->addNewSheetAndMakeItCurrent()->setName('SUS Eintritt (CMI Import)');
        $writer->addRow(Row::fromValues($header));
        foreach ($children as $child) {
            $writer->addRow(Row::fromValues(array_map(fn (string $column): string => $child[$column] ?? '', $header)));
        }
        $writer->addNewSheetAndMakeItCurrent()->setName('Abteilungen');
        foreach ([['', 'Abteilung'], ['', '-'], ['', 'A'], ['', 'B'], ['', 'C']] as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    private function upload(string $content, string $name): ImportRun
    {
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
            'new_municipality_name' => 'Primarschule Beispielhausen',
        ])->assertRedirect();

        return ImportRun::query()->latest()->firstOrFail();
    }

    public function test_vorlage_der_sek_anleitung_wird_uebersprungen_und_alle_felder_werden_uebernommen(): void
    {
        $header = [...self::SEK_TEMPLATE, ...self::KLP];
        $run = $this->upload($this->sekWorkbook($header, [
            $this->sekChild('Bärtschi', 'Zoë'),
            // ohne AHV-Nummer und ohne Geschlecht: übernommen, aber für die BISTA unvollständig
            $this->sekChild('Testerin', 'Léa', ['S_Sozialversicherungsnummer' => '', 'S_Geschlecht' => '', 'B_Name' => '', 'B_Vorname' => '']),
        ]), 'vorlage.xlsx');

        // Blatt mit der Liste statt «ANLEITUNG»; leere Trennspalten heissen «Spalte N»
        $this->assertSame(2, $run->row_count);
        $this->assertSame('Schulgemeinde', $run->source_columns[0]);
        $this->assertSame('Spalte 3', $run->source_columns[2]);
        $this->assertSame(['S_Aufenthaltsbewilligung'], $run->dropped_columns);   // RS7: nicht erfasst
        $this->assertStringNotContainsString('MERK-AUFENTHALT', (string) json_encode($run->rows()->get()->pluck('values')));

        $suggestion = ImportFields::suggestWithCertainty($run->source_columns, null);
        $index = fn (string $column): int => (int) array_search($column, $run->source_columns, true);
        $map = $suggestion['map'];
        $this->assertSame($index('S_Name'), $map['family_name']);
        $this->assertSame($index('S_Geb-Datum'), $map['born_on']);
        $this->assertSame($index('S_Geschlecht'), $map['gender']);
        $this->assertSame($index('aktuelles Schulhaus'), $map['school']);
        $this->assertSame($index('A_Name'), $map['guardian1_last_name']);
        $this->assertSame($index('B_Korrespondenzberechtigt'), $map['guardian2_correspondence']);
        $this->assertSame($index('Notfall_Person_1'), $map['emergency1_person']);
        $this->assertSame($index('ISR'), $map['isr']);
        // Tippfehler der Vorlage und mehrdeutige Namen: unsicher («!»)
        $this->assertEqualsCanonicalizing(
            ['first_language_code', 'origin_country', 'guardian1_relationship', 'guardian2_relationship'],
            $suggestion['uncertain'],
        );

        $this->get('/verwaltung/importe/'.$run->id.'/zuordnung')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/import/mapping')
            ->where('uncertain', $suggestion['uncertain'])
            ->where('knownIgnoredColumns', ['Schulgemeinde', 'Gemeinde', 'S_Briefanrede', 'Vertreter_zusammengefasst', 'A_Parentkey',
                'A_Briefanrede', 'B_Parentkey', 'B_Briefanrede', 'Erstelldatum']));

        // ohne Bestätigung keine Übernahme
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => $map])
            ->assertSessionHasErrors(['map.first_language_code', 'map.origin_country', 'map.guardian1_relationship', 'map.guardian2_relationship']);
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => $map, 'confirmed' => $suggestion['uncertain']])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');

        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.valid', 2)
            ->where('summary.errors', 0)
            ->where('summary.bista_incomplete', 1)
            ->where('validRows.1.bista_missing', ['AHV-Nummer', 'Geschlecht']));

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();

        $zoe = TransitionStudent::query()->where('given_name', 'Zoë')->firstOrFail();
        $this->assertSame(['XK', 'sq'], [$zoe->nationality_code, $zoe->first_language_code]);
        $details = TransitionStudentDetail::query()->where('transition_student_id', $zoe->id)->firstOrFail();
        $this->assertSame('female', $details->gender);
        $this->assertSame('no', $details->isr);
        $this->assertSame('Kosovo', $details->personal['nationality_text'] ?? null);
        $this->assertSame('Albanisch', $details->personal['first_language_text'] ?? null);
        $this->assertSame('Erfundene Nachbarin', $details->personal['emergency1_person'] ?? null);
        $this->assertSame('B', $details->schooling['division'] ?? null);
        $this->assertSame('Kälin Jürg', $details->schooling['teacher_text'] ?? null);
        $this->assertSame('Erfundene-Allergie', $details->special['allergies'] ?? null);
        $this->assertSame('Erfundene-Konfession', $details->special['religion'] ?? null);

        // K5 mit eigenem Schlüssel: weder Klartext noch mit dem App-Schlüssel lesbar
        $raw = (array) DB::table('transition_student_details')->where('id', $details->id)->first();
        $this->assertStringNotContainsString('Erfundene-Allergie', (string) $raw['special']);
        $this->assertSame('Erfundene-Allergie', json_decode(SpecialDetailsEncrypted::encrypter()->decryptString((string) $raw['special']), true)['allergies']);
        $this->assertThrows(fn () => Crypt::decryptString((string) $raw['special']));
        $this->assertStringNotContainsString('female', (string) $raw['gender']);
        $this->assertArrayNotHasKey('special', $details->toArray());
        // Historie ohne Werte
        foreach (DB::table('data_changes')->where('subject_type', 'transition_student_details')->pluck('changes') as $changes) {
            $this->assertStringNotContainsString('Erfundene', (string) $changes);
        }

        // Vorlage: A = Mutter, B = Vater; Adresse und Berechtigungen je Person
        $guardians = $zoe->guardians()->orderBy('position')->get();
        $this->assertSame(['mother', 'father'], $guardians->map(fn (TransitionGuardian $g): string => $g->relationship_type->value)->all());
        $this->assertSame('Andere Gasse 2', $guardians[1]->details['street_address'] ?? null);
        $this->assertSame(['yes', 'no'], [$guardians[1]->details['custody'] ?? null, $guardians[1]->details['correspondence'] ?? null]);

        // zweites Kind: Vater ohne Name, aber mit Adresse → keine zweite Person, kein Fehler
        $lea = TransitionStudent::query()->where('given_name', 'Léa')->firstOrFail();
        $this->assertSame(1, $lea->guardians()->count());
        $this->assertNull(TransitionStudentDetail::query()->where('transition_student_id', $lea->id)->value('gender'));

        // bestätigte Zuordnung steht im Profil der Gemeinde: beim nächsten Mal sicher
        $profile = $run->municipality()->firstOrFail()->import_column_map;
        $this->assertSame([], ImportFields::suggestWithCertainty($run->source_columns, $profile)['uncertain']);
    }

    public function test_escola_export_wird_erkannt(): void
    {
        $header = [...self::ESCOLA_EXPORT, 'Schulhaus', ...self::KLP];
        $values = [
            'ID' => '101', 'Name' => 'Beispiel', 'Vorname' => 'Noah', 'Geschlecht' => 'm', 'Geburtstag' => '01.07.2015',
            'AHV-Nummer' => '756.0000.0000.02', 'Nationalität' => 'Schweiz', 'Erstsprache' => 'Deutsch', 'Escola-ID' => '101',
            'Klasse' => '6b', 'Schulhaus' => 'Schulhaus Lättenwiesen', 'Vertreter 1 Vorname' => 'Anna', 'Vertreter 1 Name' => 'Beispiel',
            'Vertreter 1 Geschlecht' => 'weiblich', 'Vertreter 1 Mobiltelefon' => '+41 79 000 00 03', 'Integrierte Sonderschulung' => 'keine',
            'Schweinefleisch-Verzicht' => 'Nein', 'Benutzername' => 'erfunden.login', 'KLP Name' => 'Frei', 'KLP Vorname' => 'Anna',
            'KLP E-Mail' => 'a.frei@example.org',
        ] + array_fill_keys($header, '');
        $csv = implode(';', $header)."\r\n".implode(';', array_map(fn (string $c): string => $values[$c], $header))."\r\n";
        $run = $this->upload($csv, 'export.csv');

        $suggestion = ImportFields::suggestWithCertainty($run->source_columns, null);
        $index = fn (string $column): int => (int) array_search($column, $run->source_columns, true);
        $this->assertSame($index('Escola-ID'), $suggestion['map']['external_ref'], 'Escola-ID vor «ID»');
        $this->assertSame($index('Geburtstag'), $suggestion['map']['born_on']);
        $this->assertSame($index('Vertreter 1 Name'), $suggestion['map']['guardian1_last_name']);
        $this->assertSame($index('Vertreter 2 Mobiltelefon'), $suggestion['map']['guardian2_mobile_phone']);
        $this->assertSame($index('Notfall-Telefon 2: Person'), $suggestion['map']['emergency2_person']);
        $this->assertSame($index('Bista-Code SA/Schulart'), $suggestion['map']['bista_school_type']);
        $this->assertSame(['email'], $suggestion['uncertain'], '«E-Mail Geschäft» des Kindes ist unsicher');
        $this->assertNotContains($index('Benutzername'), array_filter($suggestion['map']));

        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => $suggestion['map'], 'confirmed' => ['email']])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();

        $noah = TransitionStudent::query()->where('given_name', 'Noah')->firstOrFail();
        $this->assertSame(['101', 'CH', 'de'], [$noah->external_ref, $noah->nationality_code, $noah->first_language_code]);
        $details = TransitionStudentDetail::query()->where('transition_student_id', $noah->id)->firstOrFail();
        $this->assertSame(['male', 'no'], [$details->gender, $details->isr]);
        $this->assertSame('no', $details->special['no_pork'] ?? null);
        $this->assertSame('female', $noah->guardians()->firstOrFail()->details['gender'] ?? null);
        $this->assertStringNotContainsString('erfunden.login', json_encode([$details->personal, $details->schooling]) ?: '');
    }

    public function test_spalteninhalt_passt_nicht_zum_typ_ergibt_ausrufezeichen(): void
    {
        $header = ['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Geburtsdatum', 'Geschlecht', ...self::KLP];
        $csv = implode(';', $header)."\r\n".implode(';', ['Schulhaus Bühl', '6a', 'Bärtschi', 'Zoë', '12.03.2015', 'Erfunden-kein-Geschlecht', 'Kälin', 'Jürg', 'k.kaelin@example.org'])."\r\n";
        $run = $this->upload($csv, 'liste.csv');

        $this->get('/verwaltung/importe/'.$run->id.'/zuordnung')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('uncertain', ['gender']));
    }

    public function test_ohne_schluessel_k5_wird_der_upload_abgelehnt(): void
    {
        config(['registry.special_details_key' => '']);
        $csv = implode(';', ['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Geburtsdatum', ...self::KLP])."\r\n"
            .implode(';', ['Schulhaus Bühl', '6a', 'Bärtschi', 'Zoë', '12.03.2015', 'Kälin', 'Jürg', 'k.kaelin@example.org'])."\r\n";

        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', $csv),
            'new_municipality_name' => 'Primarschule Beispielhausen',
        ])->assertSessionHasErrors('file');
        $this->assertSame(0, ImportRun::query()->count());
    }

    public function test_vorbereitete_leerzeilen_werden_weggelassen(): void
    {
        $header = ['Schulgemeinde', 'Schulhaus', 'Klasse', 'Name', 'Vorname', 'Geburtsdatum', ...self::KLP, 'A_Name'];
        $csv = implode(';', $header)."\r\n"
            .implode(';', ['Erfundene Schulgemeinde', 'Schulhaus Bühl', '6a', 'Bärtschi', 'Zoë', '12.03.2015', 'Kälin', 'Jürg', 'k.kaelin@example.org', 'Bärtschi'])."\r\n"
            .implode(';', ['Erfundene Schulgemeinde', '', '', '', '', '', '', '', '', ''])."\r\n";
        $run = $this->upload($csv, 'liste.csv');
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');

        $run->refresh();
        $this->assertSame([1, 0], [$run->row_count, $run->error_count]);
    }

    public function test_besondere_angaben_nur_mit_eigenem_schluessel(): void
    {
        $this->assertNotSame(config('registry.special_needs_key'), config('registry.special_details_key'));
        $this->assertTrue(in_array('transition_students.read_special_details', (array) config('eduksx.access.roles.secretariat'), true));
        foreach (['editor', 'admin', 'school_head', 'special_needs', 'primary_office'] as $role) {
            $this->assertNotContains('transition_students.read_special_details', (array) config('eduksx.access.roles.'.$role), $role);
        }
    }
}
