<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\Organization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

/**
 * Mandantentest (KONZEPT-MANDANTEN, #123, Auflage 309, DB B1): zwei Schulen auf zwei Domains, keine Zeile der
 * anderen Schule sichtbar; Konten je Schule; Jobs mit Mandant.
 */
final class TenantTest extends TestCase
{
    use RefreshDatabase;

    private const A = '01937a00-0000-7000-8000-0000000000aa';

    private const B = '01937a00-0000-7000-8000-0000000000bb';

    protected function setUp(): void
    {
        parent::setUp();
        config(['registry.tenants' => ['schule-a.example' => self::A, 'schule-b.example' => self::B]]);
    }

    protected function tearDown(): void
    {
        Organization::set(null);
        parent::tearDown();
    }

    public function test_ohne_zuordnung_gilt_die_organisation_der_instanz(): void
    {
        config(['registry.tenants' => []]);

        $this->assertSame(Organization::instanceId(), Organization::forHost('irgendwo.example'));
        $this->get('/anmelden')->assertOk();
    }

    public function test_unbekannte_domain_wird_abgewiesen(): void
    {
        $this->get('http://fremd.example/anmelden')->assertNotFound();
        $this->get('http://schule-a.example/anmelden')->assertOk();
    }

    public function test_jede_schule_sieht_nur_ihre_einschulungen(): void
    {
        Organization::run(self::A, fn () => TransitionRound::factory()->create(['school_year_start' => 2027]));
        $roundB = Organization::run(self::B, fn () => TransitionRound::factory()->create(['school_year_start' => 2028]));
        $userA = $this->signInAt(self::A, 'editor');

        $this->get('http://schule-a.example/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/index')
            ->has('rounds', 1)
            ->where('rounds.0.school_year', "SJ\u{00A0}27/28"));
        $this->get('http://schule-a.example/verwaltung/einschulungen/'.$roundB->id)->assertNotFound();
        $this->assertSame(self::A, $userA->organization_id);
    }

    public function test_konto_der_einen_schule_gilt_auf_der_domain_der_anderen_nicht(): void
    {
        $userA = Organization::run(self::A, fn () => User::factory()->role('editor')->withTwoFactor()->create());
        // Sitzung wie nach der Anmeldung (ohne actingAs, damit das Konto über den Mandanten geladen wird)
        $session = [auth()->guard('web')->getName() => $userA->id, TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()];

        $this->withSession($session)->get('http://schule-a.example/verwaltung/einschulungen')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withSession($session)->get('http://schule-b.example/verwaltung/einschulungen')->assertRedirect('/anmelden');
    }

    public function test_dieselbe_adresse_hat_je_schule_ein_eigenes_konto(): void
    {
        $a = Organization::run(self::A, fn () => User::factory()->role('editor')->create(['email' => 'person@schule.example', 'password' => Hash::make('Passwort-A-123456')]));
        $b = Organization::run(self::B, fn () => User::factory()->role('editor')->create(['email' => 'person@schule.example', 'password' => Hash::make('Passwort-B-123456')]));
        $this->assertNotSame($a->organization_id, $b->organization_id);

        // Anmeldung auf B findet nur das Konto von B
        $this->post('http://schule-b.example/anmelden', ['email' => 'person@schule.example', 'password' => 'Passwort-A-123456'])
            ->assertSessionHasErrors('email');
        $this->post('http://schule-b.example/anmelden', ['email' => 'person@schule.example', 'password' => 'Passwort-B-123456'])
            ->assertSessionHas(TwoFactor::SESSION_PENDING_ID, $b->id);

        // innerhalb einer Schule bleibt die Adresse eindeutig
        $this->expectException(QueryException::class);
        Organization::run(self::A, fn () => User::factory()->create(['email' => 'person@schule.example']));
    }

    public function test_job_laeuft_im_mandanten_der_anfrage(): void
    {
        TenantProbeJob::$seen = null;

        Organization::run(self::B, fn () => app(Dispatcher::class)->dispatch(new TenantProbeJob));

        $this->assertSame(self::B, TenantProbeJob::$seen);
        $this->assertNull(Organization::current());
    }

    public function test_job_mit_ausnahme_stellt_den_mandanten_wieder_her(): void
    {
        try {
            Organization::run(self::B, fn () => app(Dispatcher::class)->dispatch(new TenantFailingJob));
            $this->fail('Ausnahme erwartet');
        } catch (RuntimeException $e) {
            $this->assertSame('Abbruch im Job', $e->getMessage());
        }

        $this->assertNull(Organization::current());
        $this->assertStringNotContainsString('schule-b.example', url('/'));
    }

    public function test_zeitplan_laeuft_fuer_jede_schule(): void
    {
        $seen = [];
        Organization::eachTenant(function () use (&$seen): void {
            $seen[] = Organization::id();
        });

        $this->assertSame([self::A, self::B], $seen);
    }

    public function test_zeitplan_meldet_fehlercodes_der_schulen_am_schluss(): void
    {
        $seen = [];
        $failing = self::A;
        Artisan::command('test:mandant-fehler', function () use (&$seen, $failing): int {
            $seen[] = Organization::id();

            return Organization::id() === $failing ? 1 : 0;
        });

        // ohne Meldung wie bisher (andere Befehle)
        Organization::callForEachTenant('test:mandant-fehler');
        $this->assertSame([self::A, self::B], $seen);

        $seen = [];
        try {
            Organization::callForEachTenant('test:mandant-fehler', true);
            $this->fail('Ausnahme erwartet');
        } catch (RuntimeException $e) {
            $this->assertSame('test:mandant-fehler: 1 von 2 Schulen mit Fehlercode.', $e->getMessage());
        }
        // alle Schulen gelaufen, Meldung ohne Mandanten
        $this->assertSame([self::A, self::B], $seen);
        $this->assertNull(Organization::current());
    }

    public function test_ohne_mandant_kein_stiller_rueckfall_auf_fremde_instanz(): void
    {
        $this->expectException(RuntimeException::class);
        Organization::id();
    }

    public function test_mehrere_schulen_in_einer_datenbank_nur_ausserhalb_der_produktion(): void
    {
        $this->app['env'] = 'staging';
        Organization::assertValidConfiguration();

        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        Organization::assertValidConfiguration();
    }

    public function test_sitzungs_cookie_nur_fuer_die_eigene_domain(): void
    {
        config(['session.domain' => 'example.ch']);

        $this->expectException(RuntimeException::class);
        Organization::assertValidConfiguration();
    }

    public function test_zuordnung_verlangt_uuid(): void
    {
        config(['registry.tenants' => ['schule-a.example' => 'musterhausen']]);

        $this->expectException(RuntimeException::class);
        Organization::assertValidConfiguration();
    }

    private function signInAt(string $organizationId, string $role): User
    {
        $user = Organization::run($organizationId, fn () => User::factory()->role($role)->withTwoFactor()->create());
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        return $user;
    }
}

/** Hält fest, in welchem Mandanten ein Job läuft (nur für TenantTest). */
final class TenantProbeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public static ?string $seen = null;

    public function handle(): void
    {
        self::$seen = Organization::id();
    }
}

/** Bricht ab, um die Wiederherstellung des Mandanten nach einer Ausnahme zu prüfen (nur für TenantTest). */
final class TenantFailingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(): void
    {
        throw new RuntimeException('Abbruch im Job');
    }
}
