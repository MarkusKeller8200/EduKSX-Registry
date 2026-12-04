<?php

namespace Tests\Feature;

use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\Import\ImportFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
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

    private const HEADER = ['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Jahrgang', 'KLP Name', 'KLP Vorname', 'KLP Telefon', 'KLP E-Mail'];

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->signIn('editor');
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
        return $this->post('/verwaltung/runden/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ] + $extra);
    }

    /** Datei hochladen und mit dem Vorschlag zuordnen; gibt den Lauf in der Vorschau zurück. */
    private function prepare(string $content, string $municipality = 'Primarschule Beispielhausen'): ImportRun
    {
        $location = (string) $this->upload($content, ['new_municipality_name' => $municipality])->assertRedirect()->headers->get('Location');
        $this->assertMatchesRegularExpression('#/verwaltung/importe/([0-9a-f-]{36})/zuordnung$#', $location);
        $run = ImportRun::query()->findOrFail(explode('/', $location)[5]);
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null)])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');

        return $run->refresh();
    }

    /** @return list<string> */
    private function row(string $family, string $given, string $year = '2015', string $class = '6a', string $school = 'Schulhaus Bühl', string $teacherEmail = 'k.kaelin@example.org'): array
    {
        return [$school, $class, $family, $given, $year, 'Kälin', 'Jürg', '044 000 00 01', $teacherEmail];
    }

    public function test_import_mit_semikolon_und_windows_1252(): void
    {
        $content = $this->csv([
            $this->row('Bärtschi', 'Zoë'),
            $this->row('Testerin', 'Léa', '2014'),
            ['Schulhaus Lättenwiesen', '6b', 'Beispiel', 'Noah', '2015', 'Frei', 'Anna', '', 'a.frei@example.org'],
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

        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null)])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/import/preview')
            ->where('summary.valid', 3)
            ->where('summary.errors', 0)
            ->has('validRows', 3));

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect('/verwaltung/runden/'.$this->round->id);

        $this->assertSame(3, TransitionStudent::query()->count());
        $this->assertTrue(TransitionStudent::query()->where('family_name', 'Bärtschi')->where('given_name', 'Zoë')->where('birth_year', 2015)->exists());
        $this->assertSame(2, TransitionClass::query()->count());
        $this->assertSame(2, TransitionTeacher::query()->count());
        $this->assertSame(2, SendingSchool::query()->count());
        $this->assertSame('044 000 00 01', TransitionTeacher::query()->where('email_normalized', 'k.kaelin@example.org')->value('phone'));
        $this->assertNotNull(TransitionClass::query()->where('name', '6a')->value('responsible_teacher_id'));

        $run->refresh();
        $this->assertSame('applied', $run->status->value);
        $this->assertSame(3, $run->created_count);
        $this->assertSame(0, ImportRow::query()->count(), 'Zwischenstand nach der Übernahme gelöscht');
        $this->assertSame(3, DB::table('data_changes')->where('subject_type', 'transition_students')->where('source', 'import')->count());

        // Spaltenprofil der Gemeinde: nur Spaltennamen
        $municipality = SendingMunicipality::query()->where('name', 'Primarschule Beispielhausen')->firstOrFail();
        $this->assertSame('KLP E-Mail', $municipality->import_column_map['teacher_email'] ?? null);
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
        $header = [...self::HEADER, 'Adresse', 'Geschlecht'];
        $row = [...$this->row('Bärtschi', 'Zoë'), 'Musterweg 1, 8000 Beispielstadt', 'w'];
        $run = $this->prepare($this->csv([$row], $header));

        $values = ImportRow::query()->where('import_run_id', $run->id)->firstOrFail()->values;
        $this->assertSame(ImportFields::keys(), array_keys($values));
        $this->assertNotContains('Musterweg 1, 8000 Beispielstadt', $values);
        $this->assertNotContains('Geschlecht', Schema::getColumnListing('transition_students'));
    }

    public function test_fehlerzeilen_mit_zeilennummer_und_fehlerliste_ohne_namen(): void
    {
        $run = $this->prepare($this->csv([
            $this->row('Gültig', 'Mia'),
            $this->row('Ohnevorname', ''),
            $this->row('Falschemail', 'Ben', '2015', '6a', 'Schulhaus Bühl', 'abc'),
            $this->row('Zualt', 'Lina', '1990'),
        ]));

        $this->assertSame(3, $run->error_count);
        $this->get('/verwaltung/importe/'.$run->id.'/vorschau')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.errors', 3)
            ->where('summary.valid', 1)
            ->has('errorRows', 3)
            ->where('errorRows.0.line', 3)
            ->where('errorRows.0.errors.0.code', 'given_name.missing'));

        $codes = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->pluck('error_codes', 'line_number')->all();
        $this->assertSame(['teacher_email.invalid'], $codes[4]);
        $this->assertSame(['birth_year.implausible'], $codes[5]);

        $csv = $this->get('/verwaltung/importe/'.$run->id.'/fehler.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Zeile;Fehlercode;Beschreibung', $csv);
        $this->assertStringContainsString('3;given_name.missing;', $csv);
        $this->assertStringContainsString('4;teacher_email.invalid;', $csv);
        foreach (['Ohnevorname', 'Falschemail', 'Zualt', 'Lina', 'Ben', 'k.kaelin@example.org'] as $value) {
            $this->assertStringNotContainsString($value, $csv);
        }

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $this->assertSame(['Gültig'], TransitionStudent::query()->pluck('family_name')->all());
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

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen', ['include_duplicates' => [$duplicate->id]])->assertRedirect();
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
            ['P-1002', ...$this->row('Testerin', 'Léa', '2015', '6b')],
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

    public function test_ahv_nummer_als_externe_id_wird_abgelehnt(): void
    {
        $header = ['ID', ...self::HEADER];
        $run = $this->prepare($this->csv([
            ['756.1234.5678.97', ...$this->row('Bärtschi', 'Zoë')],
            ['7561234567897', ...$this->row('Testerin', 'Léa')],
            ['P-1003', ...$this->row('Neu', 'Elias')],
        ], $header));

        $rows = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->get();
        $this->assertSame(['external_ref.ahv_not_allowed'], $rows[0]->error_codes);
        $this->assertSame(['external_ref.ahv_not_allowed'], $rows[1]->error_codes);
        foreach ($rows as $row) {
            $this->assertStringNotContainsString('756', (string) ($row->values['external_ref'] ?? ''));
        }
        foreach (DB::table('import_rows')->pluck('values') as $raw) {
            $this->assertStringNotContainsString('756.1234', Crypt::decryptString((string) $raw));
        }

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $this->assertSame(['P-1003'], TransitionStudent::query()->pluck('external_ref')->all());
    }

    public function test_geburtsdatum_wird_auf_den_jahrgang_gekuerzt(): void
    {
        $header = self::HEADER;
        $header[4] = 'Geburtsdatum';
        $run = $this->prepare($this->csv([
            $this->row('Bärtschi', 'Zoë', '12.03.2015'),
            $this->row('Testerin', 'Léa', '2014-11-30'),
        ], $header));

        $values = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->firstOrFail()->values;
        $this->assertSame(2015, $values['birth_year']);
        $this->assertStringNotContainsString('12.03', (string) json_encode($values));

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect();
        $this->assertSame([2014, 2015], TransitionStudent::query()->orderBy('birth_year')->pluck('birth_year')->all());
        $this->assertNotContains('birth_date', Schema::getColumnListing('transition_students'));
    }

    public function test_verwerfen_loescht_den_zwischenstand(): void
    {
        $run = $this->prepare($this->csv([$this->row('Bärtschi', 'Zoë')]));

        $this->post('/verwaltung/importe/'.$run->id.'/verwerfen')->assertRedirect('/verwaltung/runden/'.$this->round->id);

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

        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ['teacher_email' => null] + $map])
            ->assertSessionHasErrors('map.teacher_email');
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
