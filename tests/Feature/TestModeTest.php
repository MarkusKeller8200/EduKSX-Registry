<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Access\AccountRights;
use App\Access\AuditHoldArea;
use App\Access\RoleRequests;
use App\Auth\TwoFactor;
use App\Models\User;
use App\Support\Organization;
use App\Testing\PersonaFunctions;
use App\Testing\TestMode;
use DateTimeImmutable;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\AssignmentRules;
use EduKSX\Core\Auth\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Testmodus (KONZEPT-ADMIN AD23, nur dev; Auflagen 107–117): eine Tester:in wechselt nach echter Anmeldung zwischen
 * erfundenen Testpersonen und öffnet die Sicht der Klassenlehrperson. Erfundene Daten.
 */
final class TestModeTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures, TransitionFixtures;

    private const TESTER = 'tester@schule.example';

    private function enable(): void
    {
        config(['registry.test_mode.enabled' => true, 'registry.test_mode.testers' => [self::TESTER], 'app.url' => 'http://localhost']);
        TestMode::markInstance(true);
    }

    private function tester(): User
    {
        $user = User::factory()->role('editor')->withTwoFactor()->create(['email' => self::TESTER]);
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        return $user;
    }

    private function persona(string $key): User
    {
        TestMode::personas();

        return User::query()->where('email', 'test.'.$key.'@'.TestMode::PERSONA_DOMAIN)->firstOrFail();
    }

    public function test_aus_ohne_schalter_und_ausserhalb_von_dev(): void
    {
        $this->tester();
        $this->post('/testmodus/zuruecksetzen')->assertNotFound();
        $this->get('/verwaltung/einschulungen')->assertInertia(fn ($page) => $page->where('testMode', null));

        $this->enable();
        config(['app.url' => 'https://registry.sek-musterhausen.example']);
        $this->assertFalse(TestMode::enabled(), 'fremder Host');

        $this->enable();
        $this->app['env'] = 'production';
        $this->assertFalse(TestMode::enabled(), 'Produktion');
    }

    public function test_nur_auf_einer_als_testinstanz_markierten_datenbank(): void
    {
        $this->enable();
        $this->tester();
        $persona = $this->persona('admin');
        $this->assertTrue(TestMode::enabled());

        // Datenbank ohne Markierung (z. B. eingespielte Sicherung): Schalter allein genügt nicht (Auflage 116)
        $this->artisan('registry:testinstanz', ['--entfernen' => true])->assertSuccessful();
        $this->assertTrue(TestMode::configured());
        $this->assertFalse(TestMode::enabled());
        $this->post('/testmodus/person/'.$persona->id)->assertNotFound();
        $this->get('/verwaltung/einschulungen')->assertInertia(fn ($page) => $page->where('testMode', null));
        $this->assertTrue(DB::table('security_events')->where('action', 'testmode.instance_unmarked')->exists());

        $this->artisan('registry:testinstanz')
            ->expectsConfirmation('Diese Datenbank enthält nur erfundene Daten und keine Daten aus Produktion?', 'no')
            ->assertFailed();
        $this->assertFalse(TestMode::enabled());

        $this->artisan('registry:testinstanz')
            ->expectsConfirmation('Diese Datenbank enthält nur erfundene Daten und keine Daten aus Produktion?', 'yes')
            ->assertSuccessful();
        $this->assertTrue(TestMode::enabled());
        $this->assertTrue(DB::table('security_events')->where('action', 'testmode.instance_marked')->exists());
    }

    public function test_markieren_nur_auf_dem_dev_system(): void
    {
        $this->artisan('registry:testinstanz')->assertFailed();
        $this->assertFalse(TestMode::instanceMarked());

        $this->enable();
        TestMode::markInstance(false);
        config(['app.url' => 'https://registry.sek-musterhausen.example']);
        $this->artisan('registry:testinstanz')->assertFailed();
        $this->assertFalse(TestMode::instanceMarked());

        $this->expectException(RuntimeException::class);
        TestMode::markInstance(true);
    }

    public function test_in_produktion_startet_die_anwendung_nicht(): void
    {
        $this->enable();
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        TestMode::assertNotInProduction();
    }

    public function test_nur_festgelegte_konten(): void
    {
        $this->enable();
        $this->signIn('admin');
        $persona = $this->persona('schulleitung');

        $this->post('/testmodus/person/'.$persona->id)->assertNotFound();
    }

    public function test_wechsel_zur_testperson_und_zurueck(): void
    {
        $this->enable();
        $tester = $this->tester();
        $persona = $this->persona('schulleitung');

        $this->get('/verwaltung/einschulungen')->assertInertia(fn ($page) => $page
            ->where('testMode.tester', $tester->name)
            // ohne Primarschulgemeinde keine Testperson der Primar-Verwaltung (#111)
            ->has('testMode.personas', count(TestMode::PERSONAS) - 1));

        $this->post('/testmodus/person/'.$persona->id)->assertRedirect('/verwaltung/einschulungen');
        $this->assertAuthenticatedAs($persona);
        $this->assertSame($tester->id, session(TestMode::SESSION_TESTER));
        $this->assertTrue(DB::table('security_events')->where('action', 'testmode.switch')->exists());

        // Schulleitung sieht, was sie sehen darf
        $this->get('/admin')->assertOk();

        $this->post('/testmodus/zurueck')->assertRedirect('/verwaltung/einschulungen');
        $this->assertAuthenticatedAs($tester);
        $this->assertNull(session(TestMode::SESSION_TESTER));
    }

    public function test_wechsel_nur_zu_testpersonen(): void
    {
        $this->enable();
        $this->tester();
        $real = User::factory()->role('admin')->withTwoFactor()->create();

        $this->post('/testmodus/person/'.$real->id)->assertNotFound();
        $this->assertTrue(DB::table('security_events')->where('action', 'testmode.denied')->exists());
    }

    public function test_ausschalten_wirkt_sofort(): void
    {
        $this->enable();
        $this->tester();
        $persona = $this->persona('admin');
        $this->post('/testmodus/person/'.$persona->id);

        config(['registry.test_mode.enabled' => false]);

        $this->get('/verwaltung/einschulungen')->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_testperson_ohne_testerin_wird_abgemeldet(): void
    {
        $this->enable();
        $persona = $this->persona('admin');
        $this->actingAs($persona)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        $this->get('/verwaltung/einschulungen')->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_testpersonen_wirken_nicht_auf_echte_konten(): void
    {
        $this->enable();
        $admin = $this->persona('admin');
        $real = User::factory()->role('reader')->withTwoFactor()->create();
        $other = $this->persona('lesen');
        $accounts = app(AccountAdministration::class);

        try {
            $accounts->disable($admin, $real);
            $this->fail('Testperson darf ein echtes Konto nicht sperren.');
        } catch (ValidationException) {
        }
        $accounts->disable($admin, $other);
        $this->assertNotNull($other->refresh()->disabled_at);

        try {
            $accounts->update($admin, $other, $other->name, 'jemand@schule.example');
            $this->fail('E-Mail einer Testperson ist fest.');
        } catch (ValidationException) {
        }
    }

    public function test_reservierte_domain_nur_fuer_testpersonen(): void
    {
        $this->enable();
        $admin = User::factory()->role('admin')->withTwoFactor()->create();

        $this->expectException(ValidationException::class);
        app(AccountAdministration::class)->create($admin, 'Falsch', 'jemand@'.TestMode::PERSONA_DOMAIN, 'reader');
    }

    public function test_bestaetigung_einer_testperson_mit_dem_code_der_testerin(): void
    {
        $this->enable();
        $tester = $this->tester();
        $persona = $this->persona('admin');
        $this->post('/testmodus/person/'.$persona->id);

        $this->post('/admin/bestaetigen', ['code' => Totp::code((string) $tester->refresh()->two_factor_secret)])
            ->assertSessionHasNoErrors();
        $this->assertNotNull(session(TwoFactor::SESSION_STEP_UP));
    }

    public function test_sicht_der_klassenlehrperson_ohne_mail_und_code(): void
    {
        $this->enable();
        $tester = $this->tester();
        $this->createClassWithStudents();

        $this->get('/verwaltung/einschulungen')->assertInertia(fn ($page) => $page->where(
            'testMode.classes',
            fn ($classes): bool => collect($classes)->pluck('id')->contains($this->class->id),
        ));
        $this->post('/testmodus/klp/'.$this->class->id)->assertRedirect('/uebertritt/uebersicht');
        $this->assertIsString(session(TestMode::SESSION_TRANSITION));
        $this->get('/uebertritt/uebersicht')->assertOk();
        $this->assertTrue(DB::table('security_events')->where('action', 'testmode.transition_access')->exists());
        // Rückseite erst nach Bestätigung (Code gilt als nicht frisch)
        $this->assertSame(0, session('transition.access')['code_at']);
        $this->post('/uebertritt/code', ['code' => Totp::code((string) $tester->refresh()->two_factor_secret)])->assertSessionHasNoErrors();
    }

    public function test_klp_sicht_endet_beim_ausschalten(): void
    {
        $this->enable();
        $this->tester();
        $this->createClassWithStudents();
        $this->post('/testmodus/klp/'.$this->class->id);

        config(['registry.test_mode.enabled' => false]);

        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
        $this->assertNull(session('transition.access'));
    }

    public function test_reservierte_domain_auch_im_kontobefehl_gesperrt(): void
    {
        $this->artisan('registry:konto-anlegen', ['email' => 'x@'.TestMode::PERSONA_DOMAIN])->assertFailed();
    }

    public function test_wechsel_erneuert_die_sitzung_und_verlangt_neue_bestaetigung(): void
    {
        $this->enable();
        $this->tester();
        $persona = $this->persona('admin');
        $this->get('/verwaltung/einschulungen');
        $before = session()->getId();

        $this->post('/testmodus/person/'.$persona->id);

        $this->assertNotSame($before, session()->getId());
        // auch für Aktionen mit 60 Minuten nicht frisch (#590)
        $this->assertLessThan(now()->subMinutes(60)->getTimestamp(), (int) session(TwoFactor::SESSION_CONFIRMED));
        $this->assertNull(session(TwoFactor::SESSION_STEP_UP));
    }

    public function test_rollenantraege_von_testpersonen_nur_fuer_testpersonen(): void
    {
        $this->enable();
        $admin = $this->persona('admin');
        $real = User::factory()->role('reader')->withTwoFactor()->create();

        $this->expectException(ValidationException::class);
        app(RoleRequests::class)->request($admin, $real, 'school_head', 'GN-2026-1');
    }

    public function test_alle_rollen_vereinigt_die_rechte_der_sek_nur_im_testmodus(): void
    {
        $this->enable();
        $this->tester();
        $all = $this->persona('alle');
        $this->assertSame(User::TEST_ALL, $all->role);
        $this->assertSame(User::STAFF_ROLES, $all->roleNames());

        $gate = Gate::forUser($all);
        foreach (['users.manage', 'settings.write', 'statistics.read_sensitive', 'transition_students.read_special_needs', 'placement_decisions.board_write', 'imports.write', 'career_measures.write'] as $ability) {
            $this->assertTrue($gate->allows($ability), $ability);
        }
        // Primar-Verwaltung bleibt eine eigene Testperson (an eine Gemeinde gebunden)
        $this->assertFalse($gate->allows('primary_deliveries.write'));

        // Testmodus aus, Produktion, fremder Host bzw. Datenbank nicht markiert: keine Rechte (Auflagen 410, 419)
        config(['registry.test_mode.enabled' => false]);
        $this->assertSame([], $all->fresh()?->roleNames());
        config(['registry.test_mode.enabled' => true, 'app.url' => 'https://registry.sek-musterhausen.example']);
        $this->assertSame([], $all->fresh()?->roleNames());
        config(['app.url' => 'http://localhost']);
        $this->app['env'] = 'production';
        $this->assertSame([], $all->fresh()?->roleNames());
        $this->app['env'] = 'testing';
        $this->assertSame(User::STAFF_ROLES, $all->fresh()?->roleNames());
        TestMode::markInstance(false);
        $fresh = $all->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame([], $fresh->roleNames());
        $this->assertFalse(Gate::forUser($fresh)->allows('transition_rounds.read'));
    }

    public function test_alle_rollen_ohne_merkmal_testperson_ohne_rechte(): void
    {
        $this->enable();
        $all = $this->persona('alle');

        // Merkmal entfernen verbietet die Datenbank (Auflage 411); ein Objekt ohne Merkmal hat keine Rechte
        $all->is_test_persona = false;
        $this->assertSame([], $all->roleNames());
        $this->expectException(QueryException::class);
        $all->save();
    }

    public function test_alle_rollen_in_der_benutzerverwaltung_fest(): void
    {
        $this->enable();
        $this->tester();
        $admin = $this->persona('admin');
        $all = $this->persona('alle');
        $this->post('/testmodus/person/'.$admin->id);

        $this->get('/admin/benutzer/'.$all->id)->assertInertia(fn ($page) => $page->where('account.role_fixed', true));
    }

    public function test_alle_rollen_im_banner_und_nach_dem_wechsel(): void
    {
        $this->enable();
        $this->tester();
        $all = $this->persona('alle');

        $this->post('/testmodus/person/'.$all->id)->assertRedirect('/verwaltung/einschulungen');
        $this->assertAuthenticatedAs($all);
        $this->get('/admin')->assertOk();
        $this->get('/admin/benutzer')->assertOk();
        $this->get('/verwaltung/einschulungen')->assertInertia(fn ($page) => $page
            ->where('testMode.persona.role', User::ROLE_LABELS[User::TEST_ALL]));
    }

    public function test_alle_rollen_nur_als_testperson_gespeichert(): void
    {
        $this->expectException(QueryException::class);
        User::factory()->create(['role' => User::TEST_ALL]);
    }

    public function test_alle_rollen_behaelt_ihre_rolle(): void
    {
        $this->enable();
        $admin = $this->persona('admin');
        $all = $this->persona('alle');

        try {
            app(AccountAdministration::class)->changeRole($admin, $all, 'reader');
            $this->fail('Rollenwechsel erwartet abgelehnt');
        } catch (ValidationException) {
        }
        try {
            app(RoleRequests::class)->request($admin, $all, 'school_head', 'GN-2026-1');
            $this->fail('Antrag erwartet abgelehnt');
        } catch (ValidationException) {
        }
        $reader = $this->persona('lesen');
        $this->expectException(ValidationException::class);
        app(AccountAdministration::class)->changeRole($admin, $reader, User::TEST_ALL);
    }

    public function test_schnellwechsel_bleibt_auf_der_seite_wenn_die_rolle_sie_oeffnen_darf(): void
    {
        $this->enable();
        $this->tester();
        $head = $this->persona('schulleitung');
        $reader = $this->persona('lesen');

        $this->post('/testmodus/person/'.$head->id, ['ziel' => '/admin?seite=2'])->assertRedirect('/admin?seite=2');
        $this->assertAuthenticatedAs($head);

        // Lesen darf die Administration nicht: Startseite der Rolle mit Hinweis
        $this->post('/testmodus/person/'.$reader->id, ['ziel' => '/admin'])
            ->assertRedirect('/verwaltung/einschulungen')
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'nicht freigegeben'));
        $this->assertAuthenticatedAs($reader);
    }

    public function test_schnellwechsel_nur_zu_eigenen_seiten(): void
    {
        $this->enable();
        $this->tester();
        $head = $this->persona('schulleitung');

        foreach (['//evil.example/admin', 'https://evil.example/admin', '/\\evil.example', '/testmodus/zuruecksetzen', '/uebertritt/klasse', '/', '/gibt-es-nicht', "/admin\n/x", "/ad\0min", "/ad\x7fmin", '/verwaltung/../admin', '/admin/%2e%2e/admin', '/admin/benutzer.csv'] as $ziel) {
            $this->post('/testmodus/person/'.$head->id, ['ziel' => $ziel])->assertRedirect('/verwaltung/einschulungen');
        }
    }

    /** Plan 322 M17: feste Zuweisungen, dieselben Rechte wie die bisherige Rolle; ohne Testmodus keine. */
    public function test_testpersonen_haben_im_neuen_rollenmodell_feste_funktionen(): void
    {
        $this->enable();
        $this->persona('admin');
        $this->assertSame(0, DB::table('access_assignments')->count(), 'ohne neues Modell keine Zuweisungen');
        $this->switchOn();
        $this->persona('admin');
        $count = DB::table('access_assignments')->count();
        $this->persona('admin');
        $this->assertSame($count, DB::table('access_assignments')->count());
        foreach (['admin' => 'users.manage', 'schulleitung' => 'roles.confirm', 'shp' => 'career_measures.write', 'sekretariat' => 'transition_students.read_ahv_sensitive', 'alle' => 'career_measures.write'] as $key => $ability) {
            $this->assertTrue(AccountRights::has($this->persona($key), $ability), $key);
        }
        $this->assertNotContains(true, AccountRights::map($this->persona('lesen')));
        // jede Kombination liesse sich auch wirklich vergeben (E47)
        foreach (array_column(TestMode::PERSONAS, 'key') as $key) {
            $functions = PersonaFunctions::of($key);
            foreach ($functions as $function) {
                $assignment = new Assignment(Assignment::PERSON, (string) Str::uuid7(), Organization::id(), $function, [], ['organization' => Organization::id()], new DateTimeImmutable);
                $this->assertSame([], AssignmentRules::combinationProblems($assignment, array_values(array_diff($functions, [$function]))), $key.' '.$function);
            }
        }

        $admin = $this->persona('admin');
        AuditHoldArea::lock($admin);
        DB::table('access_assignments')->where('subject', $admin->id)->where('function_role', 'org_admin')->update(['state' => 'revoked', 'ended_at' => now()]);
        $this->assertFalse(AccountRights::has($this->persona('admin'), 'users.manage'), 'bleibt bis zum Zurücksetzen');
        TestMode::resetPersonas();
        $this->assertTrue(AccountRights::has($this->persona('admin'), 'users.manage'));

        TestMode::markInstance(false);
        $this->assertNotContains(true, AccountRights::map($this->persona('admin')));
    }

    /** Auflage 109: Testpersonen entziehen, sperren und bestätigen nichts bei echten Konten. */
    public function test_testpersonen_aendern_keine_zuweisungen_echter_konten(): void
    {
        $this->enable();
        $this->switchOn();
        $real = $this->account('administration.pupils');
        $id = DB::table('access_assignments')->where('subject', $real->id)->value('id');
        $this->login($this->tester());
        $this->post('/testmodus/person/'.$this->persona('admin')->id)->assertRedirect();
        session([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        foreach (["/verwaltung/rechte/zuweisungen/$id/entziehen" => [], "/verwaltung/rechte/zuweisungen/$id/sperren" => [], '/verwaltung/rechte/zuweisungen/konto/sperren' => ['konto' => $real->id], "/verwaltung/rechte/ueberpruefung/$id" => []] as $url => $data) {
            $this->post($url, $data)->assertSessionHasErrors(['schritt' => 'Testmodus: Testpersonen ändern nur Testpersonen.']);
        }
        $this->assertDatabaseHas('access_assignments', ['id' => $id, 'state' => 'active']);
        $own = DB::table('access_assignments')->where('subject', $this->persona('sekretariat')->id)->value('id');
        $this->post("/verwaltung/rechte/zuweisungen/$own/sperren")->assertSessionHasNoErrors();
    }
}
