<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Import\ImportFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Importassistent (#626, #627, Auflagen 1680–1684): korrigieren, vergleichen, auslassen, Historie und Protokoll. Alle Namen
 * und Adressen sind erfunden.
 */
final class ImportAssistantTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'Schulhaus;Klasse;Name;Vorname;Geburtsdatum;Name Mutter;E-Mail Mutter;AHV-Nummer;Allergien';

    private TransitionRound $round;

    private SendingMunicipality $municipality;

    protected function setUp(): void
    {
        parent::setUp();
        $this->round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        $this->municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterlingen']);
        $this->signIn('secretariat');
    }

    private function url(ImportRun $run, string $path): string
    {
        return '/verwaltung/importe/'.$run->id.$path;
    }

    private function prepare(string ...$rows): ImportRun
    {
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', implode("\r\n", [self::HEADER, ...$rows])."\r\n"),
            'sending_municipality_id' => $this->municipality->id,
        ])->assertSessionHasNoErrors();
        $run = ImportRun::query()->where('status', 'mapping')->sole();
        $this->post($this->url($run, '/zuordnung'), ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])->assertSessionHasNoErrors();

        return $run->refresh();
    }

    private function line(ImportRun $run, int $line): ImportRow
    {
        return $run->rows()->where('line_number', $line)->sole();
    }

    /** #1010, Auflage 2500: weder aus einem alten Lauf noch aus einem alten Profil */
    public function test_ahv_nummer_als_spaltenname_kommt_nicht_ins_profil(): void
    {
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', self::HEADER."\r\nDorf;6a;Muster;Lia;12.03.2015;Muster;;;\r\n"),
            'sending_municipality_id' => $this->municipality->id,
        ])->assertSessionHasNoErrors();
        $run = ImportRun::query()->sole();
        $map = ImportFields::suggest($run->source_columns, null);
        $columns = $run->source_columns;
        $columns[$map['given_name']] = '756.0000.0000.34';
        $run->forceFill(['source_columns' => $columns])->save();
        $this->post($this->url($run, '/zuordnung'), ['map' => $map, 'confirmed' => ImportFields::keys()])->assertSessionHasNoErrors();
        $profile = (array) $this->municipality->refresh()->import_column_map;
        $this->assertArrayHasKey('family_name', $profile);
        $this->assertArrayNotHasKey('given_name', $profile);
    }

    public function test_fehler_direkt_korrigieren_und_neu_pruefen(): void
    {
        $run = $this->prepare(
            'Dorf;6a;Muster;Lia;;Muster;keine-adresse;;Erfundene Angabe',
            'Dorf;6a;Muster;Lia;12.03.2015;Muster;e.muster@familie.example;;',
        );
        $row = $this->line($run, 2);
        $this->assertSame(1, $run->error_count);

        $detail = $this->getJson($this->url($run, '/vorschau/zeilen/'.$row->id))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $fields = collect((array) $detail->json('fields'))->keyBy('key');
        $this->assertSame('keine-adresse', $fields['guardian1_email']['value']);
        $this->assertSame('Geburtsdatum fehlt.', $fields['born_on']['problem']);
        // besondere Angaben sind nie dabei (1432)
        $this->assertFalse($fields->has('allergies'));
        $detail->assertDontSee('Erfundene Angabe');

        // bleibt ein Fehler, wird nichts gespeichert
        $this->post($this->url($run, '/vorschau/zeilen/'.$row->id), ['values' => ['born_on' => '2015-03-12']])
            ->assertSessionHasErrors(['values.guardian1_email'])->assertSessionDoesntHaveErrors(['values.born_on']);
        $this->assertNull($row->refresh()->values['born_on']);

        $this->post($this->url($run, '/vorschau/zeilen/'.$row->id), ['values' => ['born_on' => '2015-03-12', 'guardian1_email' => 'E.Muster@familie.example']])
            ->assertSessionHasNoErrors()->assertRedirect($this->url($run, '/vorschau'));
        $row->refresh();
        $this->assertNull($row->error_codes);
        $this->assertSame(['2015-03-12', 'e.muster@familie.example', 'Erfundene Angabe'], [$row->values['born_on'], $row->values['guardian1_email'], $row->values['allergies']]);
        $this->assertSame(['born_on', 'guardian1_email'], $row->corrected_fields);
        // jetzt ist die zweite Zeile doppelt
        $this->assertSame('in_file', $this->line($run, 3)->duplicate_kind);
        $this->assertSame([0, 1], [$run->refresh()->error_count, $run->duplicate_count]);

        // Protokoll der Sicherheit nur mit Feldnamen
        $details = (string) DB::table('security_events')->where('action', 'imports.row_corrected')->value('details');
        $this->assertStringContainsString('born_on', $details);
        $this->assertStringNotContainsString('muster', mb_strtolower($details));
    }

    public function test_nur_felder_der_zeile_lassen_sich_aendern(): void
    {
        $run = $this->prepare('Dorf;6a;Muster;Lia;;Muster;;;Erfunden');
        $row = $this->line($run, 2);

        foreach (['allergies', 'social_security_number', 'unbekannt'] as $field) {
            $this->post($this->url($run, '/vorschau/zeilen/'.$row->id), ['values' => [$field => 'x']])->assertSessionHasErrors('values.'.$field);
        }
        $other = ImportRow::factory()->create();
        $this->getJson($this->url($run, '/vorschau/zeilen/'.$other->id))->assertNotFound();
        $this->post($this->url($run, '/vorschau/zeilen/'.$other->id), ['values' => ['born_on' => '2015-03-12']])->assertNotFound();
        $this->post($this->url($run, '/entscheid'), ['row' => $other->id, 'resolution' => 'skip'])->assertNotFound();
    }

    public function test_ahv_nummer_ersetzen_ohne_sie_anzuzeigen(): void
    {
        $run = $this->prepare('Dorf;6a;Muster;Lia;12.03.2015;Muster;;756.1234.5678.90;');
        $row = $this->line($run, 2);

        $detail = $this->getJson($this->url($run, '/vorschau/zeilen/'.$row->id))->assertOk()->assertDontSee('756.1234');
        $this->assertTrue(collect((array) $detail->json('fields'))->firstWhere('key', 'social_security_number')['hidden']);
        $this->post($this->url($run, '/vorschau/zeilen/'.$row->id), ['values' => ['social_security_number' => '756.12']])->assertSessionHasErrors('values.social_security_number');
        $this->assertSame('756.1234.5678.90', $row->refresh()->values['social_security_number']);
    }

    public function test_dublette_vergleichen_und_entscheiden(): void
    {
        $first = $this->prepare('Dorf;6a;Muster;Lia;12.03.2015;Muster;;;');
        $this->post($this->url($first, '/uebernehmen'))->assertSessionHasNoErrors();
        $run = $this->prepare(
            'Dorf;6b;Muster;Lia;12.03.2015;Muster;;;',
            'Dorf;6a;Beispiel;Noa;01.07.2015;Beispiel;;;',
            'Dorf;6b;Beispiel;Noa;01.07.2015;Beispiel;;;',
            'Dorf;6a;Ohnedatum;Eli;;Ohnedatum;;;',
        );
        $this->get($this->url($run, '/vorschau'))->assertInertia(fn (AssertableInertia $page) => $page->where('summary.open', 3)->where('summary.importing', 1));

        $existing = $this->getJson($this->url($run, '/vorschau/zeilen/'.$this->line($run, 2)->id))->json('comparison');
        $this->assertNull($existing['line']);
        $this->assertSame(['class'], collect($existing['fields'])->where('different', true)->pluck('key')->all());
        $this->assertSame(['6b', '6a'], [$existing['fields'][4]['file'], $existing['fields'][4]['other']]);
        $this->assertSame(3, $this->getJson($this->url($run, '/vorschau/zeilen/'.$this->line($run, 4)->id))->json('comparison.line'));

        $this->post($this->url($run, '/entscheid'), ['row' => $this->line($run, 4)->id, 'resolution' => 'include'])->assertSessionHasNoErrors();
        $this->post($this->url($run, '/entscheid'), ['resolution' => 'include'])->assertSessionHasErrors('row');
        // die übrigen offenen auslassen, der getroffene Entscheid bleibt
        $this->post($this->url($run, '/entscheid'), ['resolution' => 'skip'])->assertSessionHasNoErrors();
        $this->assertSame('include', $this->line($run, 4)->resolution);
        $this->get($this->url($run, '/vorschau'))->assertInertia(fn (AssertableInertia $page) => $page->where('summary.open', 0)->where('summary.importing', 2));
        // zurücknehmen
        $this->post($this->url($run, '/entscheid'), ['row' => $this->line($run, 5)->id, 'resolution' => null])->assertSessionHasNoErrors();
        $this->assertNull($this->line($run, 5)->resolution);

        $this->post($this->url($run, '/uebernehmen'))->assertRedirect($this->url($run, '/ergebnis'));
        $this->assertSame(3, TransitionStudent::query()->count());
    }

    public function test_protokoll_ohne_namen_und_werte(): void
    {
        $run = $this->prepare(
            'Dorf;6a;Muster;Lia;;Muster;e.muster@familie.example;;Erfunden',
            'Dorf;6a;Ohnedatum;Eli;;Ohnedatum;;;',
        );
        $this->get($this->url($run, '/protokoll.csv'))->assertNotFound();
        $this->post($this->url($run, '/vorschau/zeilen/'.$this->line($run, 2)->id), ['values' => ['born_on' => '12.03.2015']])->assertSessionHasNoErrors();
        $this->post($this->url($run, '/uebernehmen'))->assertSessionHasNoErrors();

        $this->get($this->url($run, '/ergebnis'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/import/result')->where('run.created_count', 1)->where('run.report_url', $this->url($run, '/protokoll.csv')));
        $csv = $this->get($this->url($run, '/protokoll.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('2;Importiert;;Geburtsdatum', $csv);
        $this->assertStringContainsString('3;"Nicht importiert (Fehler)";"Geburtsdatum fehlt.";', $csv);
        foreach (['Lia', 'Eli', 'Ohnedatum', '2015', 'familie.example', 'Erfunden', 'Allergien'] as $value) {
            $this->assertStringNotContainsString($value, $csv);
        }
        // die Historie hält vom Protokoll nur «changed» fest
        $this->assertStringNotContainsString('Geburtsdatum fehlt', (string) DB::table('data_changes')->where('subject_type', 'import_runs')->pluck('changes')->implode(''));

        // danach lässt sich nichts mehr korrigieren oder entscheiden
        $this->post($this->url($run, '/entscheid'), ['resolution' => 'skip'])->assertSessionHasErrors('run');
        $this->get($this->url($run, '/vorschau'))->assertRedirect($this->url($run, '/ergebnis'));
    }

    public function test_zurueck_beginnt_mit_derselben_schulgemeinde_neu(): void
    {
        $run = $this->prepare('Dorf;6a;Muster;Lia;12.03.2015;Muster;;;');

        $this->post($this->url($run, '/verwerfen'), ['restart' => true])
            ->assertRedirect('/verwaltung/einschulungen/'.$this->round->id.'/import?schulgemeinde='.$this->municipality->id);
        $this->assertSame(0, ImportRow::query()->count());
        // die Zuordnung ist gemerkt
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', self::HEADER."\r\nDorf;6a;Muster;Lia;12.03.2015;Muster;;;\r\n"),
            'sending_municipality_id' => $this->municipality->id,
        ]);
        $next = ImportRun::query()->where('status', 'mapping')->sole();
        $this->get($this->url($next, '/zuordnung'))->assertInertia(fn (AssertableInertia $page) => $page->where('remembered', fn ($fields): bool => collect($fields)->contains('family_name')));
    }

    public function test_primar_sieht_nur_eigene_importe_und_deren_protokoll(): void
    {
        $sek = $this->prepare('Dorf;6a;Muster;Lia;12.03.2015;Muster;;;');
        $this->post($this->url($sek, '/uebernehmen'))->assertSessionHasNoErrors();

        $office = User::factory()->withTwoFactor()->make(['email' => 'verwaltung@musterlingen.example', 'role' => 'primary_office']);
        $office->forceFill(['sending_municipality_id' => $this->municipality->id, 'last_login_on' => today()])->save();
        $delivery = new MunicipalityDelivery(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->municipality->id]);
        $delivery->forceFill(['due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now(), 'invited_user_id' => $office->id])->save();
        $this->actingAs($office)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $list = '/primar/einschulungen/'.$this->round->id.'/liste';

        $this->get($list)->assertInertia(fn (AssertableInertia $page) => $page->has('imports', 0));
        foreach (['/ergebnis', '/protokoll.csv'] as $path) {
            $this->get('/primar/importe/'.$sek->id.$path)->assertNotFound();
        }

        $this->post($list, ['file' => UploadedFile::fake()->createWithContent('liste.csv', self::HEADER."\r\nDorf;6b;Beispiel;Noa;;Beispiel;;;\r\nDorf;6b;Muster;Lia;12.03.2015;Muster;;;\r\n")]);
        $run = ImportRun::query()->where('status', 'mapping')->sole();
        $base = '/primar/importe/'.$run->id;
        $this->post($base.'/zuordnung', ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])->assertSessionHasNoErrors();
        $row = $this->line($run, 2);
        // Vergleich mit dem erfassten Kind der eigenen Schulgemeinde: nur fünf Grundangaben (Auflage 1681)
        $comparison = (array) $this->getJson($base.'/vorschau/zeilen/'.$this->line($run, 3)->id)->assertOk()->json('comparison');
        $this->assertSame(['family_name', 'given_name', 'born_on', 'school', 'class'], array_column($comparison['fields'], 'key'));
        $this->getJson($base.'/vorschau/zeilen/'.$row->id)->assertOk();
        $this->post($base.'/vorschau/zeilen/'.$row->id, ['values' => ['born_on' => '2015-07-01']])->assertSessionHasNoErrors()->assertRedirect($base.'/vorschau');
        $this->getJson($base.'/vorschau/zeilen/'.ImportRow::factory()->create()->id)->assertNotFound();
        $this->post($base.'/uebernehmen')->assertRedirect($base.'/ergebnis');
        $this->get($base.'/ergebnis')->assertInertia(fn (AssertableInertia $page) => $page->where('layout', 'primary')->where('urls.next', '/primar/einschulungen/'.$this->round->id.'/kinder'));
        $this->get($list)->assertInertia(fn (AssertableInertia $page) => $page->has('imports', 1)->where('imports.0.report_url', $base.'/protokoll.csv'));
    }

    public function test_eingaben_der_korrektur_kommen_nie_in_die_sitzung(): void
    {
        $run = $this->prepare('Dorf;6a;Muster;Lia;12.03.2015;Muster;;756.1234.5678.90;');

        $this->post($this->url($run, '/vorschau/zeilen/'.$this->line($run, 2)->id), ['values' => ['social_security_number' => '756.12', 'guardian1_email' => 'e.muster@familie.example']])
            ->assertSessionHasErrors('values.social_security_number');
        $this->assertArrayNotHasKey('values', (array) session()->getOldInput());
    }

    public function test_leseprotokoll_ohne_werte_und_herkunft_nur_mit_leserecht(): void
    {
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/import', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', "Name;Vorname;Geburtsdatum;Name Mutter;Beziehung 1;Nationalität\r\nMuster;Lia;12.03.2015;Muster;Grosstante;Musterland\r\n"),
            'sending_municipality_id' => $this->municipality->id,
        ])->assertSessionHasNoErrors();
        $run = ImportRun::query()->sole();
        $this->post($this->url($run, '/zuordnung'), ['map' => ImportFields::suggest($run->source_columns, null), 'confirmed' => ImportFields::keys()])->assertSessionHasNoErrors();
        $this->get($this->url($run, '/vorschau'))->assertOk();
        $this->assertSame(1, DB::table('security_events')->where('action', 'imports.preview_read')->count());

        $fields = collect((array) $this->getJson($this->url($run, '/vorschau/zeilen/'.$this->line($run, 2)->id))->assertOk()->json('fields'))->keyBy('key');
        $this->assertSame('Musterland', $fields['nationality_code']['value']);
        $this->assertSame(['mother', 'father', 'foster_mother', 'foster_father', 'fathers_partner_f', 'mothers_partner_m', 'mothers_partner_f', 'fathers_partner_m', 'guardian'], array_column($fields['guardian1_relationship']['options'], 'value'));
        $event = (string) DB::table('security_events')->where('action', 'imports.row_read')->value('details');
        $this->assertStringContainsString('nationality_code', $event);
        foreach (['Lia', 'Muster', '2015'] as $value) {
            $this->assertStringNotContainsString($value, $event);
        }
    }

    public function test_schon_erfasst_geht_vor_doppelt_in_der_liste(): void
    {
        $first = $this->prepare('Dorf;6a;Muster;Lia;12.03.2015;Muster;;;');
        $this->post($this->url($first, '/uebernehmen'))->assertSessionHasNoErrors();
        $run = $this->prepare('Dorf;6a;Muster;Lia;12.03.2015;Muster;;;', 'Dorf;6b;Muster;Lia;12.03.2015;Muster;;;');

        $this->assertSame(['existing', 'existing'], $run->rows()->orderBy('line_number')->pluck('duplicate_kind')->all());
        $this->post($this->url($run, '/entscheid'), ['row' => $this->line($run, 3)->id, 'resolution' => 'include'])->assertSessionHasErrors('row');
    }

    public function test_erneuter_import_ergaenzt_nur_leere_angaben(): void
    {
        $first = $this->prepare('Dorf;6a;Muster;Lia;12.03.2015;Muster;;;', 'Dorf;6a;Beispiel;Noa;01.07.2015;Beispiel;noa.eltern@familie.example;756.1234.5678.97;');
        $this->post($this->url($first, '/uebernehmen'))->assertSessionHasNoErrors();
        $run = $this->prepare('Dorf;6b;Muster;Lia;12.03.2015;Muster;e.muster@familie.example;756.9217.0769.85;', 'Dorf;6a;Beispiel;Noa;01.07.2015;Beispiel;andere@familie.example;756.9217.0769.85;');
        $this->post($this->url($run, '/uebernehmen'))->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $text): bool => str_contains($text, 'bei 1 schon erfassten Kind fehlende Angaben ergänzt; 1 Zeile nicht übernommen.'));

        $students = TransitionStudent::query()->with(['guardians', 'transitionClass'])->get()->keyBy('given_name');
        $this->assertCount(2, $students);
        $this->assertSame('756.9217.0769.85', $students['Lia']->social_security_number);
        $this->assertSame('e.muster@familie.example', $students['Lia']->guardians->sole()->email);
        $this->assertSame('6a', $students['Lia']->transitionClass?->name, 'Klasse bleibt');
        // vorhandene Angaben bleiben, auch wenn die Liste anders lautet
        $this->assertSame('756.1234.5678.97', $students['Noa']->social_security_number);
        $this->assertSame('noa.eltern@familie.example', $students['Noa']->guardians->sole()->email);
        $this->assertStringContainsString('Schon vorhanden, fehlende Angaben ergänzt', $this->get($this->url($run, '/protokoll.csv'))->streamedContent());
    }

    public function test_erneuter_import_fuellt_nicht_eintretende_kinder_nicht_wieder_auf(): void
    {
        $line = 'Dorf;6a;Muster;Lia;12.03.2015;Muster;e.muster@familie.example;756.9217.0769.85;';
        $first = $this->prepare($line);
        $this->post($this->url($first, '/uebernehmen'))->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->sole();
        $student->guardians()->delete();
        $student->forceFill(['social_security_number' => null, 'not_entering_at' => now()])->save();

        $run = $this->prepare($line);
        $this->post($this->url($run, '/uebernehmen'))->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $text): bool => ! str_contains($text, 'ergänzt'));
        $this->assertNull($student->refresh()->social_security_number);
        $this->assertSame(0, $student->guardians()->count());
    }

    public function test_eigenes_kind_zaehlt_mit_und_steht_im_protokoll(): void
    {
        $run = $this->prepare('Dorf;6a;Muster;Lia;12.03.2015;Muster;;;', ';;Muster;Lia;12.03.2015;Muster;;;');
        $this->post($this->url($run, '/entscheid'), ['row' => $this->line($run, 3)->id, 'resolution' => 'include'])->assertSessionHasNoErrors();

        $this->get($this->url($run, '/vorschau'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.importing', 2)->where('summary.unassigned', 1)->where('summary.bista_incomplete', 2));
        $this->post($this->url($run, '/uebernehmen'))->assertSessionHasNoErrors();
        $this->assertStringContainsString('Importiert als eigenes Kind', $this->get($this->url($run, '/protokoll.csv'))->streamedContent());
    }

    public function test_administration_sieht_fehlende_besondere_angaben_nicht_je_kind(): void
    {
        $this->signIn('admin');
        $run = $this->prepare('Dorf;6a;Muster;Lia;12.03.2015;Muster;;;');

        $this->get($this->url($run, '/vorschau'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('validRows.0.bista_missing', fn ($missing): bool => collect($missing)->contains('AHV-Nummer') && ! str_contains(collect($missing)->implode(' '), 'ISR')));
    }

    public function test_zwei_offene_importe_derselben_liste_erfassen_jedes_kind_einmal(): void
    {
        $rows = ['Dorf;6a;Muster;Lia;12.03.2015;Muster;;;', 'Dorf;6a;Beispiel;Noa;01.07.2015;Beispiel;;;'];
        $first = $this->prepare(...$rows);
        $second = $this->prepare(...$rows, ...['Dorf;6a;Neu;Eli;02.08.2015;Neu;;;']);
        $this->assertSame([null, null, null], $second->rows()->orderBy('line_number')->pluck('duplicate_kind')->all());
        $this->post($this->url($first, '/uebernehmen'))->assertRedirect($this->url($first, '/ergebnis'));

        // zurück zu «Daten prüfen» mit Grund, noch nichts importiert
        $this->post($this->url($second, '/uebernehmen'))->assertRedirect($this->url($second, '/vorschau'))
            ->assertSessionHasErrors(['recheck' => 'Noch nichts importiert. 2 Zeilen dieser Liste betreffen Kinder, die inzwischen schon erfasst sind, zum Beispiel durch einen anderen Import. Bitte die Zeilen nochmals prüfen und danach importieren.']);
        $this->assertSame(2, TransitionStudent::query()->count());
        $this->assertSame(['preview', 2], [$second->refresh()->status->value, $second->duplicate_count]);
        $this->assertSame(0, DB::table('security_events')->where('action', 'imports.applied')->where('details', 'like', '%'.$second->id.'%')->count());
        $this->get($this->url($second, '/vorschau'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.existing', 2)->where('summary.importing', 1)->where('summary.open', 0));

        // der zweite Versuch importiert nur das neue Kind
        $this->post($this->url($second, '/uebernehmen'))->assertSessionHasNoErrors()->assertRedirect($this->url($second, '/ergebnis'));
        $this->assertSame(['Beispiel', 'Muster', 'Neu'], TransitionStudent::query()->get()->pluck('family_name')->sort()->values()->all());
        $this->assertSame(1, $second->refresh()->created_count);
    }

    public function test_entscheid_eigenes_kind_verfaellt_wenn_das_kind_inzwischen_erfasst_ist(): void
    {
        $rows = ['Dorf;6a;Muster;Lia;12.03.2015;Muster;;;', 'Dorf;6b;Muster;Lia;12.03.2015;Muster;;;'];
        $first = $this->prepare($rows[0]);
        $second = $this->prepare(...$rows);
        $this->post($this->url($second, '/entscheid'), ['row' => $this->line($second, 3)->id, 'resolution' => 'include'])->assertSessionHasNoErrors();
        $this->post($this->url($first, '/uebernehmen'))->assertSessionHasNoErrors();

        $this->post($this->url($second, '/uebernehmen'))->assertSessionHasErrors('recheck');
        $this->assertNull($this->line($second, 3)->resolution);
        $this->get($this->url($second, '/vorschau'))->assertInertia(fn (AssertableInertia $page) => $page->where('summary.open', 1)->where('summary.importing', 0));
        $this->post($this->url($second, '/uebernehmen'))->assertSessionHasNoErrors();
        $this->assertSame(1, TransitionStudent::query()->count());
    }

    public function test_neues_schulhaus_allein_fuehrt_nicht_zurueck_ein_aehnliches_schon(): void
    {
        $same = $this->prepare('Schulhaus Lindenhof;6a;Beispiel;Noa;01.07.2015;Beispiel;;;');
        $similar = $this->prepare('Lindenhof;6a;Neu;Eli;02.08.2015;Neu;;;');
        $first = $this->prepare('Schulhaus Lindenhof;6a;Muster;Lia;12.03.2015;Muster;;;');
        $this->post($this->url($first, '/uebernehmen'))->assertSessionHasNoErrors();

        // gleiches Schulhaus: die Übernahme verknüpft es selbst
        $this->post($this->url($same, '/uebernehmen'))->assertSessionHasNoErrors()->assertRedirect($this->url($same, '/ergebnis'));
        // ähnliches Schulhaus: zuerst entscheiden, sonst entsteht still ein zweites
        $this->post($this->url($similar, '/uebernehmen'))
            ->assertSessionHasErrors(['recheck' => 'Noch nichts importiert. Die erfassten Angaben dieser Schulgemeinde haben sich seit der Prüfung geändert. Bitte die Zeilen nochmals prüfen und danach importieren.']);
        $this->get($this->url($similar, '/vorschau'))->assertInertia(fn (AssertableInertia $page) => $page->has('suggestions', 1));
        $this->post($this->url($similar, '/uebernehmen'))->assertSessionHasNoErrors();
        $this->assertSame(3, TransitionStudent::query()->count());
    }
}
