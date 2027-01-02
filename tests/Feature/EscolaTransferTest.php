<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Escola\ConnectorsEscolaClient;
use App\Escola\EscolaAllowlist;
use App\Escola\EscolaBatch;
use App\Escola\EscolaClient;
use App\Escola\EscolaException;
use App\Escola\FakeEscolaClient;
use App\Models\EscolaTransfer;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Handover\HandoverConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Übertragung ins Escola-Dossier (#17, Entscheid E4, Datenschutz-Auflagen 150, 156–161, 166). Testliste des Issues:
 * Zuordnung anzeigen und bestätigen, nur mit Recht und zweitem Faktor, Probelauf, nur Testobjekte (Allowlist),
 * Protokoll. Nur der Fake-Treiber bzw. Http::fake mit preventStrayRequests, nur erfundene Daten.
 */
final class EscolaTransferTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures, TransitionFixtures;

    /** erfundener Inhalt der Rückseite (K4): darf in keiner Antwort an admin erscheinen */
    private const K4_MARKER = 'ERFUNDENER-K4-INHALT-NACHTEILSAUSGLEICH';

    private const PASSWORD = 'erfundenes-escola-passwort-7';

    private FakeEscolaClient $fake;

    /** @var list<string> */
    private array $logs = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        $this->createClassWithStudents();
        $this->fake = new FakeEscolaClient(EscolaAllowlist::fromConfig());
        $this->app->instance(EscolaClient::class, $this->fake);
        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logs[] = $event->message.' '.json_encode($event->context);
        });
    }

    /**
     * Formular und Rückseite signiert abgelegt (wie nach #16), Rückseite mit dem K4-Schlüssel; optional auch der ZE2 als
     * eigenes Dokument (ohne Formular der Sekundarschule bei Nichteinigung, #124).
     *
     * @param  list<string>  $kinds
     */
    private function storedDocuments(?TransitionStudent $student = null, array $kinds = [SignatureRequest::KIND_FORM, SignatureRequest::KIND_SPECIAL_NEEDS]): void
    {
        $student ??= $this->student;
        foreach ($kinds as $kind) {
            $pdf = "%PDF-1.4\n% erfundenes signiertes Testdokument {$kind}"
                .($kind === SignatureRequest::KIND_SPECIAL_NEEDS ? ' '.self::K4_MARKER : '')."\n%%EOF\n";
            $request = new SignatureRequest;
            $request->forceFill([
                'transition_student_id' => $student->id,
                'document_kind' => $kind,
                'status' => 'stored',
                'provider' => 'fake',
                'initiated_by_type' => 'user',
                'sent_at' => now(),
                'completed_at' => now(),
                'stored_at' => now(),
                'signed_sha256' => hash('sha256', $pdf),
                'includes_second_stage' => $kind === SignatureRequest::KIND_SECOND_DECISION,
            ])->save();
            $document = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addMonths(6)]);
            $document->setPdf($pdf, SignedDocument::keyRefFor($kind));
            $document->save();
        }
        $this->giveHandoverConsent($student);
    }

    private function linked(int $escolaId = 650): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->student->forceFill(['escola_student_id' => $escolaId, 'escola_link_confirmed_at' => now(), 'escola_link_confirmed_by_id' => $admin->id])->save();
    }

    private function escolaLogin(): string
    {
        $this->post('/verwaltung/escola/anmelden', ['username' => 'verwaltung.test', 'password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->post('/verwaltung/escola/code', ['code' => FakeEscolaClient::CODE])->assertSessionHasNoErrors();

        return (string) $this->fake->lastToken;
    }

    private function page(): string
    {
        return '/verwaltung/escola/kinder/'.$this->student->id;
    }

    /** @return list<array<string, mixed>> */
    private function securityEvents(string $action): array
    {
        return DB::table('security_events')->where('action', $action)->get()->map(fn ($row): array => (array) $row)->all();
    }

    public function test_nur_mit_recht_und_zweitem_faktor(): void
    {
        $this->get('/verwaltung/escola')->assertRedirect('/anmelden');

        // E4: vorerst nur admin – auch nicht Schulleitung, Bearbeitung, SHP
        foreach (['reader', 'editor', 'school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/escola')->assertForbidden();
            $this->post('/verwaltung/escola/anmelden', ['username' => 'x', 'password' => 'y'])->assertForbidden();
            $this->post($this->page().'/uebertragen', ['confirm' => true])->assertForbidden();
        }
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can', fn ($can): bool => collect($can)->get('escola_transfers.write') === false));

        $this->signIn('admin');
        $this->get('/verwaltung/escola')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/escola/index')
            ->where('auth.can', fn ($can): bool => collect($can)->get('escola_transfers.write') === true)
            ->where('escola.active', false));

        // zweiter Faktor älter als 10 Minuten → frische Bestätigung verlangt, nichts geht an Escola
        $this->travel(11)->minutes();
        $this->get('/verwaltung/escola')->assertRedirect('/admin/bestaetigen');
        $this->post('/verwaltung/escola/anmelden', ['username' => 'verwaltung.test', 'password' => self::PASSWORD])->assertRedirect('/admin/bestaetigen');
        $this->assertSame([], $this->fake->calls);
    }

    public function test_anmeldung_mit_zweitem_faktor_token_nie_in_db_log_oder_antwort(): void
    {
        $this->signIn('admin');
        $this->post('/verwaltung/escola/anmelden', ['username' => 'verwaltung.test', 'password' => 'falsch'])
            ->assertSessionHasErrors(['username' => 'Die Anmeldung bei Escola ist fehlgeschlagen.']);

        $this->post('/verwaltung/escola/anmelden', ['username' => 'verwaltung.test', 'password' => self::PASSWORD])->assertSessionHasNoErrors();
        $token = (string) $this->fake->lastToken;
        $this->assertNotSame('', $token);
        $index = $this->get('/verwaltung/escola')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('escola.active', true)
            ->where('escola.authenticated', false)
            ->where('escola.methods.0.id', 'totp'));
        $this->post('/verwaltung/escola/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/verwaltung/escola/code', ['code' => FakeEscolaClient::CODE])->assertSessionHasNoErrors();
        $after = $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page->where('escola.authenticated', true));

        // Token nur verschlüsselt in der serverseitigen Sitzung; nie in Antwort, Datenbank oder Protokoll
        $this->assertNotSame($token, session('escola.session.token'));
        foreach ([$index, $after] as $response) {
            $this->assertStringNotContainsString($token, (string) $response->getContent());
            foreach ($response->headers->getCookies() as $cookie) {
                $this->assertStringNotContainsString($token, (string) $cookie->getValue());
            }
        }
        foreach (Schema::getTables() as $table) {
            $dump = (string) json_encode(DB::table($table['name'])->get());
            $this->assertStringNotContainsString($token, $dump, "Token in {$table['name']}");
            $this->assertStringNotContainsString(self::PASSWORD, $dump, "Passwort in {$table['name']}");
        }
        $this->assertStringNotContainsString($token, implode("\n", $this->logs));
        $this->assertStringNotContainsString(self::PASSWORD, implode("\n", $this->logs));
        $this->assertCount(1, $this->securityEvents('escola.login'));
    }

    public function test_abmelden_bei_escola_per_knopf_registry_abmelden_ablauf_und_scheduler(): void
    {
        $admin = $this->signIn('admin');
        $token = $this->escolaLogin();
        $this->post('/verwaltung/escola/abmelden')->assertRedirect();
        $this->assertFalse($this->fake->isActive($token));

        // Abmelden aus der Registry meldet auch bei Escola ab
        $token = $this->escolaLogin();
        $this->post('/abmelden')->assertRedirect('/anmelden');
        $this->assertFalse($this->fake->isActive($token));

        // Ablauf nach 15 Minuten: nächste Anfrage meldet ab
        $this->actingAs($admin)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $token = $this->escolaLogin();
        $this->travel(16)->minutes();
        $this->withSession([TwoFactor::SESSION_STEP_UP => now()->getTimestamp()]);
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page->where('escola.active', false));
        $this->assertFalse($this->fake->isActive($token));

        // Scheduler-Absicherung: Browser geschlossen, Sitzung abgelaufen → registry:escola-abmelden meldet ab
        $this->travelBack();
        $this->withSession([TwoFactor::SESSION_STEP_UP => now()->getTimestamp()]);
        $token = $this->escolaLogin();
        $this->artisan('registry:escola-abmelden')->assertSuccessful();
        $this->assertTrue($this->fake->isActive($token), 'noch nicht abgelaufen');
        $this->travel(16)->minutes();
        $this->artisan('registry:escola-abmelden')->assertSuccessful();
        $this->assertFalse($this->fake->isActive($token));
        $this->assertNotEmpty($this->securityEvents('escola.logout'));

        // Die Person kommt zurück: kein zweites Abmelden, sonst stünde ein falscher Fehlschlag im Protokoll (#548)
        $before = count($this->securityEvents('escola.logout'));
        $this->fake->failNext('logout', 'session_expired');
        $this->withSession([TwoFactor::SESSION_STEP_UP => now()->getTimestamp()]);
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page->where('escola.active', false));
        $this->assertCount($before, $this->securityEvents('escola.logout'));
    }

    /** #548: Ein gescheitertes Abmelden steht als Fehlschlag im Protokoll, der Ablauf bleibt gleich. */
    public function test_gescheitertes_abmelden_steht_als_fehlschlag_im_protokoll(): void
    {
        $this->signIn('admin');
        $token = $this->escolaLogin();
        $this->fake->failNext('logout', 'unreachable');
        $this->post('/verwaltung/escola/abmelden')->assertRedirect();
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page->where('escola.active', false));

        // Scheduler: abgelaufene Sitzung, Escola antwortet mit einem Fehler
        $this->escolaLogin();
        $this->travel(16)->minutes();
        $this->fake->failNext('logout', 'provider_error');
        $this->artisan('registry:escola-abmelden')->assertSuccessful();

        $events = array_map(fn (array $event): array => [$event['result'], json_decode((string) $event['details'], true)], $this->securityEvents('escola.logout'));
        $this->assertEquals([
            ['failed', ['reason' => 'user', 'error' => 'unreachable']],
            ['failed', ['reason' => 'expired', 'error' => 'provider_error', 'count' => 1]],
        ], $events);
        $this->assertStringNotContainsString($token, (string) json_encode($this->securityEvents('escola.logout')));
    }

    /** #548: Der Treiber meldet ein nicht bestätigtes Abmelden nur mit festem Code, ohne Token und Fremdtext. */
    public function test_connectors_treiber_meldet_gescheitertes_abmelden(): void
    {
        $base = 'https://connectors.example/escola';
        $driver = new ConnectorsEscolaClient($base, 'test-api-key', new EscolaAllowlist([650], true));
        Http::fakeSequence($base.'/*')->push(['detail' => 'Rohtext Bärtschi'], 500)->push(['detail' => 'Not Found'], 404)->push(['detail' => 'Wartung'], 503)->push(['status' => 'abgemeldet']);
        foreach (['provider_error', 'provider_error', 'provider_error'] as $code) {
            try {
                $driver->logout('sitzungstoken-erfunden-123');
                $this->fail('Fehler erwartet');
            } catch (EscolaException $e) {
                $this->assertSame($code, $e->code());
                $this->assertStringNotContainsString('Bärtschi', $e->getMessage());
                $this->assertStringNotContainsString('sitzungstoken', $e->getMessage());
            }
        }
        $driver->logout('sitzungstoken-erfunden-123');
        Http::assertSentCount(4);
    }

    public function test_zuordnung_anzeigen_und_bestaetigen(): void
    {
        $this->storedDocuments();
        $admin = $this->signIn('admin');
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.id', $this->student->id)
            ->where('students.0.escola_student_id', null)
            // ohne Recht für die Rückseite zählt sie nicht mit (Z7, #202, Auflage 632)
            ->where('students.0.documents', 1));
        // ohne Escola-Anmeldung keine Suche
        $this->from($this->page())->post($this->page().'/suche', ['name' => 'SuS'])->assertRedirect($this->page())->assertSessionHasErrors('username');

        $this->escolaLogin();
        $this->get($this->page())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/escola/kind')
            ->where('link', null)
            ->where('candidates', null));

        // Suche nach Name: nur Treffer der Allowlist (651 und 9001 «Bärtschi» bleiben verborgen), minimal
        $this->post($this->page().'/suche', ['name' => $this->student->family_name])->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('searched', true)->where('candidates', []));
        $this->post($this->page().'/suche', ['name' => 'SuS'])->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('candidates', 1)
                ->where('candidates.0.id', 650)
                ->where('candidates.0.family_name', 'SuS')
                ->where('candidates.0.born_on', '2013-01-01')
                ->where('candidates.0.class_name', 'zukünftig'));
        $this->post($this->page().'/suche', ['escola_id' => 650])->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('candidates.0.id', 650));
        $this->assertNull($this->student->refresh()->escola_student_id, 'Anzeige speichert nichts');

        // Bestätigung verlangt, dann mit Akteur protokolliert
        $this->post($this->page().'/zuordnung', ['escola_id' => 650])->assertSessionHasErrors('confirm');
        $this->post($this->page().'/zuordnung', ['escola_id' => 650, 'confirm' => true])->assertSessionHasNoErrors();
        $this->student->refresh();
        $this->assertSame(650, $this->student->escola_student_id);
        $this->assertSame($admin->id, $this->student->escola_link_confirmed_by_id);
        $this->assertNotNull($this->student->escola_link_confirmed_at);
        $events = $this->securityEvents('escola.link_confirmed');
        $this->assertCount(1, $events);
        $this->assertSame($admin->id, $events[0]['actor_id']);
        $this->assertStringContainsString($this->student->id, (string) $events[0]['details']);
        $this->get($this->page())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('link.escola_student_id', 650)
            ->where('link.confirmed_by', $admin->name));

        // dieselbe Escola-ID nicht für ein zweites Kind; nie per AHV-Nummer gesucht
        $other = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        $this->post('/verwaltung/escola/kinder/'.$other->id.'/zuordnung', ['escola_id' => 650, 'confirm' => true])->assertSessionHasErrors('link');
        $ahv = (string) $this->student->social_security_number;
        $this->assertNotSame('', $ahv);
        $this->assertStringNotContainsString($ahv, implode("\n", $this->fake->calls));
        $this->assertStringNotContainsString($ahv, implode("\n", $this->logs));
    }

    public function test_nur_ids_der_allowlist_testobjekte(): void
    {
        $this->storedDocuments();
        $this->signIn('admin');
        $this->escolaLogin();

        $this->post($this->page().'/suche', ['escola_id' => 651])->assertSessionHasErrors(['search' => 'Diese Escola-ID ist nicht freigegeben (Allowlist).']);
        $this->post($this->page().'/zuordnung', ['escola_id' => 9001, 'confirm' => true])->assertSessionHasErrors('link');
        $this->assertNull($this->student->refresh()->escola_student_id);
        foreach ($this->fake->calls as $call) {
            $this->assertStringNotContainsString(':651', $call);
            $this->assertStringNotContainsString(':9001', $call);
        }

        // Ausserhalb Produktion nur Testobjekte (649, 650, 120, 3), auch wenn mehr eingetragen ist; leer = nichts
        config(['registry.escola.write_allowlist' => [650, 777]]);
        $allowlist = EscolaAllowlist::fromConfig();
        $this->assertSame([650], $allowlist->ids);
        $this->assertTrue($allowlist->allows(650));
        $this->assertFalse($allowlist->allows(777));
        config(['registry.escola.write_allowlist' => []]);
        $this->assertFalse(EscolaAllowlist::fromConfig()->allows(650));
        // Produktion: gesetzte Liste gilt, leere Liste = alle
        $this->app['env'] = 'production';
        $this->assertTrue(EscolaAllowlist::fromConfig()->allows(777));
        config(['registry.escola.write_allowlist' => [777]]);
        $this->assertFalse(EscolaAllowlist::fromConfig()->allows(650));
        $this->app['env'] = 'testing';

        // Treiber connectors prüft vor JEDEM Aufruf mit Schüler-ID, ohne Anfrage
        $driver = new ConnectorsEscolaClient('https://connectors.example/escola', 'test-api-key', new EscolaAllowlist([650], true));
        Http::fake();
        foreach ([
            fn () => $driver->student('tokentokentoken', 651),
            fn () => $driver->folder('tokentokentoken', 651),
            fn () => $driver->upload('tokentokentoken', 651, 64, 'a.pdf', '%PDF-1.4', true),
            fn () => $driver->upload('tokentokentoken', 651, 64, 'a.pdf', '%PDF-1.4', false),
            fn () => $driver->delete('tokentokentoken', 651, 5001),
        ] as $call) {
            try {
                $call();
                $this->fail('Allowlist nicht geprüft');
            } catch (EscolaException $e) {
                $this->assertSame('not_allowed', $e->code());
            }
        }
        Http::assertNothingSent();
    }

    /**
     * Z7 (#202, Auflage 632): admin hat kein Recht für die Rückseite und sieht in Escola nirgends, ob es sie gibt – keine
     * Dokumentart, keine Anzahl, die sie einschliesst, kein Protokolleintrag, keine Zeile im Probelauf, nicht in
     * «Escola-Entfernung offen». Übertragen wird sie trotzdem (Rückmeldung je Kind). Keine Standardrolle hat zugleich
     * Escola und das Recht für die Rückseite.
     */
    public function test_admin_ohne_recht_sieht_die_rueckseite_nirgends(): void
    {
        $this->storedDocuments();
        $admin = $this->signIn('admin');
        $this->assertFalse($admin->can('transition_students.read_special_needs'));
        $this->linked();
        // Formular schon übertragen, die Rückseite (später signiert) noch nicht
        $form = SignedDocument::query()->withoutContent()->whereHas('request', fn ($q) => $q->where('document_kind', 'form'))->firstOrFail();
        $form->forceFill(['transferred_at' => now()])->save();
        EscolaTransfer::query()->create([
            'transition_student_id' => $this->student->id, 'signed_document_id' => $form->id, 'document_kind' => 'form',
            'escola_student_id' => 650, 'escola_file_id' => 9001, 'dry_run' => false, 'status' => 'succeeded',
            'performed_by_id' => $admin->id, 'performed_at' => now(),
        ]);
        $blind = function (string $method, string $url, array $data = []): void {
            $response = $this->call($method, $url, $data)->assertOk();
            $props = json_encode($response->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
            $this->assertIsString($props);
            $this->assertStringNotContainsString('Beilage «Fördermassnahmen»', $props, $url);
            $this->assertStringNotContainsString('"special_needs"', $props, $url);
            $this->assertStringNotContainsString('Rueckseite', $props, $url);
        };

        $blind('GET', '/verwaltung/escola');
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.documents', 1)->where('students.0.transferred', 1));
        $blind('GET', $this->page());
        $this->get($this->page())->assertInertia(fn (AssertableInertia $page) => $page
            ->has('documents', 1)->where('pending', true)->has('transfers', 1));
        $blind('GET', '/verwaltung/escola/einschulungen/'.$this->round->id.'/sammellauf');

        // Probelauf und Übertragung gehen über die Rückseite, ohne sie zu nennen
        $this->escolaLogin();
        $blind('POST', $this->page().'/probelauf');
        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertSame(['Uebertritt-Rueckseite-signiert.pdf'], $this->fake->storedFiles(650, 65));
        $blind('GET', $this->page());
        $this->get($this->page())->assertInertia(fn (AssertableInertia $page) => $page->where('pending', false)->has('transfers', 1));
        $special = EscolaTransfer::query()->where('document_kind', 'special_needs')->where('dry_run', false)->firstOrFail();

        // «nicht eintretend»: Escola-Entfernung offen ohne die Rückseite (Aufgabe für SL/SHP, Auflage 653), Rückgängig 404
        $this->student->forceFill(['not_entering_at' => now()])->save();
        $blind('GET', '/verwaltung/escola');
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page->has('removals', 1));
        $this->escolaLogin();
        $this->post('/verwaltung/escola/transfers/'.$special->id.'/rueckgaengig', ['confirm' => true])->assertNotFound();
        $this->assertSame('succeeded', $special->refresh()->status);
    }

    /** #1081: Nach einem Nein der Eltern lässt sich die übertragene Beilage in Escola entfernen; das Protokoll nennt das Kind nicht mehr. */
    public function test_beilage_nach_einem_nein_aus_escola_entfernen(): void
    {
        $this->storedDocuments();
        $this->signIn('admin');
        $this->linked();
        $this->escolaLogin();
        $this->post($this->page().'/probelauf')->assertOk();
        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertSessionHasNoErrors();
        $special = EscolaTransfer::query()->where('document_kind', 'special_needs')->where('dry_run', false)->firstOrFail();
        $this->switchOn();
        $this->login($this->account('administration.special_needs', 'administration.pupils_head'));
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page->has('removals', 0));

        HandoverConsent::answer($this->student->guardians()->firstOrFail(), false);
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page->has('removals', 1)->where('removals.0.id', $special->id));
        $entries = collect($this->get('/verwaltung/escola/protokoll')->assertOk()->viewData('page')['props']['entries']);
        $this->assertNull($entries->firstWhere('id', $special->id)['student']);
        $this->escolaLogin();
        $this->post('/verwaltung/escola/transfers/'.$special->id.'/rueckgaengig', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertSame('undone', $special->refresh()->status);
    }

    public function test_probelauf_zeigt_ziel_und_schreibt_nichts(): void
    {
        $this->storedDocuments();
        $this->signIn('admin');
        $this->linked();
        $this->escolaLogin();

        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertSessionHasErrors(['transfer' => 'Bitte zuerst den Probelauf ausführen.']);
        $this->post($this->page().'/probelauf')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plan.ok', true)
            // admin ohne Recht für die Rückseite: nur die Zeile des Formulars (Z7, #202, Auflage 632); geprüft wird
            // die Rückseite trotzdem (Protokoll unten: 2 Probeläufe)
            ->has('plan.items', 1)
            ->where('plan.items.0.kind', 'form')
            ->where('plan.items.0.folder', 'Schüler:innen-Dokumente / Übertritt')
            ->where('plan.items.0.file_name', 'Uebertritt-Formular-signiert.pdf')
            ->where('pending', true)
            ->where('link.escola_student_id', 650)
            ->where('dry_run_ready', true));

        // nichts in Escola, nichts als übertragen vermerkt; nur das Protokoll (Probelauf)
        $this->assertNotEmpty($this->fake->uploads);
        $this->assertTrue(collect($this->fake->uploads)->every(fn (array $u): bool => $u['dry_run'] === true));
        $this->assertSame([], $this->fake->storedFiles(650, 64));
        $this->assertSame([], $this->fake->storedFiles(650, 65));
        $this->assertSame(0, SignedDocument::query()->whereNotNull('transferred_at')->count());
        $this->assertSame(2, EscolaTransfer::query()->where('dry_run', true)->where('status', 'succeeded')->whereNull('escola_file_id')->count());
        $this->assertTrue(collect($this->fake->uploads)->contains(fn (array $u): bool => $u['name'] === 'Uebertritt-Rueckseite-signiert.pdf' && $u['folder'] === 65));
        $this->assertSame(0, EscolaTransfer::query()->where('dry_run', false)->count());
    }

    public function test_uebertragen_mit_protokoll_markierung_und_abmelden(): void
    {
        $this->storedDocuments();
        $admin = $this->signIn('admin');
        $this->linked();
        $token = $this->escolaLogin();
        $this->post($this->page().'/probelauf')->assertOk();

        $this->post($this->page().'/uebertragen')->assertSessionHasErrors('confirm');
        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertSessionHasNoErrors()->assertRedirect($this->page());

        // Formular in den Übertritt-Ordner, Rückseite nur in den SL/SHP-Ordner, neutrale Dateinamen
        $this->assertSame(['Uebertritt-Formular-signiert.pdf'], $this->fake->storedFiles(650, 64));
        $this->assertSame(['Uebertritt-Rueckseite-signiert.pdf'], $this->fake->storedFiles(650, 65));
        $real = collect($this->fake->uploads)->where('dry_run', false)->values();
        $this->assertCount(2, $real);
        $special = $real->firstWhere('folder', 65);
        $this->assertIsArray($special);
        $this->assertStringContainsString(self::K4_MARKER, $special['pdf'], 'Beilage «Fördermassnahmen» serverseitig entschlüsselt übertragen');

        // Protokoll nur mit IDs und festen Codes; Dokumente als übertragen vermerkt (Löschfrist ≤ 30 Tage)
        $transfers = EscolaTransfer::query()->where('dry_run', false)->get();
        $this->assertCount(2, $transfers);
        foreach ($transfers as $transfer) {
            $this->assertSame('succeeded', $transfer->status);
            $this->assertSame(650, $transfer->escola_student_id);
            $this->assertNotNull($transfer->escola_file_id);
            $this->assertSame($admin->id, $transfer->performed_by_id);
            $this->assertSame($this->student->id, $transfer->transition_student_id);
        }
        $dump = (string) json_encode(DB::table('escola_transfers')->get());
        $this->assertStringNotContainsString($this->student->family_name, $dump);
        foreach (SignedDocument::query()->withoutContent()->get() as $document) {
            $this->assertNotNull($document->transferred_at);
            $this->assertTrue($document->delete_after->lte(now()->addDays(30)));
        }
        $this->assertCount(1, $this->securityEvents('escola.transferred'));

        // nach der Übertragung bei Escola abgemeldet; erneut übertragen verlangt neue Anmeldung
        $this->assertFalse($this->fake->isActive($token));
        $this->from($this->page())->post($this->page().'/probelauf')->assertSessionHasErrors('username');
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.transferred', 1));
    }

    /** Das Formular zeigt Nationalität und Erstsprache: ohne deren Recht keine Übertragung (#322, Auflage 1357). */
    public function test_formular_nur_mit_recht_auf_nationalitaet_und_erstsprache(): void
    {
        $this->storedDocuments();
        $this->signIn('admin');
        $this->linked();
        $this->escolaLogin();
        $this->post($this->page().'/probelauf')->assertOk();   // gültiger Probelauf, danach fällt das Recht weg
        /** @var array<string, list<string>> $roles */
        $roles = config('eduksx.access.roles');
        config(['eduksx.access.roles' => array_map(fn (array $rights): array => array_values(array_diff($rights, ['transition_students.read_protected'])), $roles)]);
        $this->from($this->page())->post($this->page().'/uebertragen', ['confirm' => true])
            ->assertSessionHasErrors(['transfer' => EscolaBatch::LABELS['form_right_missing']]);
        $this->escolaLogin();
        $this->from($this->page())->post($this->page().'/probelauf')->assertSessionHasErrors();
        $this->assertSame([], array_filter($this->fake->uploads, fn (array $upload): bool => ! $upload['dry_run']));
        $this->assertSame(0, EscolaTransfer::query()->where('dry_run', false)->count());
    }

    /** Auflage 342: abgelegter ZE2 (eigenes Dokument, #124) geht mit neutralem Dateinamen in den Ordner des Formulars. */
    public function test_ze2_in_den_ordner_des_formulars(): void
    {
        $this->storedDocuments(kinds: SignatureRequest::KINDS);
        $this->signIn('admin');
        $this->linked();
        $this->escolaLogin();
        $this->post($this->page().'/probelauf')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plan.ok', true)
            ->where('plan.items.1.kind', 'ze2')
            ->where('plan.items.1.file_name', 'Uebertritt-ZE2-signiert.pdf'));

        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(['Uebertritt-Formular-signiert.pdf', 'Uebertritt-ZE2-signiert.pdf'], $this->fake->storedFiles(650, 64));
        $this->assertSame(['Uebertritt-Rueckseite-signiert.pdf'], $this->fake->storedFiles(650, 65));
        $transfer = EscolaTransfer::query()->where('dry_run', false)->where('document_kind', 'ze2')->firstOrFail();
        $this->assertSame('succeeded', $transfer->status);
        foreach (SignedDocument::query()->withoutContent()->get() as $document) {
            $this->assertNotNull($document->transferred_at);
        }
    }

    public function test_rueckseite_nur_in_sl_shp_ordner(): void
    {
        $this->storedDocuments();
        $this->signIn('admin');
        $this->linked();

        // gleicher Ordner wie das Formular bzw. leer → Abbruch für die Rückseite
        foreach (['Übertritt', ''] as $folder) {
            config(['registry.escola.folder_special_needs' => $folder]);
            $token = $this->escolaLogin();
            $this->post($this->page().'/probelauf')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('plan.ok', false)
                // ohne Recht für die Rückseite keine Zeile dafür, nur die Meldung des Laufs (Z7, #202, Auflage 632)
                ->has('plan.items', 1)
                ->where('plan.items.0.kind', 'form')
                ->where('plan.message', 'Der Zielordner in Escola ist nicht eingerichtet.'));
            $this->assertFalse($this->fake->isActive($token), 'bei Fehler abgemeldet');
        }
        $this->assertFalse(collect($this->fake->uploads)->contains(fn (array $u): bool => $u['name'] === 'Uebertritt-Rueckseite-signiert.pdf'));
        $this->assertSame(2, EscolaTransfer::query()->where('document_kind', 'special_needs')->where('status', 'failed')->where('error_code', 'folder_not_configured')->count());
    }

    public function test_sichtbarer_fehlender_oder_unklarer_ordner_bricht_ab(): void
    {
        $this->storedDocuments();
        $this->signIn('admin');
        $this->linked();

        $cases = [
            'folder_visible' => fn () => $this->fake->setFolder(64, true, false),
            'folder_visibility_unknown' => fn () => $this->fake->setFolder(64, null, null),
            'folder_missing' => fn () => $this->fake->setFolder(64, false, false, remove: true),
        ];
        foreach ($cases as $code => $arrange) {
            $arrange();
            $this->escolaLogin();
            $this->post($this->page().'/probelauf')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('plan.ok', false)
                ->has('plan.items', 1)
                ->where('plan.items.0.status', 'failed'));
            $this->assertSame(1, EscolaTransfer::query()->where('error_code', $code)->where('status', 'failed')->count(), $code);
            $this->fake->setFolder(64, false, false);
        }
        // für Schüler:innen sichtbar ebenso
        $this->fake->setFolder(65, false, true);
        $this->escolaLogin();
        $this->post($this->page().'/probelauf')->assertInertia(fn (AssertableInertia $page) => $page->where('plan.ok', false));
        $this->assertSame(2, EscolaTransfer::query()->where('error_code', 'folder_visible')->count());
        $this->assertSame([], collect($this->fake->uploads)->where('dry_run', false)->all());
        $this->assertFalse(collect($this->fake->uploads)->contains(fn (array $u): bool => $u['folder'] === 65));
    }

    public function test_admin_sieht_keine_k4_inhalte(): void
    {
        $this->storedDocuments();
        $this->signIn('admin');
        $this->linked();
        $this->escolaLogin();
        $responses = [
            $this->get('/verwaltung/escola'),
            $this->get($this->page()),
            $this->post($this->page().'/probelauf'),
        ];
        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertSessionHasNoErrors();
        $responses[] = $this->get($this->page());
        foreach ($responses as $response) {
            $response->assertOk();
            $this->assertStringNotContainsString(self::K4_MARKER, (string) $response->getContent());
            $this->assertStringNotContainsString('signiert-rueckseite.pdf', (string) $response->getContent());
        }
        // Download der Rückseite bleibt gesperrt (U15)
        $this->get('/verwaltung/kinder/'.$this->student->id.'/unterschrift/signiert-rueckseite.pdf')->assertForbidden();
        $this->get('/verwaltung/kinder/'.$this->student->id.'/rueckseite.pdf')->assertForbidden();
        $this->assertSame([], DB::table('security_events')->where('action', 'special_needs.read')->pluck('id')->all());
    }

    public function test_rueckgaengig_loescht_in_escola(): void
    {
        $this->storedDocuments();
        $admin = $this->signIn('admin');
        $this->linked();
        $this->escolaLogin();
        $this->post($this->page().'/probelauf')->assertOk();
        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertSessionHasNoErrors();
        $transfer = EscolaTransfer::query()->where('dry_run', false)->where('document_kind', 'form')->firstOrFail();
        $this->get($this->page())->assertInertia(fn (AssertableInertia $page) => $page->where('locked', true));

        // nur angemeldet und mit Bestätigung; Probelauf-Einträge nie
        $this->from($this->page())->post('/verwaltung/escola/transfers/'.$transfer->id.'/rueckgaengig', ['confirm' => true])->assertSessionHasErrors('username');
        $token = $this->escolaLogin();
        $this->post('/verwaltung/escola/transfers/'.$transfer->id.'/rueckgaengig')->assertSessionHasErrors('confirm');
        $dry = EscolaTransfer::query()->where('dry_run', true)->firstOrFail();
        $this->post('/verwaltung/escola/transfers/'.$dry->id.'/rueckgaengig', ['confirm' => true])->assertSessionHasErrors('transfer');
        $this->post('/verwaltung/escola/transfers/'.$transfer->id.'/rueckgaengig', ['confirm' => true])->assertSessionHasNoErrors();

        $this->assertSame([], $this->fake->storedFiles(650, 64));
        $this->assertContains('delete:650:'.$transfer->escola_file_id, $this->fake->calls);
        $transfer->refresh();
        $this->assertSame('undone', $transfer->status);
        $this->assertSame($admin->id, $transfer->undone_by_id);
        $this->assertNotNull($transfer->undone_at);
        $form = SignedDocument::query()->withoutContent()->findOrFail($transfer->signed_document_id);
        $this->assertNull($form->transferred_at);
        $this->assertFalse($this->fake->isActive($token), 'nach Rückgängig abgemeldet');
        $this->assertCount(1, $this->securityEvents('escola.transfer_undone'));
    }

    public function test_connectors_treiber_vertrag_ohne_fremdtexte(): void
    {
        $base = 'https://connectors.example/escola';
        Http::fake([
            $base.'/api/v1/auth/login' => Http::response(['status' => '2fa_erforderlich', 'session' => 'sitzungstoken-erfunden-123', 'methoden' => [['method' => 'sms', 'label' => 'SMS an 079 000 00 01', 'maskedPhoneNumber' => '079 *** ** 01']]]),
            $base.'/api/v1/auth/2fa' => Http::response(['status' => 'angemeldet', 'session' => 'sitzungstoken-erfunden-123']),
            $base.'/api/v1/students/650/documents?ordner_id=64' => Http::response(['id' => 64, 'name' => 'Übertritt', 'pfad' => ['Schüler:innen-Dokumente', 'Übertritt'], 'sichtbar_eltern' => false, 'sichtbar_schueler' => false, 'unterordner' => [], 'dateien' => [['folderFileId' => 1, 'name' => 'Alt', 'extension' => 'pdf']]]),
            $base.'/api/v1/students/650/documents/64*' => Http::response(['person_id' => 650, 'ordner_id' => 64, 'ordner' => 'Schüler:innen-Dokumente / Übertritt', 'datei' => 'Uebertritt-Formular-signiert.pdf', 'groesse' => 8, 'probelauf' => false, 'datei_id' => 7001]),
            $base.'/api/v1/students/650/documents/7001*' => Http::response(['geloescht' => true]),
            $base.'/api/v1/students/650*' => Http::response(['detail' => 'Interner Fehler mit Rohtext Bärtschi'], 500),
            $base.'/api/v1/auth/logout' => Http::response(['status' => 'abgemeldet']),
        ]);
        $driver = new ConnectorsEscolaClient($base, 'test-api-key', new EscolaAllowlist([650], true));

        $login = $driver->login('verwaltung.test', self::PASSWORD);
        $this->assertFalse($login->authenticated);
        $this->assertSame([['id' => 'sms', 'label' => 'SMS an …']], $login->methods);
        $this->assertTrue($driver->verifyCode($login->token, '123456'));
        $folder = $driver->folder($login->token, 650, 64);
        $this->assertSame(['Alt.pdf'], $folder->fileNames);
        $this->assertFalse($folder->visibleToGuardians);
        $upload = $driver->upload($login->token, 650, 64, 'Uebertritt-Formular-signiert.pdf', '%PDF-1.4', false);
        $this->assertSame(7001, $upload->fileId);
        $driver->delete($login->token, 650, 7001);
        try {
            $driver->student($login->token, 650);
            $this->fail('Fehler erwartet');
        } catch (EscolaException $e) {
            $this->assertSame('provider_error', $e->code());
            $this->assertStringNotContainsString('Bärtschi', $e->getMessage());
            $this->assertStringNotContainsString('sitzungstoken', $e->getMessage());
        }
        $driver->logout($login->token);

        Http::assertSent(fn (HttpRequest $r): bool => $r->url() === $base.'/api/v1/auth/login'
            && $r['benutzername'] === 'verwaltung.test' && $r['passwort'] === self::PASSWORD
            && $r->hasHeader('X-API-Key', 'test-api-key') && ! $r->hasHeader('X-Escola-Session'));
        Http::assertSent(fn (HttpRequest $r): bool => str_starts_with($r->url(), $base.'/api/v1/students/650/documents/64?')
            && str_contains($r->url(), 'probelauf=false') && str_contains($r->url(), 'dateiname=Uebertritt-Formular-signiert.pdf')
            && $r->method() === 'POST' && $r->body() === '%PDF-1.4' && $r->hasHeader('Content-Type', 'application/pdf')
            && $r->hasHeader('X-Escola-Session', 'sitzungstoken-erfunden-123'));
        Http::assertSent(fn (HttpRequest $r): bool => $r->method() === 'DELETE' && $r->url() === $base.'/api/v1/students/650/documents/7001?probelauf=false');
        Http::assertSent(fn (HttpRequest $r): bool => $r->url() === $base.'/api/v1/auth/logout' && $r->hasHeader('X-Escola-Session', 'sitzungstoken-erfunden-123'));

        // ohne Adresse oder Schlüssel kein Aufruf
        try {
            (new ConnectorsEscolaClient('', '', new EscolaAllowlist([650], true)))->login('a', 'b');
            $this->fail('not_configured erwartet');
        } catch (EscolaException $e) {
            $this->assertSame('not_configured', $e->code());
        }
    }

    /** Vertrag 2.0 der Connectors (#371): jeder Aufruf geht an den englischen Pfad unter /api/v1. */
    public function test_connectors_treiber_pfade_vertrag_2(): void
    {
        $base = 'https://connectors.example/escola';
        $token = 'sitzungstoken-erfunden-123';
        $sent = [];
        Http::fake(function (HttpRequest $r) use (&$sent, $base, $token) {
            $path = substr($r->url(), strlen($base));
            $sent[] = $r->method().' '.$path;

            return Http::response(match (true) {
                str_starts_with($path, '/api/v1/auth/') => ['status' => 'angemeldet', 'session' => $token],
                $path === '/api/v1/students?ohne_klasse=true' => [['id' => 650, 'nachname' => 'Muster', 'vorname' => 'Kim', 'klasse' => null]],
                str_starts_with($path, '/api/v1/students/650/documents/7001?') => ['geloescht' => true],
                str_starts_with($path, '/api/v1/students/650/documents/64?') => ['person_id' => 650, 'ordner_id' => 64, 'probelauf' => true],
                str_starts_with($path, '/api/v1/students/650/documents') => ['id' => 1, 'name' => 'Dokumente', 'unterordner' => [], 'dateien' => []],
                default => ['id' => 650, 'felder' => ['name' => 'Muster', 'vorname' => 'Kim', 'geburtstag' => '01.02.2014']],
            });
        });
        $driver = new ConnectorsEscolaClient($base, 'test-api-key', new EscolaAllowlist([650], true));

        $driver->login('verwaltung.test', self::PASSWORD);
        $driver->chooseMethod($token, 'sms');
        $driver->resendCode($token);
        $driver->verifyCode($token, '123456');
        $this->assertCount(1, $driver->searchStudents($token, 'Muster'));
        $this->assertSame('2014-02-01', $driver->student($token, 650)->bornOn);
        $driver->folder($token, 650);
        $driver->folder($token, 650, 64);
        $driver->upload($token, 650, 64, 'a.pdf', '%PDF-1.4', true);
        $driver->delete($token, 650, 7001);
        $driver->logout($token);

        $this->assertSame([
            'POST /api/v1/auth/login',
            'POST /api/v1/auth/2fa/method',
            'POST /api/v1/auth/2fa/resend',
            'POST /api/v1/auth/2fa',
            'GET /api/v1/students?ohne_klasse=true',
            'GET /api/v1/students/650?abschnitte=name%2Cpersonalien',
            'GET /api/v1/students/650/documents',
            'GET /api/v1/students/650/documents?ordner_id=64',
            'POST /api/v1/students/650/documents/64?dateiname=a.pdf&probelauf=true',
            'DELETE /api/v1/students/650/documents/7001?probelauf=false',
            'POST /api/v1/auth/logout',
        ], $sent);
    }

    /** #371, Auflage 1561: Ohne Bestätigung oder bei fehlendem Pfad (alter Connector-Server, Proxy) gilt die Datei nicht als gelöscht. */
    public function test_connectors_treiber_geloescht_nur_mit_bestaetigung(): void
    {
        $base = 'https://connectors.example/escola';
        Http::fake([
            $base.'/api/v1/students/650/documents/1?*' => Http::response(['detail' => 'Not Found'], 404),
            $base.'/api/v1/students/650/documents/2?*' => Http::response('<h1>404</h1>', 404),
            $base.'/api/v1/students/650/documents/3?*' => Http::response(['detail' => 'Der Eintrag wurde nicht gefunden.'], 404),
            $base.'/api/v1/students/650/documents/4?*' => Http::response('<h1>Wartung</h1>'),
        ]);
        $driver = new ConnectorsEscolaClient($base, 'test-api-key', new EscolaAllowlist([650], true));
        foreach ([1 => 'provider_error', 2 => 'provider_error', 4 => 'invalid_response'] as $fileId => $code) {
            try {
                $driver->delete('sitzungstoken-erfunden-123', 650, $fileId);
                $this->fail('Fehler erwartet');
            } catch (EscolaException $e) {
                $this->assertSame($code, $e->code());
            }
        }
        $driver->delete('sitzungstoken-erfunden-123', 650, 3);
        Http::assertSentCount(4);
    }

    /** Review PR #91: Doppelklick bzw. zweite Person – je Kind höchstens eine Übertragung gleichzeitig. */
    public function test_doppelklick_uebertragen_nur_einmal(): void
    {
        $this->storedDocuments();
        $this->signIn('admin');
        $this->linked();
        $this->escolaLogin();
        $this->post($this->page().'/probelauf')->assertOk();
        $lock = Cache::lock('escola-transfer:'.$this->student->id, 300);
        $this->assertTrue($lock->get());

        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertSessionHasErrors('transfer');
        $this->assertSame(0, collect($this->fake->uploads)->where('dry_run', false)->count());
        $this->assertSame(0, EscolaTransfer::query()->where('dry_run', false)->count());

        $lock->release();
        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertSame(2, EscolaTransfer::query()->where('dry_run', false)->count());
    }

    /** Review PR #91: Upload gelungen, Vermerk in registry gescheitert → Datei in Escola löschen bzw. mit ID protokollieren. */
    public function test_upload_ohne_vermerk_wird_in_escola_geloescht_oder_protokolliert(): void
    {
        $this->storedDocuments();
        $this->signIn('admin');
        $this->linked();
        EscolaTransfer::creating(function (EscolaTransfer $transfer): void {
            if (! $transfer->dry_run && $transfer->status === 'succeeded') {
                throw new \RuntimeException('erfundener Datenbankfehler');
            }
        });

        // Löschen in Escola gelingt: keine Datei bleibt zurück
        $this->escolaLogin();
        $this->post($this->page().'/probelauf')->assertOk();
        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertServerError();
        $real = collect($this->fake->uploads)->where('dry_run', false);
        $this->assertCount(1, $real);
        $this->assertSame([], $this->fake->storedFiles(650, 64));
        $this->assertSame(1, collect($this->fake->calls)->filter(fn (string $c): bool => str_starts_with($c, 'delete:650:'))->count());
        $this->assertNull(SignedDocument::query()->withoutContent()->whereHas('request', fn ($q) => $q->where('document_kind', 'form'))->value('transferred_at'));

        // Löschen in Escola scheitert: Eintrag «failed» mit escola_file_id
        $this->escolaLogin();
        $this->post($this->page().'/probelauf')->assertOk();
        $this->fake->failNext('delete', 'unreachable');
        $this->post($this->page().'/uebertragen', ['confirm' => true])->assertServerError();
        $this->assertSame(['Uebertritt-Formular-signiert.pdf'], $this->fake->storedFiles(650, 64));
        $failed = EscolaTransfer::query()->where('dry_run', false)->where('status', 'failed')->firstOrFail();
        $this->assertSame('not_recorded', $failed->error_code);
        $this->assertNotNull($failed->escola_file_id);
        $this->assertCount(1, $this->securityEvents('escola.transfer_not_recorded'));
    }

    /** Review PR #91: gleichzeitige Zuordnung derselben Escola-ID → Meldung statt Datenbankfehler. */
    public function test_gleichzeitige_zuordnung_derselben_escola_id(): void
    {
        $this->signIn('admin');
        $this->escolaLogin();
        $other = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        // die andere Zuordnung wird zwischen Prüfung und Speichern gespeichert
        TransitionStudent::updating(function (TransitionStudent $student) use ($other): void {
            if ($student->id === $this->student->id) {
                DB::table('transition_students')->where('id', $other->id)->update(['escola_student_id' => 650, 'escola_link_confirmed_at' => now()]);
            }
        });

        $this->post($this->page().'/zuordnung', ['escola_id' => 650, 'confirm' => true])
            ->assertSessionHasErrors(['link' => 'Diese Escola-ID ist bereits einem anderen Kind zugeordnet.']);
        $this->assertNull(DB::table('transition_students')->where('id', $this->student->id)->value('escola_student_id'));
    }

    public function test_protokoll_loeschjob(): void
    {
        $this->storedDocuments();
        $this->signIn('admin');
        $this->linked();
        $this->escolaLogin();
        $this->post($this->page().'/probelauf')->assertOk();
        $this->assertSame(2, EscolaTransfer::query()->count());
        $this->travel(366)->days();
        $this->artisan('registry:escola-protokoll-aufraeumen')->assertSuccessful();
        $this->assertSame(0, EscolaTransfer::query()->count());
    }
}
