<?php

namespace Tests\Feature;

use App\Casts\SpecialDetailsEncrypted;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\Import\ImportFields;
use Database\Factories\TransitionStudentFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Import der Schülerliste (Stories A1–A3, Datenschutz-Auflagen 18, 22, 23). Alle Namen und Adressen sind erfunden.
 */
final class ImportTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = ['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Geburtsdatum', 'KLP Name', 'KLP Vorname', 'KLP Telefon', 'KLP E-Mail'];

    /** mit einer erziehungsberechtigten Person (Pflicht je Kind, Paket I2) */
    private const HEADER = [...self::BASE, 'Name Vater'];

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->signIn('secretariat');   // darf alle Feldgruppen erfassen (RS8); ohne diese Rechte: ImportGroupsTest
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<string>  $header
     */
    private function csv(array $rows, array $header = self::HEADER, string $delimiter = ';', bool $windows1252 = true): string
    {
        $lines = [implode($delimiter, $header)];
        foreach ($rows as $row) {
            $lines[] = implode($delimiter, $row);
        }
        $content = implode("\r\n", $lines)."\r\n";

        return $windows1252 ? (string) mb_convert_encoding($content, 'Windows-1252', 'UTF-8') : $content;
    }

    /** @param  array<string, mixed>  $extra */
    private function upload(string $content, array $extra = ['new_municipality_name' => 'Primarschule Beispielhausen'], string $name = 'liste.csv'): TestResponse
    {
        return $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ] + $extra);
    }

    /** Datei hochladen und mit dem Vorschlag zuordnen; gibt den Lauf in der Vorschau zurück. */
    private function prepare(string $content, string $municipality = 'Primarschule Beispielhausen'): ImportRun
    {
        $location = (string) $this->upload($content, ['new_municipality_name' => $municipality])->assertRedirect()->headers->get('Location');
        $this->assertMatchesRegularExpression('#/verwaltung/importe/([0-9a-f-]{36})/zuordnung$#', $location);
        $run = ImportRun::query()->findOrFail(explode('/', $location)[5]);
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');

        return $run->refresh();
    }

    /** @return list<string> */
    private function row(string $family, string $given, string $born = '12.03.2015', string $class = '6a', string $school = 'Schulhaus Bühl', string $teacherEmail = 'k.kaelin@example.org'): array
    {
        // mindestens eine erziehungsberechtigte Person je Kind (Paket I2); erfundener Name
        return [$school, $class, $family, $given, $born, 'Kälin', 'Jürg', '044 000 00 01', $teacherEmail, 'Elternteil'];
    }

    public function test_import_mit_semikolon_und_windows_1252(): void
    {
        $content = $this->csv([
            $this->row('Bärtschi', 'Zoë'),
            $this->row('Testerin', 'Léa', '2014-11-30'),
            ['Schulhaus Lättenwiesen', '6b', 'Beispiel', 'Noah', '01.07.2015', 'Frei', 'Anna', '', 'a.frei@example.org', 'Elternteil'],
        ]);

        $response = $this->upload($content);
        $run = ImportRun::query()->firstOrFail();
        $response->assertRedirect('/verwaltung/importe/'.$run->id.'/zuordnung');
        $this->assertSame('windows-1252', $run->file_encoding);
        $this->assertSame(hash('sha256', $content), $run->file_sha256);
        $this->assertSame(3, $run->row_count);

        $this->get('/verwaltung/importe/'.$run->id.'/zuordnung')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/import/mapping')
            ->where('suggestion.school', 0)
            ->where('suggestion.family_name', 2)
            ->where('suggestion.teacher_email', 8)
            ->where('suggestion.external_ref', null));

        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/import/preview')
            ->where('summary.valid', 3)
            ->where('summary.errors', 0)
            ->has('validRows', 3));

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect('/verwaltung/importe/'.$run->id.'/ergebnis');

        $this->assertSame(3, TransitionStudent::query()->count());
        $zoe = TransitionStudent::query()->where('family_name', 'Bärtschi')->where('given_name', 'Zoë')->firstOrFail();
        $this->assertSame('2015-03-12', $zoe->born_on->toDateString());
        $this->assertSame(2, TransitionClass::query()->count());
        $this->assertSame(2, TransitionTeacher::query()->count());
        $this->assertSame(2, SendingSchool::query()->count());
        $this->assertSame('044 000 00 01', TransitionTeacher::query()->where('email_normalized', 'k.kaelin@example.org')->value('phone'));
        $this->assertSame(2, TransitionClassTeacher::query()->count());
        $this->assertSame(['k.kaelin@example.org'], TransitionClass::query()->where('name', '6a')->firstOrFail()->teachers->pluck('email')->all());

        $run->refresh();
        $this->assertSame('applied', $run->status->value);
        $this->assertSame(3, $run->created_count);
        $this->assertSame(0, ImportRow::query()->count(), 'Zwischenstand nach der Übernahme gelöscht');
        $this->assertSame(3, DB::table('data_changes')->where('subject_type', 'transition_students')->where('source', 'import')->count());

        // Spaltenprofil der Gemeinde: nur Spaltennamen
        $municipality = SendingMunicipality::query()->where('name', 'Primarschule Beispielhausen')->firstOrFail();
        $this->assertSame('KLP E-Mail', $municipality->import_column_map['teacher_email'] ?? null);
    }

    public function test_meldung_nach_dem_import_in_einzahl_und_mehrzahl(): void
    {
        $apply = function (array $rows): string {
            $run = $this->prepare($this->csv($rows));
            $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertSessionHasNoErrors();

            return (string) session('status');
        };
        $this->assertStringStartsWith('Import übernommen: 1 Kind (', $apply([$this->row('Muster', 'Zoë')]));
        $this->assertStringStartsWith('Import übernommen: 2 Kinder (', $apply([$this->row('Beispiel', 'Léa', '2014-11-30'), $this->row('Testerin', 'Mia', '2014-10-30')]));
    }

    public function test_komma_und_utf8_werden_erkannt(): void
    {
        $run = $this->prepare($this->csv([$this->row('Bärtschi', 'Zoë')], self::HEADER, ',', false));

        $this->assertSame('utf-8', $run->file_encoding);
        $this->assertSame(0, $run->error_count);
    }

    public function test_datei_wird_nicht_gespeichert(): void
    {
        $this->upload($this->csv([$this->row('Bärtschi', 'Zoë')]))->assertRedirect();

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNotContains('file_name', Schema::getColumnListing('import_runs'));
        // Zwischenstand verschlüsselt: kein Klartext in der Datenbank
        foreach (DB::table('import_rows')->pluck('values') as $raw) {
            $this->assertStringNotContainsString('Bärtschi', (string) $raw);
            $this->assertStringNotContainsString('k.kaelin', (string) $raw);
        }
    }

    public function test_nicht_zugeordnete_spalten_werden_verworfen(): void
    {
        // Allowlist (Auflage 51): unbekannte Spalten verwerfen, nur mit Namen melden; Diagnosen nie (#159 Teil B)
        $header = [...self::HEADER, 'Diagnose', 'Lieblingsfarbe', 'Erziehungsberechtigte 3 Name'];
        $row = [...$this->row('Bärtschi', 'Zoë'), 'Erfunden', 'Erfunden-Farbe', 'Dritte-Person'];
        $run = $this->prepare($this->csv([$row], $header));

        $values = ImportRow::query()->where('import_run_id', $run->id)->firstOrFail()->values;
        $this->assertSame(ImportFields::keys(), array_keys($values));
        $this->assertNotContains('Erfunden', $values);
        $this->assertNotContains('Erfunden-Farbe', $values);
        $this->assertNotContains('Dritte-Person', $values);
        $this->assertNotContains('gender', Schema::getColumnListing('transition_students'), 'Geschlecht nur in den Details');

        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ignoredColumns', ['Diagnose', 'Lieblingsfarbe', 'Erziehungsberechtigte 3 Name']));
        $this->assertSame(['Diagnose'], $run->dropped_columns);
        $this->assertNotContains('Diagnose', $run->source_columns);
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        // nur die Person aus «Name Vater», nie eine dritte
        $this->assertSame(1, TransitionGuardian::query()->count());
    }

    public function test_unzulaessige_spalten_werden_vor_dem_zwischenstand_verworfen(): void
    {
        $this->upload($this->csv([[...$this->row('Bärtschi', 'Zoë'), 'Erfundene-Therapie', 'Erfundene-Diagnose']], [...self::HEADER, 'Therapie', 'Diagnose']))
            ->assertRedirect();

        $run = ImportRun::query()->firstOrFail();
        $this->assertSame(['Therapie', 'Diagnose'], $run->dropped_columns);
        foreach (DB::table('import_rows')->pluck('values') as $raw) {
            $plain = SpecialDetailsEncrypted::encrypter()->decryptString((string) $raw);
            $this->assertStringNotContainsString('Erfundene-Therapie', $plain);
            $this->assertStringNotContainsString('Erfundene-Diagnose', $plain);
        }
    }

    public function test_fehlerzeilen_mit_zeilennummer_und_fehlerliste_ohne_namen(): void
    {
        $run = $this->prepare($this->csv([
            $this->row('Gültig', 'Mia'),
            $this->row('Ohnevorname', ''),
            $this->row('Falschemail', 'Ben', '12.03.2015', '6a', 'Schulhaus Bühl', 'abc'),
            $this->row('Zualt', 'Lina', '12.03.1990'),
        ]));

        // ungültige E-Mail der KLP ist seit Paket I2 nur ein Hinweis (KLP freiwillig)
        $this->assertSame(2, $run->error_count);
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.errors', 2)
            ->where('summary.valid', 2)
            ->has('errorRows', 2)
            ->where('errorRows.0.line', 3)
            ->where('errorRows.0.errors.0.code', 'given_name.missing'));

        $codes = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->pluck('error_codes', 'line_number')->all();
        $this->assertNull($codes[4]);
        $this->assertContains('teacher_email.invalid', ImportRow::query()->where('import_run_id', $run->id)->where('line_number', 4)->firstOrFail()->warning_codes ?? []);
        $this->assertSame(['born_on.implausible'], $codes[5]);

        $csv = $this->get('/verwaltung/importe/'.$run->id.'/fehler.csv')->assertOk()->getContent();
        $this->assertStringContainsString('Zeile;Fehlercode;Beschreibung', $csv);
        $this->assertStringContainsString('3;given_name.missing;', $csv);
        $this->assertStringNotContainsString('4;teacher_email.invalid;', $csv);
        foreach (['Ohnevorname', 'Falschemail', 'Zualt', 'Lina', 'Ben', 'k.kaelin@example.org'] as $value) {
            $this->assertStringNotContainsString($value, $csv);
        }

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $this->assertSame(['Falschemail', 'Gültig'], TransitionStudent::query()->orderBy('family_name')->pluck('family_name')->all());
        // ohne gültige E-Mail keine neue Klassenlehrperson
        $this->assertSame(['k.kaelin@example.org'], TransitionTeacher::query()->pluck('email')->all());
    }

    public function test_dubletten_in_der_datei(): void
    {
        $run = $this->prepare($this->csv([
            $this->row('Bärtschi', 'Zoë'),
            $this->row('Bärtschi', 'Zoë'),
            $this->row('Testerin', 'Léa'),
        ]));

        $this->assertSame(1, $run->duplicate_count);
        $duplicate = ImportRow::query()->where('import_run_id', $run->id)->where('duplicate_kind', 'in_file')->firstOrFail();
        $this->assertSame(3, $duplicate->line_number);

        // ohne Wunsch nicht übernommen
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $this->assertSame(2, TransitionStudent::query()->count());
    }

    public function test_dublette_auf_wunsch_als_eigenes_kind(): void
    {
        $run = $this->prepare($this->csv([
            $this->row('Bärtschi', 'Zoë'),
            $this->row('Bärtschi', 'Zoë'),
        ]));
        $duplicate = ImportRow::query()->where('import_run_id', $run->id)->where('duplicate_kind', 'in_file')->firstOrFail();

        $this->post('/verwaltung/importe/'.$run->id.'/entscheid', ['row' => $duplicate->id, 'resolution' => 'include'])->assertSessionHasNoErrors();
        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $this->assertSame(2, TransitionStudent::query()->where('family_name', 'Bärtschi')->count());
    }

    public function test_erneuter_import_ergaenzt_und_zeigt_abweichungen(): void
    {
        $header = ['ID', ...self::HEADER];
        $first = $this->prepare($this->csv([
            ['P-1001', ...$this->row('Bärtschi', 'Zoë')],
            ['P-1002', ...$this->row('Testerin', 'Léa')],
            ['P-1004', ...$this->row('Wegzug', 'Tim')],
        ], $header));
        $this->post('/verwaltung/importe/'.$first->id.'/uebernehmen')->assertRedirect();
        $zoe = TransitionStudent::query()->where('external_ref', 'P-1001')->firstOrFail();
        PlacementDecision::factory()->create(['transition_student_id' => $zoe->id, 'division' => 'B']);

        $second = $this->prepare($this->csv([
            ['P-1001', ...$this->row('Bärtschi', 'Zoë')],
            ['P-1002', ...$this->row('Testerin', 'Léa', '12.03.2015', '6b')],
            ['P-1003', ...$this->row('Neu', 'Elias')],
        ], $header));

        $this->get('/verwaltung/importe/'.$second->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.existing', 2)
            ->where('summary.valid', 1)
            ->where('summary.differences', 1)
            ->where('summary.missing', 1));
        $lea = ImportRow::query()->where('import_run_id', $second->id)->where('line_number', 3)->firstOrFail();
        $this->assertSame(['class.changed'], $lea->difference_codes);

        $this->post('/verwaltung/importe/'.$second->id.'/uebernehmen')->assertRedirect();

        // nur das neue Kind ergänzt, nichts überschrieben oder gelöscht
        $this->assertSame(4, TransitionStudent::query()->count());
        $this->assertSame('6a', TransitionStudent::query()->where('external_ref', 'P-1002')->firstOrFail()->transitionClass->name);
        $this->assertTrue(TransitionStudent::query()->where('external_ref', 'P-1004')->exists());
        $this->assertSame('B', PlacementDecision::query()->where('transition_student_id', $zoe->id)->firstOrFail()->division);
    }

    /**
     * Zeile ohne erziehungsberechtigte Person (Spalten nach self::BASE) für Tests mit eigenen Elternspalten.
     *
     * @return list<string>
     */
    private function base(string $family, string $given): array
    {
        return array_slice($this->row($family, $given), 0, count(self::BASE));
    }

    public function test_ahv_nummer_als_externe_id_wird_abgelehnt(): void
    {
        $header = ['ID', ...self::HEADER];
        $run = $this->prepare($this->csv([
            // erfundene Nummern mit absichtlich falscher Prüfziffer (Auflage 39)
            ['756.1234.5678.90', ...$this->row('Bärtschi', 'Zoë')],
            ['7561234567890', ...$this->row('Testerin', 'Léa')],
            ['P-1003', ...$this->row('Neu', 'Elias')],
        ], $header));

        $rows = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->get();
        $this->assertSame(['external_ref.ahv_not_allowed'], $rows[0]->error_codes);
        $this->assertSame(['external_ref.ahv_not_allowed'], $rows[1]->error_codes);
        foreach ($rows as $row) {
            $this->assertStringNotContainsString('756', (string) ($row->values['external_ref'] ?? ''));
        }
        foreach (DB::table('import_rows')->pluck('values') as $raw) {
            $this->assertStringNotContainsString('756.1234', SpecialDetailsEncrypted::encrypter()->decryptString((string) $raw));
        }

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $this->assertSame(['P-1003'], TransitionStudent::query()->pluck('external_ref')->all());
    }

    public function test_personalien_und_eltern_werden_vorausgefuellt(): void
    {
        $ahv = TransitionStudentFactory::invalidSocialSecurityNumber();
        $header = [...self::BASE, 'AHV-Nummer', 'Nationalität', 'Erstsprache', 'Adresse', 'PLZ', 'Ort', 'Telefon',
            'Name Mutter', 'Vorname Mutter', 'E-Mail Mutter', 'Mobile Mutter', 'Name Vater', 'Vorname Vater', 'E-Mail Vater', 'Mobile Vater'];
        $run = $this->prepare($this->csv([
            [...$this->base('Bärtschi', 'Zoë'), $ahv, 'CH', 'de', 'Musterweg 1', '8000', 'Beispielstadt', '044 000 00 02',
                'Bärtschi', 'Erika', 'e.baertschi@example.org', '079 000 00 01', 'Bärtschi', 'Hans', 'h.baertschi@example.org', '079 000 00 02'],
            [...$this->base('Testerin', 'Léa'), '', 'it', 'it', '', '', '', '', 'Testerin', 'Maria', '', '', '', '', '', ''],
        ], $header));

        $this->assertSame(0, $run->error_count);
        // falsche Prüfziffer der AHV-Nummer (erfundene Testdaten) ist nur ein Hinweis
        $first = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->firstOrFail();
        $this->assertSame(['social_security_number.check_digit'], $first->warning_codes);

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();

        $zoe = TransitionStudent::query()->where('given_name', 'Zoë')->firstOrFail();
        $this->assertSame($ahv, $zoe->social_security_number);
        $this->assertSame(['CH', 'de', 'Musterweg 1', '8000', 'Beispielstadt'], [$zoe->nationality_code, $zoe->first_language_code, $zoe->street_address, $zoe->postal_code, $zoe->locality]);
        $guardians = $zoe->guardians()->get();
        $this->assertSame([1, 2], $guardians->pluck('position')->all());
        $this->assertSame(['mother', 'father'], $guardians->map(fn (TransitionGuardian $g): string => $g->relationship_type->value)->all());
        $this->assertSame('e.baertschi@example.org', $guardians[0]->email);
        $this->assertSame(1, TransitionStudent::query()->where('given_name', 'Léa')->firstOrFail()->guardians()->count());

        // verschlüsselt: kein Klartext in der Datenbank, AHV-Nummer nie in der Historie
        $raw = (array) DB::table('transition_students')->where('id', $zoe->id)->first();
        foreach (['social_security_number' => '756.', 'street_address' => 'Musterweg', 'phone' => '044 000'] as $column => $plain) {
            $this->assertStringNotContainsString($plain, (string) $raw[$column]);
        }
        $this->assertStringNotContainsString('e.baertschi', (string) DB::table('transition_guardians')->where('position', 1)->where('transition_student_id', $zoe->id)->value('email'));
        foreach (DB::table('data_changes')->pluck('changes') as $changes) {
            $this->assertStringNotContainsString(substr($ahv, 0, 8), (string) $changes);
        }
        // AHV-Nummer nie in Ausgaben des Modells
        $this->assertArrayNotHasKey('social_security_number', $zoe->toArray());
    }

    public function test_ungueltige_ahv_nummer_wird_nicht_uebernommen(): void
    {
        $run = $this->prepare($this->csv([[...$this->row('Bärtschi', 'Zoë'), '756.12']], [...self::HEADER, 'AHV-Nummer']));

        // falsches Format: nur Hinweis, die Zeile bleibt (#159 Teil B, Plan 3.5)
        $row = ImportRow::query()->where('import_run_id', $run->id)->firstOrFail();
        $this->assertNull($row->error_codes);
        $this->assertContains('social_security_number.invalid', $row->warning_codes ?? []);
        $this->assertNull($row->values['social_security_number']);
    }

    public function test_unbekannte_beziehung_wird_erziehungsberechtigt_nicht_aus_der_spalte(): void
    {
        $header = [...self::BASE, 'A_Name', 'A_Vorname', 'A_Beziehung', 'B_Name', 'B_Vorname', 'B_Beziehung'];
        $run = $this->prepare($this->csv([[...$this->base('Bärtschi', 'Zoë'), 'Muster', 'Petra', 'Grossmutter', 'Muster', 'Hans', '']], $header));

        $row = ImportRow::query()->where('import_run_id', $run->id)->firstOrFail();
        $this->assertSame('guardian', $row->values['guardian1_relationship'], 'unbekannter Wortlaut → erziehungsberechtigt');
        $this->assertContains('guardian1_relationship.invalid', $row->warning_codes ?? []);
        $this->assertSame('father', $row->values['guardian2_relationship'], 'leere Zelle → aus der Spalte (B = Vater)');
    }

    public function test_e_mail_ohne_praefix_ist_die_der_klassenlehrperson(): void
    {
        $header = ['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Geburtsdatum', 'KLP Name', 'KLP Vorname', 'E-Mail'];
        $suggested = ImportFields::suggest($header, null);

        $this->assertSame(7, $suggested['teacher_email'] ?? null);
        $this->assertNull($suggested['email'] ?? null);
    }

    public function test_elternangaben_ohne_namen_sind_ein_fehler(): void
    {
        $run = $this->prepare($this->csv([[...$this->base('Bärtschi', 'Zoë'), 'e.baertschi@example.org', 'Tante']], [...self::BASE, 'E-Mail Mutter', 'Beziehung1']));

        // unbekannte Beziehung ist nur ein Hinweis (→ erziehungsberechtigt, #159 Teil B); Name fehlt bleibt Fehler
        $row = ImportRow::query()->where('import_run_id', $run->id)->firstOrFail();
        $this->assertSame(['guardian1_last_name.missing'], $row->error_codes);
        $this->assertContains('guardian1_relationship.invalid', $row->warning_codes ?? []);
    }

    public function test_verwerfen_loescht_den_zwischenstand(): void
    {
        $run = $this->prepare($this->csv([$this->row('Bärtschi', 'Zoë')]));

        $this->post('/verwaltung/importe/'.$run->id.'/verwerfen')->assertRedirect('/verwaltung/einschulungen/'.$this->round->id.'/import');

        $this->assertSame(0, ImportRow::query()->count());
        $this->assertSame('discarded', $run->refresh()->status->value);
        $this->assertSame(0, TransitionStudent::query()->count());
    }

    public function test_zwischenstand_wird_nach_24_stunden_geloescht(): void
    {
        $this->upload($this->csv([$this->row('Bärtschi', 'Zoë')]))->assertRedirect();
        $run = ImportRun::query()->firstOrFail();

        $this->artisan('registry:import-aufraeumen')->assertSuccessful();
        $this->assertSame(1, ImportRow::query()->count(), 'innerhalb der Frist bleibt der Zwischenstand');

        $this->travel(25)->hours();
        $this->artisan('registry:import-aufraeumen')->assertSuccessful();

        $this->assertSame(0, ImportRow::query()->count());
        $this->assertSame('discarded', $run->refresh()->status->value);
    }

    public function test_andere_dateitypen_und_unlesbare_dateien_werden_abgelehnt(): void
    {
        $this->upload('%PDF-1.4 erfunden', ['new_municipality_name' => 'Primarschule Pdf'], 'liste.pdf')->assertSessionHasErrors('file');
        $this->upload("Name;Vorname\0\0", ['new_municipality_name' => 'Primarschule Binär'])->assertSessionHasErrors('file');
        $this->upload("Name;Vorname\r\n", ['new_municipality_name' => 'Primarschule Leer'])->assertSessionHasErrors('file');

        $this->assertSame(0, ImportRun::query()->count());
        // neue Gemeinde nur, wenn die Datei lesbar ist
        $this->assertSame(0, SendingMunicipality::query()->count());
    }

    public function test_zu_viele_zeilen(): void
    {
        config(['registry.import.max_rows' => 2]);

        $this->upload($this->csv([$this->row('A', 'A'), $this->row('B', 'B'), $this->row('C', 'C')]))
            ->assertSessionHasErrors('file');
        $this->assertSame(0, ImportRun::query()->count());
    }

    public function test_pflichtfelder_der_zuordnung(): void
    {
        $this->upload($this->csv([$this->row('Bärtschi', 'Zoë')]))->assertRedirect();
        $run = ImportRun::query()->firstOrFail();
        $map = ImportFields::suggest($run->source_columns, null);

        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ['family_name' => null] + $map])
            ->assertSessionHasErrors('map.family_name');
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ['given_name' => $map['family_name']] + $map])
            ->assertSessionHasErrors('map.given_name');
        $this->assertSame('mapping', $run->refresh()->status->value);
    }

    public function test_abgeschlossene_runde_nimmt_keinen_import_an(): void
    {
        $this->round->forceFill(['status' => 'closed'])->save();

        $this->upload($this->csv([$this->row('Bärtschi', 'Zoë')]))->assertSessionHasErrors('file');
        $this->assertSame(0, ImportRun::query()->count());
    }
}
