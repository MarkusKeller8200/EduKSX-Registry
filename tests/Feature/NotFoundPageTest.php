<?php

namespace Tests\Feature;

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
        // /sitemap.xml antwortet ausserhalb der Produktion mit abort(404)
        $this->get('/sitemap.xml')->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('fehler'));
    }

    public function test_andere_methoden_bleiben_404(): void
    {
        $this->post('/gibt-es-nicht')->assertNotFound();
        $this->delete('/info/gibt-es-nicht')->assertNotFound();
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
