<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** «Keine Berechtigung» und «Zu viele Anfragen» auf Deutsch, Grenze je Aktion (Schlusstest). */
final class DeniedPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_ohne_recht_erscheint_die_seite_mit_status_403(): void
    {
        $this->signIn('reader');
        $this->get('/verwaltung/schulen')->assertForbidden()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('fehler')->where('status', 403)->where('retry_after', null));
        $this->getJson('/verwaltung/schulen')->assertForbidden()->assertHeaderMissing('X-Inertia');
    }

    public function test_formular_behaelt_die_schlichte_antwort_fuer_das_fenster(): void
    {
        $version = (string) app(HandleInertiaRequests::class)->version(request());
        $this->signIn('reader');
        $this->post('/verwaltung/schulen', [], ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])
            ->assertForbidden()->assertHeaderMissing('X-Inertia');
    }

    public function test_grenze_zaehlt_je_aktion_und_nennt_die_wartezeit(): void
    {
        foreach (['eins', 'zwei'] as $name) {
            Route::middleware(['web', 'throttle:2,1'])->get('/test-grenze-'.$name, fn (): string => 'ok')->name('test.grenze.'.$name);
        }
        Route::getRoutes()->refreshNameLookups();
        $this->signIn('admin');
        $this->get('/test-grenze-eins')->assertOk();
        $this->get('/test-grenze-eins')->assertOk();
        $this->get('/test-grenze-eins')->assertStatus(429)->assertHeader('Retry-After')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('fehler')->where('status', 429)->where('retry_after', fn (int $seconds): bool => $seconds > 0 && $seconds <= 60));
        // eine andere Aktion derselben Person ist davon nicht betroffen
        $this->get('/test-grenze-zwei')->assertOk();
    }
}
