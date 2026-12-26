<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\SendingMunicipality;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Erneute Bestätigung im Fenster über der Seite, damit Eingaben erhalten bleiben (#584, Auflagen 85, 1600, 1601). */
class StepUpWindowTest extends TestCase
{
    use RefreshDatabase;

    private const INERTIA = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'];

    private function stale(string $role): User
    {
        $user = $this->signIn($role);
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(11)->getTimestamp()]);

        return $user;
    }

    /** @return array<string, mixed> */
    private function input(): array
    {
        return ['name' => 'Testgemeinde F', 'domain' => 'schule-f.example', 'has_agreement' => false, 'archived' => false, 'sort_order' => 0];
    }

    public function test_formular_erhaelt_423_statt_weiterleitung_und_speichert_nichts(): void
    {
        foreach (['editor' => '/bestaetigen', 'admin' => '/bestaetigen'] as $role => $url) {
            $this->stale($role);
            $response = $this->post('/verwaltung/schulen', $this->input(), self::INERTIA)->assertStatus(423)
                ->assertHeaderMissing('X-Inertia')
                ->assertJsonPath('step_up', 'code')
                ->assertJsonPath('url', $url);
            $response->assertSessionMissing('url.intended');
            // die Antwort wiederholt keine Eingaben
            $this->assertStringNotContainsString('Testgemeinde F', (string) $response->getContent());
        }
        $this->assertSame(0, SendingMunicipality::query()->count());
    }

    public function test_nach_dem_code_im_fenster_laesst_sich_die_aktion_wiederholen(): void
    {
        $user = $this->stale('editor');
        $this->getJson('/bestaetigen/stand')->assertStatus(423)->assertJsonPath('step_up', 'code');

        $this->postJson('/bestaetigen', ['code' => 'falsch'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->post('/verwaltung/schulen', $this->input(), self::INERTIA)->assertStatus(423);

        $this->postJson('/bestaetigen', ['code' => Totp::code((string) $user->two_factor_secret)])->assertNoContent();
        $this->assertSame(1, DB::table('security_events')->where('action', 'mfa.step_up')->count());
        $this->assertSame(0, SendingMunicipality::query()->count(), 'nichts wird automatisch nachgeholt (AD8)');

        $this->getJson('/bestaetigen/stand')->assertNoContent();
        $this->post('/verwaltung/schulen', $this->input(), self::INERTIA)->assertRedirect();
        $this->assertSame(1, SendingMunicipality::query()->count());
    }

    public function test_seitenaufruf_und_gewoehnliches_formular_gehen_weiter_zur_eigenen_seite(): void
    {
        $this->stale('admin');
        $version = ['X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
        $this->get('/admin/entwickler/umgebung', self::INERTIA + $version)->assertRedirect(route('admin.step-up'));
        $this->post('/verwaltung/schulen', $this->input())->assertRedirect(route('admin.step-up'));
    }

    public function test_stand_und_neuer_tab_nur_angemeldet(): void
    {
        $this->getJson('/bestaetigen/stand')->assertUnauthorized();
        $this->get('/bestaetigen/fertig')->assertRedirect('/anmelden');

        // ohne EduKSX-Ident gibt es den neuen Tab nicht
        $this->stale('editor');
        $this->get('/bestaetigen/neuer-tab')->assertRedirect(route('step-up'));
        $this->get('/bestaetigen/fertig')->assertInertia(fn (AssertableInertia $page) => $page->component('bestaetigt')->where('confirmed', false));
    }
}
