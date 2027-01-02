<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Data\Purposes;
use App\Escola\EscolaException;
use App\Escola\EscolaSession;
use App\Escola\Lists\ConnectorsEscolaListClient;
use App\Escola\Lists\EscolaListClient;
use App\Escola\Lists\EscolaListColumns;
use App\Escola\Lists\EscolaListExcel;
use App\Escola\Lists\EscolaListFilter;
use App\Escola\Lists\EscolaListSession;
use App\Escola\Lists\EscolaListTable;
use App\Escola\Lists\FakeEscolaListClient;
use App\Models\ImportRow;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Import\ImportFields;
use App\Transition\Import\ListTemplate;
use App\Transition\Import\XlsxReader;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Klassenlisten aus der Escola der Primarschule laden (#896, U138, Auflagen 2280–2292). Alle Personen sind erfunden. */
final class EscolaListTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    private SendingMunicipality $municipality;

    private User $office;

    private MunicipalityDelivery $delivery;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        $this->municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Musterhausen', 'contact_email' => 'schulverwaltung@musterhausen.example']);
        $this->municipality->forceFill(['escola_key' => 'musterhausen'])->save();
        $this->office = $this->officeOf($this->municipality, 'p.muster@musterhausen.example');
        $this->delivery = $this->deliveryOf($this->municipality, $this->office);
        $this->loginAs($this->office);
    }

    private function officeOf(SendingMunicipality $municipality, string $email): User
    {
        $user = User::factory()->withTwoFactor()->make(['email' => $email, 'role' => 'primary_office']);
        $user->forceFill(['sending_municipality_id' => $municipality->id, 'last_login_on' => today()])->save();

        return $user;
    }

    private function deliveryOf(SendingMunicipality $municipality, User $office): MunicipalityDelivery
    {
        $delivery = new MunicipalityDelivery(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $municipality->id]);
        $delivery->forceFill(['due_on' => now()->addDays(10)->toDateString(), 'invited_at' => now(), 'invited_user_id' => $office->id])->save();

        return $delivery;
    }

    private function loginAs(User $user): void
    {
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    private function url(string $path = ''): string
    {
        return '/primar/einschulungen/'.$this->round->id.'/liste'.$path;
    }

    private function fake(): FakeEscolaListClient
    {
        $client = app(EscolaListClient::class);
        $this->assertInstanceOf(FakeEscolaListClient::class, $client);

        return $client;
    }

    private function authenticate(): string
    {
        $this->post($this->url('/escola/anmelden'), ['username' => 'p.muster', 'password' => 'geheimes-passwort'])->assertSessionHasNoErrors()->assertRedirect($this->url());
        $this->post($this->url('/escola/code'), ['code' => '123 456'])->assertSessionHasNoErrors()->assertRedirect($this->url());

        return (string) $this->fake()->lastToken;
    }

    /** @param  array<string, mixed>  $data */
    private function load(array $data = ['classes' => [601], 'with' => EscolaListColumns::OPTIONAL]): TestResponse
    {
        return $this->post($this->url('/escola/laden'), $data);
    }

    public function test_anmelden_laden_und_importieren(): void
    {
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('escola.active', false)->where('escola.test', true)->where('escola.classes', null));
        $token = $this->authenticate();
        $this->assertContains('login:musterhausen', $this->fake()->calls);
        $response = $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('escola.authenticated', true)
            ->has('escola.classes', 3)->where('escola.classes.2.mixed', true)->missing('escola.token')->missing('escola.owner'));
        $this->assertStringNotContainsString($token, (string) $response->getContent());

        $this->load()->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $text): bool => str_contains($text, '2 Personen ohne bestätigtes Sorgerecht'));
        $run = ImportRun::query()->sole();
        $this->assertSame(['escola', 3, $this->municipality->id, $this->office->id], [$run->source, $run->row_count, $run->sending_municipality_id, $run->started_by_id]);
        // nach dem Laden abgemeldet
        $this->assertFalse($this->fake()->isActive($token));
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('escola.active', false));

        // weiter wie bei einer Datei, jede Spalte sicher zugeordnet
        $map = [];
        $this->get('/primar/importe/'.$run->id.'/zuordnung')->assertInertia(function (AssertableInertia $page) use (&$map): void {
            $map = $page->toArray()['props']['suggestion'];
            $page->where('uncertain', [])->where('droppedColumns', ['Weitere Bemerkungen (Gesundheit)']);
        });
        $this->post('/primar/importe/'.$run->id.'/zuordnung', ['map' => $map])->assertSessionHasNoErrors();
        // die Datei-Zuordnung der Gemeinde bleibt, wie sie war
        $this->assertNull($this->municipality->refresh()->import_column_map);
        $this->post('/primar/importe/'.$run->id.'/uebernehmen')->assertSessionHasNoErrors();
        $this->assertSame(3, TransitionStudent::query()->count());
        $student = TransitionStudent::query()->where('family_name', 'Bergmann')->sole();
        // Escola-ID der Primarschule nur als externe Kennung, nie als ID für das Dossier der Sekundarschule
        $this->assertSame(['P-7000', null], [$student->external_ref, $student->escola_student_id]);
        $this->assertSame('Erfundene Allergie', $student->details?->special['allergies'] ?? null);
    }

    public function test_spalten_decken_alle_importfelder_sicher_ab(): void
    {
        $suggestion = ImportFields::suggestWithCertainty(EscolaListColumns::all(), null);
        $this->assertSame([], $suggestion['uncertain']);
        $this->assertSame([], array_keys(array_filter($suggestion['map'], fn (?int $index): bool => $index === null)));
        $this->assertSame([], array_filter(EscolaListColumns::all(), ImportFields::isForbiddenColumn(...)));
        $this->assertSame([], array_diff(array_keys(ListTemplate::COLUMNS), EscolaListColumns::all()));
    }

    public function test_nur_sechste_klasse_und_sorgeberechtigte(): void
    {
        $this->authenticate();
        $this->load(['classes' => [601, 603]])->assertSessionHasNoErrors();
        $run = ImportRun::query()->sole();
        $rows = ImportRow::query()->orderBy('line_number')->get()->map(fn (ImportRow $row): array => array_combine($run->source_columns, $row->values));
        $this->assertSame(['Bergmann', 'Sommer', 'Winter', 'Morgental'], $rows->pluck('S_Name')->all());
        $this->assertNotContains(EscolaListColumns::GRADE, $run->source_columns);
        // Mutter ohne Sorgerecht: Vater rückt auf; Sorgerecht unbekannt: weggelassen
        $this->assertSame(['Beat', ''], [$rows[1]['A_Vorname'], $rows[1]['B_Vorname']]);
        $this->assertSame(['Anna', ''], [$rows[2]['A_Vorname'], $rows[2]['B_Vorname']]);
        $this->assertSame('', $rows[2]['B_E-Mail']);
    }

    public function test_filter_verwirft_unbekannte_spalten_und_meldet_nur_namen(): void
    {
        $table = EscolaListFilter::apply(new EscolaListTable(['S_Name', 'Blutgruppe', '756.1234.5678.90', 'A_Vorname', EscolaListColumns::GRADE], [['Muster', 'A+', 'x', 'Anna', '6']]), ['S_Name', 'A_Vorname']);
        $this->assertSame(['S_Name', 'A_Vorname'], $table->columns);
        // ohne Angabe zum Sorgerecht gilt niemand als berechtigt
        $this->assertSame([['Muster', '']], $table->rows);
        $this->assertSame('Blutgruppe', $table->omitted[0]);
        $this->assertStringNotContainsString('1234', $table->omitted[1]);
    }

    /** Escola liefert nur Spalten der zweiten Person (#948): Sie rückt auf und geht nicht verloren. */
    public function test_nur_spalten_der_zweiten_person(): void
    {
        $table = new EscolaListTable(['S_Name', 'B_Name', 'B_Vorname', 'B_Sorgeberechtigt', EscolaListColumns::GRADE], [['Muster', 'Muster', 'Beat', 'Ja', '6'], ['Beispiel', 'Beispiel', 'Boris', 'Nein', '6']]);
        $requested = ['S_Name', ...EscolaListColumns::guardian('A'), ...EscolaListColumns::guardian('B')];
        $result = EscolaListFilter::apply($table, $requested);
        $rows = array_map(fn (array $row): array => array_combine($result->columns, $row), $result->rows);
        $this->assertSame(['Muster', 'Beat', 'Ja', '', ''], [$rows[0]['A_Name'], $rows[0]['A_Vorname'], $rows[0]['A_Sorgeberechtigt'], $rows[0]['B_Name'], $rows[0]['B_Vorname']]);
        $this->assertSame(['', ''], [$rows[1]['A_Vorname'], $rows[1]['B_Vorname']]);
        $this->assertSame(1, $result->guardiansWithoutCustody);
        // nie eine Spalte, die nicht verlangt war
        $this->assertSame(['S_Name', 'B_Name'], EscolaListFilter::apply($table, ['S_Name', 'B_Name'])->columns);
    }

    /** Ohne ausdrückliche Wahl kommen weder AHV-Nummer noch besondere Angaben mit (KONZEPT-PLATTFORM CP6, #1058). */
    public function test_geschuetzte_feldgruppen_nur_mit_ausdruecklicher_wahl(): void
    {
        $this->authenticate();
        $this->load(['classes' => [601]])->assertSessionHasNoErrors();
        $columns = ImportRun::query()->sole()->source_columns;
        foreach (['S_AHV-Nummer', 'ISR', 'Allergien', 'Konfession', 'Bemerkungen'] as $column) {
            $this->assertNotContains($column, $columns);
        }
        $this->assertContains('S_Name', $columns);
        $this->assertStringNotContainsString('Erfundene Allergie', (string) json_encode(ImportRow::query()->get()->map(fn (ImportRow $row): array => $row->values)));
    }

    /** Jede Tabelle mit Angaben aus Escola nennt Zweck und Löschfrist (CP6, DB B9). */
    public function test_tabellen_mit_uebernommenen_daten_nennen_zweck_und_frist(): void
    {
        $tables = ['student' => 'transition_students', 'gender' => 'transition_student_details', 'isr' => 'transition_student_details',
            'personal' => 'transition_student_details', 'schooling' => 'transition_student_details', 'special' => 'transition_student_details',
            'guardian' => 'transition_guardians', 'guardian_details' => 'transition_guardians', 'school' => 'sending_schools',
            'class' => 'transition_classes', 'teacher' => 'transition_teachers'];
        // eine neue Ablage braucht hier einen Eintrag und damit Zweck und Frist
        $this->assertEqualsCanonicalizing(array_keys($tables), array_values(array_unique(array_column(ImportFields::all(), 'store'))));
        foreach (array_unique(['import_runs', 'import_rows', 'escola_transfers', ...array_values($tables)]) as $table) {
            $purpose = Purposes::all()[$table] ?? null;
            $this->assertNotNull($purpose, $table);
            $this->assertNotSame('', trim($purpose['purpose']), $table);
            $this->assertNotSame('', trim($purpose['retention']), $table);
        }
    }

    public function test_excel_im_format_der_vorlage(): void
    {
        $token = $this->authenticate();
        $response = $this->postJson($this->url('/escola/excel'), ['classes' => [601], 'with' => EscolaListColumns::OPTIONAL])->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('klassenliste-escola.xlsx', (string) $response->headers->get('Content-Disposition'));
        $path = (string) tempnam(sys_get_temp_dir(), 'test-');
        file_put_contents($path, $response->getContent());
        $file = (new XlsxReader(100))->read($path);
        unlink($path);
        $this->assertSame(array_keys(ListTemplate::COLUMNS), $file->headers);
        $this->assertCount(3, $file->rows);
        $this->assertStringNotContainsString('Erfundene Allergie', (string) json_encode($file->rows));
        $this->assertSame(1, DB::table('security_events')->where('action', 'delivery.escola_list_downloaded')->count());
        // die Anmeldung gilt weiter, nichts gespeichert
        $this->assertTrue($this->fake()->isActive($token));
        $this->assertSame(0, ImportRun::query()->count());
    }

    public function test_excel_nur_mit_textzellen(): void
    {
        $response = EscolaListExcel::response(new EscolaListTable(['S_Name', 'A_Mobile'], [['=1+1', '+41 00 000 00 00']]));
        $path = (string) tempnam(sys_get_temp_dir(), 'test-');
        file_put_contents($path, $response->getContent());
        $cells = array_combine(array_keys(ListTemplate::COLUMNS), array_values((new XlsxReader(100))->read($path)->rows)[0]);
        $zip = new \ZipArchive;
        $zip->open($path);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);
        // Text statt Formel, und Telefonnummern bleiben beim Wiedereinlesen, wie sie sind
        $this->assertStringContainsString('t="inlineStr"><is><t xml:space="preserve">=1+1</t>', $sheet);
        $this->assertSame('+41 00 000 00 00', $cells['A_Mobile']);
        $this->assertStringNotContainsString('<f>', $sheet);
    }

    public function test_ohne_stufe_nur_in_reinen_klassen_und_ahv_auch_aus_freitext(): void
    {
        $columns = ['S_Name', 'Bemerkungen'];
        $table = new EscolaListTable([...$columns, EscolaListColumns::GRADE], [['Muster', 'Nr. 756.0000.0000.00', ''], ['Beispiel', '', '6']]);
        $this->assertCount(2, EscolaListFilter::apply($table, $columns)->rows);
        $mixed = EscolaListFilter::apply($table, $columns, mixed: true);
        $this->assertSame([[['Beispiel', '']], 1], [$mixed->rows, $mixed->studentsWithoutGrade]);
        $this->assertSame(['Muster', ''], EscolaListFilter::apply($table, $columns, withoutAhv: true)->rows[0]);
        $this->expectException(EscolaException::class);
        EscolaListFilter::apply(new EscolaListTable($columns, []), $columns);
    }

    public function test_weggelassenes_melden_beim_laden_und_bei_excel(): void
    {
        $this->authenticate();
        $data = ['classes' => [602, 603], 'with' => ['special_details']];
        $expected = 'Nicht geladen: 1 Kind ohne Stufe, 1 Text mit einer AHV-Nummer.';
        $excel = $this->postJson($this->url('/escola/excel'), ['classes' => [603], 'with' => EscolaListColumns::OPTIONAL])->assertOk();
        $this->assertStringStartsWith('Nicht geladen: 1 Kind ohne Stufe.', rawurldecode((string) $excel->headers->get('X-Message')));
        $this->load($data)->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $text): bool => str_starts_with($text, $expected));
        $run = ImportRun::query()->sole();
        $values = ImportRow::query()->get()->map(fn (ImportRow $row): array => array_combine($run->source_columns, $row->values));
        $this->assertEqualsCanonicalizing(['Kieselbach', 'Lindner', 'Morgental'], $values->pluck('S_Name')->all());
        $this->assertStringNotContainsString('756.', (string) json_encode($values));
    }

    public function test_ohne_schalter_kuerzel_oder_in_produktion_mit_testdaten_gibt_es_die_option_nicht(): void
    {
        $gone = function (): void {
            $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('escola', null));
            $this->post($this->url('/escola/anmelden'), ['username' => 'x', 'password' => 'y'])->assertNotFound();
        };
        config(['registry.features.escola_lists' => false]);
        $gone();
        config(['registry.features.escola_lists' => true, 'registry.escola.lists.driver' => 'connectors']);
        $gone();
        config(['registry.escola.lists.driver' => 'fake']);
        $this->municipality->forceFill(['escola_key' => null])->save();
        $gone();
        $this->assertNull(session(EscolaListSession::SESSION_KEY));
    }

    public function test_fremde_klasse_und_fehlende_auswahl(): void
    {
        $this->authenticate();
        $this->load(['classes' => [999]])->assertSessionHasErrors('classes.0');
        $this->load(['classes' => []])->assertSessionHasErrors('classes');
        $this->load(['classes' => [601], 'with' => ['family_name']])->assertSessionHasErrors('with.0');
        $this->assertSame(0, ImportRun::query()->count());
    }

    public function test_anmeldung_gilt_nur_fuer_konto_und_schulgemeinde(): void
    {
        $token = $this->authenticate();
        $other = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen']);
        $other->forceFill(['escola_key' => 'beispielhausen'])->save();
        $office = $this->officeOf($other, 'a.muster@beispielhausen.example');
        $this->deliveryOf($other, $office);
        $this->loginAs($office);
        $this->load()->assertSessionHasErrors('username');
        $this->assertFalse($this->fake()->isActive($token));
        $this->assertSame(0, ImportRun::query()->count());
    }

    public function test_neues_kuerzel_beendet_die_anmeldung(): void
    {
        $token = $this->authenticate();
        $this->municipality->forceFill(['escola_key' => 'andere'])->save();
        $this->load()->assertSessionHasErrors('username');
        $this->assertFalse($this->fake()->isActive($token));
    }

    public function test_getrennt_von_der_anmeldung_fuer_das_dossier(): void
    {
        $this->authenticate();
        $this->assertNotNull(session(EscolaListSession::SESSION_KEY));
        $this->assertNull(session(EscolaSession::SESSION_KEY));
    }

    public function test_frist_abgelaufen_und_ohne_auftrag(): void
    {
        $this->delivery->forceFill(['due_on' => now()->subDays(40)->toDateString()])->save();
        $this->post($this->url('/escola/anmelden'), ['username' => 'x', 'password' => 'y'])->assertSessionHasErrors('delivery');
        $this->delivery->delete();
        $this->post($this->url('/escola/anmelden'), ['username' => 'x', 'password' => 'y'])->assertNotFound();
        $this->assertSame([], $this->fake()->calls);
    }

    public function test_frischer_zweiter_faktor(): void
    {
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        foreach (['anmelden', 'laden', 'excel'] as $step) {
            $this->postJson($this->url('/escola/'.$step))->assertStatus(423);
        }
    }

    public function test_sekundarschule_hat_keinen_zugang(): void
    {
        $this->loginAs(User::factory()->withTwoFactor()->create(['role' => 'admin']));
        $this->post($this->url('/escola/anmelden'), ['username' => 'x', 'password' => 'y'])->assertForbidden();
    }

    public function test_falsche_angaben_und_fehler_von_escola(): void
    {
        $this->post($this->url('/escola/anmelden'), ['username' => 'p.muster', 'password' => 'falsch'])->assertSessionHasErrors('username');
        // Benutzername und Passwort nie als alte Eingabe in der Sitzung (#945, Auflage 2284)
        $this->assertSame([], array_intersect(['username', 'password'], array_keys((array) session()->getOldInput())));
        $this->post($this->url('/escola/anmelden'), ['username' => 'p.muster', 'password' => 'richtig']);
        $token = (string) $this->fake()->lastToken;
        // ein falscher Code lässt sich wiederholen
        $this->post($this->url('/escola/code'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertTrue($this->fake()->isActive($token));
        $this->post($this->url('/escola/code'), ['code' => '123456'])->assertSessionHasNoErrors();
        // Abbruch beim Laden: nichts gespeichert, abgemeldet
        $this->fake()->failNext('table', 'provider_error');
        $this->load()->assertSessionHasErrors('classes');
        $this->assertFalse($this->fake()->isActive($token));
        $this->assertSame(0, ImportRun::query()->count());
    }

    public function test_ablauf_nach_fuenfzehn_minuten_und_abmelden_mit_der_registry(): void
    {
        $token = $this->authenticate();
        $this->travel(16)->minutes();
        $this->artisan('registry:escola-abmelden')->assertSuccessful();
        $this->assertContains('logout', $this->fake()->calls);
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->load()->assertSessionHasErrors('username');
        $this->assertSame(1, count(array_filter($this->fake()->calls, fn (string $call): bool => $call === 'logout')));
        $this->assertFalse($this->fake()->isActive($token));

        $next = $this->authenticate();
        $this->post('/abmelden');
        $this->assertFalse($this->fake()->isActive($next));
    }

    public function test_protokoll_ohne_namen_token_und_passwort(): void
    {
        $token = $this->authenticate();
        $this->load();
        $log = (string) json_encode(DB::table('security_events')->get());
        foreach ([$token, 'geheimes-passwort', 'p.muster', 'Bergmann', '756.'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
        $this->assertStringContainsString('escola.list_login', $log);
    }

    public function test_zwischenstand_mit_eigenem_schluessel_und_aelterer_bleibt_lesbar(): void
    {
        $this->authenticate();
        $this->load();
        $row = ImportRow::query()->orderBy('line_number')->firstOrFail();
        $stored = (string) DB::table('import_rows')->where('id', $row->id)->value('values');
        try {
            Crypt::decryptString($stored);
            $this->fail('Zwischenstand ist mit dem App-Schlüssel lesbar.');
        } catch (DecryptException) {
            $this->assertStringNotContainsString('Bergmann', $stored);
        }
        DB::table('import_rows')->where('id', $row->id)->update(['values' => Crypt::encryptString((string) json_encode(['Muster', null, 3]))]);
        $this->assertSame(['Muster', null, 3], $row->refresh()->values);
    }

    public function test_kuerzel_an_der_schulgemeinde(): void
    {
        $this->loginAs(User::factory()->withTwoFactor()->create(['role' => 'admin']));
        $this->municipality->refresh();
        $data = ['name' => $this->municipality->name, 'has_agreement' => false, 'archived' => false, 'sort_order' => 0, 'contact_email' => $this->municipality->contact_email];
        $put = fn (string $key): TestResponse => $this->put('/verwaltung/schulen/'.$this->municipality->id, $data + ['escola_key' => $key, 'lock_version' => $this->municipality->refresh()->lock_version]);
        $put('https://escola.example')->assertSessionHasErrors('escola_key');
        $put('Neu-1')->assertSessionHasNoErrors();
        $this->assertSame('neu-1', $this->municipality->refresh()->escola_key);
        $this->assertSame(1, DB::table('security_events')->where('action', 'municipality.escola_key_changed')->count());
        // ausgeschaltet: Das Kürzel bleibt unverändert
        config(['registry.features.escola_lists' => false]);
        $put('anders')->assertSessionHasNoErrors();
        $this->assertSame('neu-1', $this->municipality->refresh()->escola_key);
    }

    private function connectors(string $url = 'https://connectors.example'): ConnectorsEscolaListClient
    {
        return new ConnectorsEscolaListClient($url, 'nur-listen', 10);
    }

    public function test_treiber_connectors(): void
    {
        Http::fake([
            '*/auth/login' => Http::response(['status' => '2fa_erforderlich', 'session' => 'abcdefgh12345678', 'methoden' => []]),
            '*/import-lists/classes*' => Http::response(['klassen' => [
                ['id' => 1, 'name' => '6a', 'schulhaus' => 'Dorf', 'lehrperson' => 'Lea Muster', 'stufen' => [6], 'anzahl' => 20],
                ['id' => 2, 'name' => '5a', 'stufen' => [5], 'anzahl' => 20],
            ]]),
            '*/import-lists' => Http::response(['spalten' => ['S_Name', 'S_Titel'], 'zeilen' => [['Muster', null]], 'weggelassen' => ['Blutgruppe']]),
        ]);
        $client = $this->connectors();
        $this->assertFalse($client->login('musterhausen', 'p.muster', 'geheim')->authenticated);
        $this->assertSame(['6a'], array_map(fn ($class): string => $class->name, $client->classes('abcdefgh12345678')));
        $table = $client->table('abcdefgh12345678', [1], ['S_Name', 'S_Titel']);
        $this->assertSame([[['Muster', '']], ['Blutgruppe']], [$table->rows, $table->omitted]);
        Http::assertSent(fn (HttpRequest $r): bool => str_ends_with($r->url(), '/auth/login') && $r['schule'] === 'musterhausen' && $r['zweck'] === 'klassenliste' && $r->hasHeader('X-API-Key', 'nur-listen'));
        Http::assertSent(fn (HttpRequest $r): bool => str_ends_with($r->url(), '/import-lists') && $r['klassen'] === [1] && $r['stufe'] === 6 && $r->hasHeader('X-Escola-Session', 'abcdefgh12345678'));
    }

    /** Zeilen mit Namen als Schlüssel hätten keine sichere Reihenfolge (#949). */
    public function test_treiber_connectors_lehnt_zeilen_mit_namen_ab(): void
    {
        $answers = [
            ['spalten' => ['S_Name', 'S_Titel'], 'zeilen' => [['S_Titel' => 'Dr.', 'S_Name' => 'Muster']]],
            ['spalten' => ['a' => 'S_Name', 'b' => 'S_Titel'], 'zeilen' => [['Muster', 'Dr.']]],
        ];
        Http::fake(['*' => Http::sequence(array_map(fn (array $answer) => Http::response($answer), $answers))]);
        foreach ($answers as $answer) {
            $this->assertThrows(fn () => $this->connectors()->table('abcdefgh12345678', [1], ['S_Name', 'S_Titel']), EscolaException::class);
        }
    }

    public function test_treiber_connectors_lehnt_unklare_stufen_ab(): void
    {
        Http::fake(['*' => Http::response(['klassen' => [['id' => 1, 'name' => '6a', 'stufen' => [6, '5']]]])]);
        $this->expectException(EscolaException::class);
        $this->connectors()->classes('abcdefgh12345678');
    }

    public function test_treiber_connectors_lehnt_unsicheres_und_unvollstaendiges_ab(): void
    {
        $code = function (callable $call): string {
            try {
                $call();
            } catch (EscolaException $e) {
                return $e->code();
            }

            return 'ok';
        };
        Http::fake(['*' => Http::response(['spalten' => ['S_Name', 'S_Titel'], 'zeilen' => [['Muster']]])]);
        $this->assertSame('not_configured', $code(fn () => $this->connectors('http://connectors.example')->login('a', 'b', 'c')));
        Http::assertNothingSent();
        $this->assertSame('invalid_response', $code(fn () => $this->connectors()->table('abcdefgh12345678', [1], ['S_Name'])));
    }

    public function test_treiber_connectors_folgt_keiner_umleitung(): void
    {
        Http::fake(['*' => Http::response('', 307, ['Location' => 'https://andere.example/'])]);
        $this->expectException(EscolaException::class);
        try {
            $this->connectors()->login('musterhausen', 'p.muster', 'geheim');
        } finally {
            Http::assertSentCount(1);
        }
    }
}
