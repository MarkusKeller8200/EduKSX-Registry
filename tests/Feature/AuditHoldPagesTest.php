<?php

namespace Tests\Feature;

use App\Access\AuditHoldArea;
use App\Auth\TwoFactor;
use App\Demo\DemoMode;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\LastOrgAdminSuspended;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Halt im Sicherheitsprotokoll bedienen (#415, KONZEPT-ADMIN AD30) mit den Seiten des Core: vier erfundene Konten,
 * Zuweisungen mit zweiter Person, Halt setzen, Löschlauf, Halt aufheben.
 */
final class AuditHoldPagesTest extends TestCase
{
    use RefreshDatabase;

    private const HOLDS = '/verwaltung/rechte/protokoll/halt';

    private const AUTHORITY = '/verwaltung/rechte/schulpraesidium';

    private const ASSIGNMENTS = '/verwaltung/rechte/zuweisungen';

    private User $admin;

    private User $president;

    private User $privacy;

    private User $security;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->admin, $this->president, $this->privacy, $this->security] = User::factory()->count(4)->role('reader')->withTwoFactor()->create()->all();
    }

    private function as(User $user, ?int $confirmed = null): self
    {
        $this->flushSession();

        return $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => $confirmed ?? now()->getTimestamp()]);
    }

    /** @param array<string, string> $overrides */
    private function assign(User $by, User $to, string $role, array $overrides = []): string
    {
        $this->as($by)->post(self::ASSIGNMENTS, $overrides + [
            'konto' => $to->id, 'rolle' => $role, 'bereich_typ' => 'organization', 'gueltig_ab' => now('UTC')->toDateString(),
        ])->assertRedirect();

        return (string) DB::table('access_assignments')->where('subject', $to->id)->where('function_role', $role)->value('id');
    }

    /** Einrichtung wie in DEPLOY.md: Befehl für die erste Person, alles Weitere auf den Seiten. */
    private function setUpRoles(): void
    {
        $this->assertSame(0, Artisan::call('registry:halt-einrichten', ['kennung' => $this->admin->id, '--auftrag' => 'SP-2026-1', '--kuerzel' => 'ab1']));
        $this->assign($this->admin, $this->president, 'board.president');
        foreach ([[$this->privacy, 'governance.data_protection_officer'], [$this->security, 'governance.security_officer']] as [$user, $role]) {
            $id = $this->assign($this->admin, $user, $role);
            $this->assertSame(Assignments::REQUESTED, Assignments::state($id));
            // niemand genehmigt den eigenen Antrag
            $this->as($this->admin)->post(self::ASSIGNMENTS."/$id/genehmigen", $this->entryState($id))->assertSessionHasErrors('schritt');
            // den Schritt des Core lässt AuditHoldPages nicht zu: Neu vergeben geht nur über das Formular
            $this->as($this->president)->post(self::ASSIGNMENTS."/$id/neu-vergeben")->assertSessionHasErrors('schritt');
            $this->assertSame(Assignments::REQUESTED, Assignments::state($id));
            $this->as($this->president)->post(self::ASSIGNMENTS."/$id/genehmigen", $this->entryState($id))->assertSessionHasNoErrors();
            $this->assertSame(Assignments::ACTIVE, Assignments::state($id));
        }
    }

    /** @return array<string, string> */
    private function hold(User $target): array
    {
        return ['schritt' => 'setzen', 'geschaeftsnummer' => 'ISV-2026-1', 'anlass' => 'incident', 'konto' => $target->id,
            'ueberpruefung' => now()->addMonths(3)->toDateString()];
    }

    private function request(User $by, array $data): string
    {
        $this->as($by)->post(self::HOLDS, $data)->assertRedirect(self::HOLDS)->assertSessionHasNoErrors();

        return (string) DB::table('security_hold_requests')->where('state', 'open')->value('id');
    }

    public function test_halt_setzen_loeschlauf_und_aufheben(): void
    {
        $this->setUpRoles();
        $suspect = User::factory()->role('editor')->create();
        $other = User::factory()->role('editor')->create();
        $this->travel(-400)->days();
        foreach ([$suspect, $other] as $user) {
            SecurityLog::record('login.failed', Organization::id(), ['count' => 1], null, new Actor('user', $user->id));
        }
        $this->travelBack();
        $entry = fn (User $user) => DB::table('security_events')->where('action', 'login.failed')->where('actor_id', $user->id)->exists();

        $request = $this->request($this->privacy, $this->hold($suspect));
        // ohne zweite Person gibt es keinen Halt
        $this->as($this->privacy)->post(self::HOLDS."/$request/bestaetigen")->assertSessionHasErrors('schritt');
        $this->assertSame(0, DB::table('security_holds')->count());
        $this->as($this->security)->get(self::HOLDS)->assertOk()->assertSee('ISV-2026-1');
        $this->as($this->security)->post(self::HOLDS."/$request/bestaetigen")->assertSessionHasNoErrors();

        $this->assertSame(0, Artisan::call('eduksx:sicherheitsprotokoll', ['--prune' => true]));
        $this->assertTrue($entry($suspect), 'unter dem Halt bleibt der Eintrag stehen');
        $this->assertFalse($entry($other), 'ohne Halt leert der Löschlauf den Eintrag');

        $hold = (string) DB::table('security_holds')->value('id');
        $release = $this->request($this->security, ['schritt' => 'aufheben', 'halt' => $hold]);
        $this->assertTrue($entry($suspect));
        $this->as($this->privacy)->post(self::HOLDS."/$release/bestaetigen")->assertSessionHasNoErrors();
        $this->assertSame(0, Artisan::call('eduksx:sicherheitsprotokoll', ['--prune' => true]));
        $this->assertFalse($entry($suspect), 'nach dem Aufheben holt der nächste Löschlauf das Leeren nach');
        $this->assertSame(0, Artisan::call('eduksx:sicherheitsprotokoll'), 'die Kette bleibt gültig');
    }

    public function test_nur_mit_zuweisung(): void
    {
        $this->setUpRoles();
        $this->as($this->admin)->get(self::HOLDS)->assertForbidden();
        $this->as($this->privacy)->get(self::ASSIGNMENTS)->assertOk()->assertDontSee('name="rolle"', false);
        foreach (['admin', 'school_head', 'secretariat'] as $role) {
            $user = User::factory()->role($role)->withTwoFactor()->create();
            $this->as($user)->get(self::HOLDS)->assertForbidden();
            $this->as($user)->post(self::HOLDS, $this->hold($this->admin))->assertForbidden();
            $this->as($user)->get(self::ASSIGNMENTS)->assertForbidden();
        }
        $this->assertSame(0, DB::table('security_hold_requests')->count());
    }

    public function test_gast_und_primar_konto_kommen_nicht_hinein(): void
    {
        $this->get(self::HOLDS)->assertRedirect('/anmelden');
        $municipality = SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen']);
        $office = User::factory()->withTwoFactor()->make(['email' => 'p.meier@beispielhausen.example', 'role' => 'primary_office']);
        $office->forceFill(['sending_municipality_id' => $municipality->id])->save();
        $this->as($office)->get(self::HOLDS)->assertForbidden();

        $this->setUpRoles();
        $this->assertSame('', $this->assign($this->admin, $office, 'governance.security_officer'));
    }

    public function test_frischer_zweiter_faktor(): void
    {
        $this->setUpRoles();
        $stale = now()->subMinutes(11)->getTimestamp();
        $this->as($this->privacy, $stale)->get(self::HOLDS)->assertRedirect('/bestaetigen');
        $this->as($this->privacy, $stale)->post(self::HOLDS, $this->hold($this->admin))->assertRedirect('/bestaetigen');
        $this->assertSame(0, DB::table('security_hold_requests')->count());
        $this->assertTrue(DB::table('security_events')->where('action', 'access.audit.hold_requested')->where('result', 'failed')->exists());
        $this->as($this->admin, $stale)->post(self::ASSIGNMENTS, ['konto' => $this->security->id])->assertRedirect('/bestaetigen');
    }

    public function test_nur_vorgesehene_rollen_konten_und_bereiche(): void
    {
        $this->setUpRoles();
        $this->as($this->admin)->get(self::ASSIGNMENTS)->assertOk()
            ->assertSee('<option value="governance.security_officer"', false)
            ->assertDontSee('<option value="ict.system_admin"', false)
            ->assertDontSee('<option value="site"', false);
        $target = User::factory()->role('reader')->create();
        $this->assertSame('', $this->assign($this->admin, $target, 'ict.system_admin'));
        $this->assertSame('', $this->assign($this->admin, $target, 'org_admin', ['bereich_typ' => 'site', 'bereich_wert' => 'a']));
        $target->forceFill(['disabled_at' => now()])->save();
        $this->assertSame('', $this->assign($this->admin, $target, 'org_admin'));
    }

    public function test_uebrige_seiten_der_rechteverwaltung_bleiben_zu(): void
    {
        $this->setUpRoles();
        $open = ['holds', 'holds.store', 'hold.decide', 'assignments', 'assignments.store', 'assignments.account', 'assignments.lock',
            'assignment.step', 'reviews', 'review.confirm', 'authority', 'authority.confirm', 'authority.unlock'];
        $closed = 0;
        /** @var Route $route */
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'eduksx.access.') || in_array(substr($name, 14), $open, true)) {
                continue;
            }
            $uri = str_replace(['{id}', '{key}', '{step}'], ['01937a00-0000-7000-8000-000000000002', 'org.a.b', 'x'], $route->uri());
            foreach ([$this->admin, $this->privacy] as $user) {
                $this->as($user)->call($route->methods()[0], '/'.$uri)->assertNotFound();
            }
            $closed++;
        }
        $this->assertGreaterThan(10, $closed);
    }

    public function test_menue_und_bestehende_rechte(): void
    {
        $can = fn (User $user): array => (array) $this->as($user)->get('/sitemap')->assertOk()->inertiaProps('auth.can');
        $before = $can($this->privacy);
        $this->assertFalse($before['audit_holds.open']);
        $this->setUpRoles();
        $after = $can($this->privacy);
        $this->assertTrue($after['audit_holds.open']);
        $own = array_flip(['audit_holds.open', 'access_assignments.open', 'access_reviews.open', 'access_authority.open']);
        $this->assertSame(array_diff_key($before, $own), array_diff_key($after, $own), 'Zuweisungen ändern die Rechte der Registry nicht');
        $this->assertFalse($can($this->admin)['audit_holds.open']);
        $this->assertTrue($can($this->admin)['access_reviews.open']);
        $this->assertFalse($can($this->admin)['access_authority.open']);
        $this->assertTrue($can($this->president)['access_authority.open']);

        // aus dem Menü: voller Seitenaufruf statt Inertia
        $this->as($this->privacy)->get(self::HOLDS, ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location');
    }

    public function test_produktion_verlangt_die_bestaetigung(): void
    {
        $this->setUpRoles();
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->as($this->privacy)->get(self::HOLDS)->assertNotFound();
        $this->as($this->privacy)->get('/verwaltung/einschulungen')->assertOk();
        config(['eduksx.access_state.local_production' => true]);
        $this->as($this->privacy)->get(self::HOLDS)->assertOk();
    }

    public function test_konto_mit_zuweisung_ist_geschuetzt(): void
    {
        $this->setUpRoles();
        $secret = $this->privacy->fresh()?->two_factor_secret;
        $manager = User::factory()->role('admin')->withTwoFactor()->create();
        $this->as($manager)->post("/admin/benutzer/{$this->privacy->id}/zwei-faktor-zuruecksetzen", ['check' => 'in_person']);
        $this->as($manager)->put("/admin/benutzer/{$this->privacy->id}", ['name' => 'Test', 'email' => 'neu@schule.example']);
        $account = $this->privacy->fresh();
        $this->assertSame($secret, $account?->two_factor_secret);
        $this->assertSame($this->privacy->email, $account?->email);
        $this->assertFalse(User::factory()->role('reader')->create()->isProtectedAccount());
    }

    public function test_gesperrtes_konto_verliert_die_wirkung_bis_zur_freigabe(): void
    {
        $this->setUpRoles();
        $request = $this->request($this->privacy, $this->hold(User::factory()->role('editor')->create()));
        $this->privacy->forceFill(['disabled_at' => now()])->save();
        // der offene Antrag einer gesperrten Person lässt sich nicht bestätigen
        $this->as($this->security)->post(self::HOLDS."/$request/bestaetigen")->assertSessionHasErrors('schritt');
        $this->assertSame(0, DB::table('security_holds')->count());

        // solange das Konto in der Registry gesperrt ist, lässt sich auch die Kontosperre nicht aufheben
        $this->as($this->admin)->post(self::ASSIGNMENTS.'/konto/entsperren', ['konto' => $this->privacy->id])->assertSessionHasErrors('schritt');

        $this->privacy->forceFill(['disabled_at' => null])->save();
        $this->as($this->privacy)->get(self::HOLDS)->assertForbidden();
        $this->as($this->admin)->post(self::ASSIGNMENTS.'/konto/entsperren', ['konto' => $this->privacy->id])->assertSessionHasNoErrors();
        $this->as($this->privacy)->get(self::HOLDS)->assertOk();
    }

    public function test_letztes_org_admin_gesperrt_wird_gemeldet(): void
    {
        Event::fake([LastOrgAdminSuspended::class]);
        $this->setUpRoles();
        $this->privacy->forceFill(['disabled_at' => now()])->save();
        Event::assertNotDispatched(LastOrgAdminSuspended::class);
        $this->admin->forceFill(['disabled_at' => now()])->save();
        Event::assertDispatchedTimes(LastOrgAdminSuspended::class, 1);
        $this->assertSame(1, DB::table('security_events')->where('action', 'access.assignment.last_admin_suspended')->count());

        // entsperren kann danach die Informationssicherheit (DEPLOY.md)
        $this->admin->forceFill(['disabled_at' => null])->save();
        $this->as($this->security)->post(self::ASSIGNMENTS.'/konto', ['konto' => $this->admin->id])->assertOk()->assertSee('konto/entsperren', false);
        $this->as($this->security)->post(self::ASSIGNMENTS.'/konto/entsperren', ['konto' => $this->admin->id])->assertSessionHasNoErrors();
        $this->as($this->admin)->get(self::ASSIGNMENTS)->assertOk();
    }

    /** Seite «Schulpräsidium» (#1048): entscheidet, wenn sonst niemand kann. */
    public function test_schulpraesidium_bestaetigt_den_halt_ohne_weitere_berechtigte(): void
    {
        $this->setUpRoles();
        foreach ([$this->admin, $this->privacy, $this->security] as $user) {
            $this->as($user)->get(self::AUTHORITY)->assertForbidden();
        }
        $suspect = User::factory()->role('editor')->create();
        SecurityLog::record('login.failed', Organization::id(), ['count' => 1], null, new Actor('user', $suspect->id));
        $request = $this->request($this->privacy, $this->hold($suspect));
        $this->as($this->president)->get(self::AUTHORITY)->assertOk()->assertSee('Organisations-Admin entsperren');
        // solange die Informationssicherheit bestätigen kann, entscheidet sie
        $this->as($this->president)->post(self::AUTHORITY."/halt/$request")->assertSessionHasErrors('schritt');
        $this->assertSame(0, DB::table('security_holds')->count());

        // an der Schule hat sonst niemand das Recht (ein frischer Entzug sperrt diesen Weg im Core 30 Tage)
        DB::table('access_assignments')->where('subject', $this->security->id)->delete();
        // auch eine eben erst freigegebene Fassung der Rechte sperrt ihn so lange
        DB::table('access_manifest_releases')->update(['created_at' => now()->subDays(40)]);
        DB::table('access_manifest_releases')->whereNotNull('decided_at')->update(['decided_at' => now()->subDays(40)]);
        DB::table('processing_restriction_watch')->delete();
        $stale = now()->subMinutes(11)->getTimestamp();
        $this->as($this->president, $stale)->post(self::AUTHORITY."/halt/$request")->assertRedirect('/bestaetigen');
        $this->as($this->president)->get(self::AUTHORITY)->assertOk()->assertSee($request)->assertDontSee('ISV-2026-1');
        $this->as($this->president)->post(self::AUTHORITY."/halt/$request")->assertSessionHasNoErrors()->assertRedirect(self::AUTHORITY);
        $this->assertSame(1, DB::table('security_holds')->count());
        // die eingeschränkte Bearbeitung führt die Registry selbst
        $this->as($this->president)->post(self::AUTHORITY."/einschraenkung/$request")->assertNotFound();
    }

    public function test_schulpraesidium_entsperrt_nur_den_letzten_organisations_admin(): void
    {
        $this->setUpRoles();
        $unlock = function (string $account): string {
            $response = $this->as($this->president)->post(self::AUTHORITY.'/entsperren', ['konto' => $account]);
            $response->assertRedirect(self::AUTHORITY)->assertSessionHasNoErrors();

            return (string) session('status');
        };
        $locked = fn (User $user): bool => AccessState::isBlocked(Organization::id(), AccessState::ACCOUNT, $user->id);
        $this->admin->forceFill(['disabled_at' => now()])->save();
        $this->assertTrue($locked($this->admin));

        // in der Registry noch gesperrt: Die Antwort verrät es nicht, die Kontosperre bleibt
        $answer = $unlock($this->admin->id);
        $this->assertTrue($locked($this->admin));
        $this->assertSame($answer, $unlock('01937a00-0000-7000-8000-000000000099'));
        $this->assertSame(2, DB::table('security_events')->where('action', 'access.authority.unlock_refused')->where('result', 'denied')->count());
        // eine Kennung in falscher Form: für jedes Konto dieselbe Meldung, ob aktiv, gesperrt oder unbekannt
        foreach (['a b', strtoupper($this->admin->id), strtoupper($this->security->id), '01937A00-0000-7000-8000-00000000009F'] as $wrong) {
            $this->as($this->president)->post(self::AUTHORITY.'/entsperren', ['konto' => $wrong])->assertSessionHasErrors('konto');
        }

        $this->admin->forceFill(['disabled_at' => null])->save();
        $stale = now()->subMinutes(11)->getTimestamp();
        $this->as($this->president, $stale)->post(self::AUTHORITY.'/entsperren', ['konto' => $this->admin->id])->assertRedirect('/bestaetigen');
        $this->assertTrue($locked($this->admin));
        $this->assertSame($answer, $unlock($this->admin->id));
        $this->assertFalse($locked($this->admin));
        $this->as($this->admin)->get(self::ASSIGNMENTS)->assertOk();

        // ein anderes Konto öffnet dieser Weg nie
        $this->privacy->forceFill(['disabled_at' => now()])->save();
        $this->privacy->forceFill(['disabled_at' => null])->save();
        $this->assertSame($answer, $unlock($this->privacy->id));
        $this->assertTrue($locked($this->privacy));
    }

    public function test_wechsel_der_zuordnung_wird_taeglich_festgehalten(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn (ScheduledEvent $e): bool => $e->description === 'registry-authority-watch');
        $this->assertNotNull($event);
        $this->assertSame('42 5 * * *', $event->expression);
        $event->run($this->app);
        $this->assertSame(1, DB::table('processing_restriction_watch')->count());
    }

    public function test_befehl_setzt_konto_mit_zuweisung_nur_mit_auftrag_zurueck(): void
    {
        $this->setUpRoles();
        $this->privacy->forceFill(['email' => 'datenschutz@example.org'])->save();
        $password = $this->privacy->password;
        $options = ['email' => 'datenschutz@example.org', '--zuruecksetzen' => true];
        $this->assertSame(1, Artisan::call('registry:konto-anlegen', $options));
        $this->assertSame($password, $this->privacy->refresh()->password);
        $this->assertSame(0, Artisan::call('registry:konto-anlegen', $options + ['--auftrag' => 'SP-2026-7']), Artisan::output());
        $this->assertNotSame($password, $this->privacy->refresh()->password);
        $this->assertStringContainsString('SP-2026-7', (string) DB::table('security_events')->where('action', 'password.reset')->value('reason'));
    }

    public function test_antrag_fuer_inzwischen_gesperrtes_konto(): void
    {
        $this->setUpRoles();
        $target = User::factory()->role('reader')->create();
        $id = $this->assign($this->admin, $target, 'governance.security_officer');
        $target->forceFill(['disabled_at' => now()])->save();
        $this->as($this->president)->post(self::ASSIGNMENTS."/$id/genehmigen", $this->entryState($id))->assertSessionHasErrors('schritt');
        $this->assertSame(Assignments::REQUESTED, Assignments::state($id));
    }

    public function test_kennung_suchen(): void
    {
        $this->setUpRoles();
        $target = User::factory()->role('editor')->create(['email' => 'a.muster@schule.example']);
        $path = '/verwaltung/halt/kennung';
        $this->as($this->privacy)->post($path, ['email' => 'A.Muster@schule.example'])->assertRedirect(self::HOLDS)->assertSessionHas('kennung', $target->id);
        $this->as($this->privacy)->post($path, ['email' => 'niemand@schule.example'])->assertSessionHasErrors('email');
        foreach ([$this->president, User::factory()->role('admin')->withTwoFactor()->create()] as $user) {
            $this->as($user)->post($path, ['email' => 'a.muster@schule.example'])->assertForbidden();
        }
        $log = DB::table('security_events')->where('action', 'audit_hold.account_reference_viewed')->get();
        $this->assertCount(2, $log);
        $this->assertStringNotContainsString('schule.example', (string) json_encode($log));
    }

    public function test_einrichtung_prueft_das_konto(): void
    {
        $this->assertSame(1, Artisan::call('registry:halt-einrichten', ['kennung' => '01937a00-0000-7000-8000-000000000099', '--auftrag' => 'SP-2026-1', '--kuerzel' => 'ab1']));
        $this->assertSame(0, DB::table('access_assignments')->count());
        $this->setUpRoles();
        $this->assertSame(0, Artisan::call('eduksx:zuweisungen-pruefen'), Artisan::output());
    }

    public function test_demo_ohne_seiten(): void
    {
        $this->setUpRoles();
        DemoMode::applyConfig();
        $this->as($this->privacy)->get(self::HOLDS)->assertNotFound();
        $this->assertFalse(AuditHoldArea::links($this->privacy)['audit_holds.open']);
    }
}
