<?php

namespace Tests\Feature;

use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Import\ImportFields;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Import der Schülerliste direkt aus Excel (.xlsx, #24): erstes Tabellenblatt, Datumszellen, gleiche Allowlist und
 * Fehlerliste wie beim CSV-Import (Datenschutz-Auflagen 22, 23, 51). Alle Namen und Adressen sind erfunden.
 */
final class ImportXlsxTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = ['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Geburtsdatum', 'KLP Name', 'KLP Vorname', 'KLP Telefon', 'KLP E-Mail'];

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->signIn('editor');
    }

    /**
     * Arbeitsmappe mit openspout erzeugen; Spalte «Geburtsdatum» als Datumszelle (Format TT.MM.JJJJ).
     *
     * @param  list<list<mixed>>  $rows
     * @param  list<string>  $header
     * @param  list<list<mixed>>  $secondSheet
     */
    private function xlsx(array $rows, array $header = self::HEADER, array $secondSheet = []): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx-test');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($header));
        $dateStyle = (new Style)->withFormat('dd.mm.yyyy');
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValuesWithStyles($row, [4 => $dateStyle]));
        }
        if ($secondSheet !== []) {
            $writer->addNewSheetAndMakeItCurrent();
            foreach ($secondSheet as $row) {
                $writer->addRow(Row::fromValues($row));
            }
        }
        $writer->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    /** @return list<mixed> */
    private function row(string $family, string $given, mixed $born = null, string $teacherEmail = 'k.kaelin@example.org'): array
    {
        return ['Schulhaus Bühl', '6a', $family, $given, $born ?? new DateTimeImmutable('2015-03-12'), 'Kälin', 'Jürg', '044 000 00 01', $teacherEmail];
    }

    /** @param  array<string, mixed>  $extra */
    private function upload(string $content, array $extra = ['new_municipality_name' => 'Primarschule Beispielhausen'], string $name = 'liste.xlsx'): TestResponse
    {
        return $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ] + $extra);
    }

    private function prepare(string $content): ImportRun
    {
        $this->upload($content)->assertRedirect();
        $run = ImportRun::query()->firstOrFail();
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null)])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');

        return $run->refresh();
    }

    public function test_erstes_tabellenblatt_mit_datumszellen_wird_gelesen(): void
    {
        $content = $this->xlsx([
            $this->row('Bärtschi', 'Zoë'),
            $this->row('Testerin', 'Léa', '30.11.2014'),   // Datum als Text
            ['Schulhaus Lättenwiesen', '6b', 'Beispiel', 'Noah', new DateTimeImmutable('2015-07-01'), 'Frei', 'Anna', 440000002, 'a.frei@example.org'],
        ], self::HEADER, [['Name', 'Vorname'], ['Zweitesblatt', 'Erfunden']]);

        $response = $this->upload($content);
        $run = ImportRun::query()->firstOrFail();
        $response->assertRedirect('/verwaltung/importe/'.$run->id.'/zuordnung');
        $this->assertSame('xlsx', $run->file_format);
        $this->assertSame('binary', $run->file_encoding);
        $this->assertSame(hash('sha256', $content), $run->file_sha256);
        $this->assertSame(self::HEADER, $run->source_columns);
        $this->assertSame(3, $run->row_count, 'nur das erste Tabellenblatt');

        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null)])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');
        $this->assertSame(0, $run->refresh()->error_count);

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect('/verwaltung/einschulungen/'.$this->round->id);
        $this->assertSame(3, TransitionStudent::query()->count());
        $this->assertSame('2015-03-12', TransitionStudent::query()->where('family_name', 'Bärtschi')->firstOrFail()->born_on->toDateString());
        $this->assertSame('2014-11-30', TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail()->born_on->toDateString());
        $this->assertSame('2015-07-01', TransitionStudent::query()->where('family_name', 'Beispiel')->firstOrFail()->born_on->toDateString());
        $this->assertSame(0, TransitionStudent::query()->where('family_name', 'Zweitesblatt')->count());
    }

    public function test_datei_wird_nicht_gespeichert(): void
    {
        $this->upload($this->xlsx([$this->row('Bärtschi', 'Zoë')]))->assertRedirect();

        $this->assertSame([], Storage::disk('local')->allFiles());
        foreach (DB::table('import_rows')->pluck('values') as $raw) {
            $this->assertStringNotContainsString('Bärtschi', (string) $raw);
        }
    }

    public function test_unzulaessige_spalten_werden_sofort_verworfen(): void
    {
        $this->upload($this->xlsx(
            [[...$this->row('Bärtschi', 'Zoë'), 'w', 'Erfundene-Konfession', 'Erfundene-Diagnose']],
            [...self::HEADER, 'Geschlecht', 'Konfession', 'Diagnose'],
        ))->assertRedirect();

        $run = ImportRun::query()->firstOrFail();
        $this->assertSame(['Geschlecht', 'Konfession', 'Diagnose'], $run->dropped_columns);
        $this->assertSame(self::HEADER, $run->source_columns);
        foreach (DB::table('import_rows')->pluck('values') as $raw) {
            $plain = Crypt::decryptString((string) $raw);
            $this->assertStringNotContainsString('Erfundene-Konfession', $plain);
            $this->assertStringNotContainsString('Erfundene-Diagnose', $plain);
        }
    }

    public function test_fehlerliste_mit_excel_zeilennummern_und_ohne_namen(): void
    {
        $run = $this->prepare($this->xlsx([
            $this->row('Gültig', 'Mia'),
            $this->row('Ohnevorname', ''),
            $this->row('Falschemail', 'Ben', null, 'abc'),
            $this->row('Zualt', 'Lina', new DateTimeImmutable('1990-03-12')),
            $this->row('Keindatum', 'Tim', 'irgendwann'),
        ]));

        $codes = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->pluck('error_codes', 'line_number')->all();
        $this->assertSame(['given_name.missing'], $codes[3]);
        $this->assertSame(['teacher_email.invalid'], $codes[4]);
        $this->assertSame(['born_on.implausible'], $codes[5]);
        $this->assertSame(['born_on.invalid'], $codes[6]);

        $csv = $this->get('/verwaltung/importe/'.$run->id.'/fehler.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('3;given_name.missing;', $csv);
        foreach (['Ohnevorname', 'Falschemail', 'Zualt', 'Keindatum', 'irgendwann', 'Lina', 'k.kaelin@example.org'] as $value) {
            $this->assertStringNotContainsString($value, $csv);
        }
    }

    public function test_altes_excel_passwortschutz_und_defekte_dateien_werden_abgelehnt(): void
    {
        // OLE-Container: altes .xls oder passwortgeschützte .xlsx
        $this->upload("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 512), ['new_municipality_name' => 'Primarschule Alt'], 'liste.xls')
            ->assertSessionHasErrors('file');
        $this->upload("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 512), ['new_municipality_name' => 'Primarschule Passwort'])
            ->assertSessionHasErrors(['file' => 'Die Datei ist im alten Excel-Format (.xls) oder mit einem Passwort geschützt. Bitte in Excel als «Excel-Arbeitsmappe (.xlsx)» ohne Passwort speichern.']);
        $this->upload("PK\x03\x04erfunden-defekt", ['new_municipality_name' => 'Primarschule Defekt'])->assertSessionHasErrors('file');

        $this->assertSame(0, ImportRun::query()->count());
        $this->assertSame(0, SendingMunicipality::query()->count());
    }

    public function test_zu_viele_zeilen(): void
    {
        config(['registry.import.max_rows' => 2]);

        $this->upload($this->xlsx([$this->row('A', 'A'), $this->row('B', 'B'), $this->row('C', 'C')]))
            ->assertSessionHasErrors('file');
        $this->assertSame(0, ImportRun::query()->count());
    }
}
