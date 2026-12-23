<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Seite «Seite nicht gefunden» bei falscher Adresse (#308): freundlich, Status 404, API unverändert. */
final class NotFoundPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_unbekannte_adresse_zeigt_die_fehlerseite_mit_status_404(): void
    {
        $this->get('/gibt-es-nicht/auch/nicht')->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('fehler')
            ->where('status', 404)
            ->where('auth', null)
            ->where('footer.helpHref', '/hilfe'));
    }

    public function test_angemeldet_mit_anmeldestand(): void
    {
        $this->signIn('admin');

        $this->get('/verwaltung/gibt-es-nicht')->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('fehler')
            ->has('auth.user.name'));
    }

    public function test_abort_404_in_einer_route_zeigt_dieselbe_seite(): void
    {
        // /notfall antwortet allen ausser den Notfallkonten mit abort(404)
        $this->signIn('admin');
        $this->get('/notfall')->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('fehler'));
    }

    public function test_andere_methoden_bleiben_404(): void
    {
        $this->post('/gibt-es-nicht')->assertNotFound();
        $this->delete('/info/gibt-es-nicht')->assertNotFound();
    }

    public function test_bekannte_adresse_mit_falscher_methode_gibt_die_fehlerseite(): void
    {
        // /abmelden gibt es nur als POST: vorher 405, jetzt dieselbe Seite wie eine unbekannte Adresse
        $this->get('/abmelden')->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('fehler'));
    }

    public function test_inertia_besuch_erhaelt_die_seite_als_json(): void
    {
        $version = (string) app(HandleInertiaRequests::class)->version(request());
        $this->get('/gibt-es-nicht', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertNotFound()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'fehler');
    }

    public function test_formular_auf_fehlenden_datensatz_bleibt_ohne_fehlerseite(): void
    {
        $this->signIn('admin');

        $response = $this->post('/verwaltung/kinder/999999/unterschrift/formular/zurueckziehen')->assertNotFound();
        $this->assertNull($response->headers->get('X-Inertia'));
        $this->assertStringNotContainsString('fehler', (string) $response->getContent());
    }

    public function test_scanner_pfade_ohne_sitzung_und_ohne_seite(): void
    {
        foreach (['/wp-login.php', '/.env', '/.git/config', '/build/assets/fehlt.js'] as $path) {
            $response = $this->get($path)->assertNotFound();
            $response->assertCookieMissing((string) config('session.cookie'));
            $this->assertStringNotContainsString('data-page', (string) $response->getContent(), $path);
        }
    }

    public function test_unbekannte_domain_eines_mandanten_bleibt_schlicht(): void
    {
        config(['registry.tenants' => ['schule-a.example' => '01937a00-0000-7000-8000-0000000000aa']]);

        $response = $this->get('http://fremd.example/gibt-es-nicht')->assertNotFound();
        $response->assertCookieMissing((string) config('session.cookie'));
        $this->assertStringNotContainsString('data-page', (string) $response->getContent());
        $this->assertStringNotContainsString('schule-a', (string) $response->getContent());
        Organization::set(null);
    }

    public function test_api_und_json_bleiben_problem_json(): void
    {
        $this->get('/api/v1/gibt-es-nicht')->assertNotFound()
            ->assertHeader('Content-Type', 'application/problem+json');
        $this->getJson('/gibt-es-nicht')->assertNotFound()
            ->assertHeaderMissing('X-Inertia')
            ->assertHeader('Content-Type', 'application/json');
    }
}
