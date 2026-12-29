<?php

namespace Tests\Feature;

use App\Casts\SpecialDetailsEncrypted;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Import\ImportFields;
use App\Transition\Import\ImportFileException;
use App\Transition\Import\InMemorySharedStrings;
use App\Transition\Import\XlsxReader;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options as WriterOptions;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Import der Schülerliste direkt aus Excel (.xlsx, #24): erstes Tabellenblatt, Datumszellen, gleiche Allowlist und
 * Fehlerliste wie beim CSV-Import (Datenschutz-Auflagen 22, 23, 51). Alle Namen und Adressen sind erfunden.
 */
final class ImportXlsxTest extends TestCase
{
    use RefreshDatabase;

    /** mit einer erziehungsberechtigten Person (Pflicht je Kind, #159 Teil B, Paket I2) */
    private const HEADER = ['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Geburtsdatum', 'KLP Name', 'KLP Vorname', 'KLP Telefon', 'KLP E-Mail', 'Name Vater'];

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->signIn('secretariat');
    }

    /**
     * Arbeitsmappe mit openspout erzeugen, mit geteilten Texten wie in Excel; Spalte «Geburtsdatum» als Datumszelle
     * (Format TT.MM.JJJJ). `null` in $rows ergibt eine leere Zeile.
     *
     * @param  list<list<mixed>|null>  $rows
     * @param  list<string>  $header
     * @param  list<list<mixed>>  $secondSheet
     * @param  list<list<mixed>>  $hiddenFirstSheet  ausgeblendetes Blatt vor der Liste
     */
    private function xlsx(array $rows, array $header = self::HEADER, array $secondSheet = [], array $hiddenFirstSheet = []): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx-test');
        $writer = new Writer(new WriterOptions(SHOULD_USE_INLINE_STRINGS: false));
        $writer->openToFile($path);
        if ($hiddenFirstSheet !== []) {
            foreach ($hiddenFirstSheet as $row) {
                $writer->addRow(Row::fromValues($row));
            }
            $writer->getCurrentSheet()->setIsVisible(false);
            $writer->addNewSheetAndMakeItCurrent();
        }
        $writer->addRow(Row::fromValues($header));
        $dateStyle = (new Style)->withFormat('dd.mm.yyyy');
        foreach ($rows as $row) {
            $writer->addRow($row === null ? Row::fromValues([]) : Row::fromValuesWithStyles($row, [4 => $dateStyle]));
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

    /** @return list<string> Einträge im Temp-Ordner, die openspout mit Inhalt anlegen würde */
    private function openspoutTempFiles(): array
    {
        return array_values(array_filter(
            (array) scandir(sys_get_temp_dir()),
            fn (mixed $name): bool => is_string($name) && (str_contains($name, 'sharedstrings') || str_starts_with($name, 'openspout')),
        ));
    }

    /** @return list<mixed> */
    private function row(string $family, string $given, mixed $born = null, string $teacherEmail = 'k.kaelin@example.org'): array
    {
        return ['Schulhaus Bühl', '6a', $family, $given, $born ?? new DateTimeImmutable('2015-03-12'), 'Kälin', 'Jürg', '044 000 00 01', $teacherEmail, 'Elternteil'];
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
        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');

        return $run->refresh();
    }

    public function test_erstes_tabellenblatt_mit_datumszellen_wird_gelesen(): void
    {
        $content = $this->xlsx([
            $this->row('Bärtschi', 'Zoë'),
            $this->row('Testerin', 'Léa', '30.11.2014'),   // Datum als Text
            ['Schulhaus Lättenwiesen', '6b', 'Beispiel', 'Noah', new DateTimeImmutable('2015-07-01'), 'Frei', 'Anna', 440000002, 'a.frei@example.org', 'Elternteil'],
        ], self::HEADER, [['Name', 'Vorname'], ['Zweitesblatt', 'Erfunden']]);

        $response = $this->upload($content);
        $run = ImportRun::query()->firstOrFail();
        $response->assertRedirect('/verwaltung/importe/'.$run->id.'/zuordnung');
        $this->assertSame('xlsx', $run->file_format);
        $this->assertSame('binary', $run->file_encoding);
        $this->assertSame(hash('sha256', $content), $run->file_sha256);
        $this->assertSame(self::HEADER, $run->source_columns);
        $this->assertSame(3, $run->row_count, 'nur das erste Tabellenblatt');

        $this->post('/verwaltung/importe/'.$run->id.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])
            ->assertRedirect('/verwaltung/importe/'.$run->id.'/vorschau');
        $this->assertSame(0, $run->refresh()->error_count);

        $this->post('/verwaltung/importe/'.$run->id.'/uebernehmen')->assertRedirect('/verwaltung/importe/'.$run->id.'/ergebnis');
        $this->assertSame(3, TransitionStudent::query()->count());
        $this->assertSame('2015-03-12', TransitionStudent::query()->where('family_name', 'Bärtschi')->firstOrFail()->born_on->toDateString());
        $this->assertSame('2014-11-30', TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail()->born_on->toDateString());
        $this->assertSame('2015-07-01', TransitionStudent::query()->where('family_name', 'Beispiel')->firstOrFail()->born_on->toDateString());
        $this->assertSame(0, TransitionStudent::query()->where('family_name', 'Zweitesblatt')->count());
    }

    public function test_datei_wird_nicht_gespeichert(): void
    {
        $content = $this->xlsx([$this->row('Bärtschi', 'Zoë')]);
        $before = $this->openspoutTempFiles();
        $this->upload($content)->assertRedirect();

        // geteilte Texte nur im Speicher, keine Zwischendateien von openspout (Auflage 22)
        $this->assertSame($before, $this->openspoutTempFiles());

        $this->assertSame([], Storage::disk('local')->allFiles());
        foreach (DB::table('import_rows')->pluck('values') as $raw) {
            $this->assertStringNotContainsString('Bärtschi', (string) $raw);
        }
    }

    public function test_unzulaessige_spalten_werden_sofort_verworfen(): void
    {
        $this->upload($this->xlsx(
            [[...$this->row('Bärtschi', 'Zoë'), 'Erfundene-Diagnose', 'Erfundene-Abklärung']],
            [...self::HEADER, 'Diagnose', 'Abklärung SPD'],
        ))->assertRedirect();

        // Diagnosen und Abklärungen kommen in keiner Vorlage vor (#159 Teil B); Geschlecht und Konfession sind Felder
        $run = ImportRun::query()->firstOrFail();
        $this->assertSame(['Diagnose', 'Abklärung SPD'], $run->dropped_columns);
        $this->assertSame(self::HEADER, $run->source_columns);
        foreach (DB::table('import_rows')->pluck('values') as $raw) {
            $plain = SpecialDetailsEncrypted::encrypter()->decryptString((string) $raw);
            $this->assertStringNotContainsString('Erfundene-Diagnose', $plain);
            $this->assertStringNotContainsString('Erfundene-Abklärung', $plain);
        }
    }

    public function test_fehlerliste_mit_excel_zeilennummern_und_ohne_namen(): void
    {
        $run = $this->prepare($this->xlsx([
            $this->row('Gültig', 'Mia'),
            null,   // leere Zeile 3 zählt wie in Excel
            $this->row('Ohnevorname', ''),
            $this->row('Falschemail', 'Ben', null, 'abc'),
            $this->row('Zualt', 'Lina', new DateTimeImmutable('1990-03-12')),
            $this->row('Keindatum', 'Tim', 'irgendwann'),
        ]));

        $codes = ImportRow::query()->where('import_run_id', $run->id)->orderBy('line_number')->pluck('error_codes', 'line_number')->all();
        $this->assertArrayNotHasKey(3, $codes);
        $this->assertSame(['given_name.missing'], $codes[4]);
        // ungültige E-Mail der KLP ist seit Paket I2 nur ein Hinweis
        $this->assertNull($codes[5] ?? null);
        $this->assertSame(['born_on.implausible'], $codes[6]);
        $this->assertSame(['born_on.invalid'], $codes[7]);

        $csv = $this->get('/verwaltung/importe/'.$run->id.'/fehler.csv')->assertOk()->getContent();
        $this->assertStringContainsString('4;given_name.missing;', $csv);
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

    public function test_ausgeblendetes_erstes_blatt_wird_uebersprungen(): void
    {
        $this->upload($this->xlsx([$this->row('Sichtbar', 'Mia')], self::HEADER, [], [['Name', 'Vorname'], ['Versteckt', 'Erfunden']]))
            ->assertRedirect();

        $run = ImportRun::query()->firstOrFail();
        $this->assertSame(self::HEADER, $run->source_columns);
        $this->assertSame(1, $run->row_count);
    }

    public function test_zu_viel_text_im_speicher_bricht_mit_meldung_ab(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx-test');
        file_put_contents($path, $this->xlsx([$this->row(str_repeat('Langername', 50), 'Mia')]));

        try {
            (new XlsxReader(2000, new InMemorySharedStrings(256)))->read($path);
            $this->fail('Ausnahme erwartet');
        } catch (ImportFileException $e) {
            $this->assertSame(XlsxReader::TOO_LARGE, $e->getMessage());
        } finally {
            unlink($path);
        }
    }

    public function test_zahlen_ohne_nachkommastellen(): void
    {
        $this->upload($this->xlsx([['Schulhaus Bühl', '6a', 'Bärtschi', 'Zoë', new DateTimeImmutable('2015-03-12'), 'Kälin', 'Jürg', 440000001, 'k.kaelin@example.org', 'Elternteil']]))
            ->assertRedirect();

        $values = ImportRow::query()->firstOrFail()->values;
        $this->assertSame('440000001', $values[7]);
    }
}
