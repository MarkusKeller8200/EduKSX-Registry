<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\RegistrySettings;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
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

    /** Gemeinde ändern (#590): Name, Telefon und Anschrift ohne Code; was Konten und Mails steuert, nur frisch (Auflage 423). */
    public function test_gemeinde_verlangt_den_code_nur_fuer_heikle_angaben(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Testgemeinde G', 'domain' => 'schule-g.example', 'contact_email' => 'info@schule-g.example',
            'teacher_email_domains' => 'schule-g.example,schulhaus.example', 'school_head_emails' => 'a@schule-g.example,b@schule-g.example']);
        // mit «Weitere Angaben» (#581), sonst wird die Plattform-ID weder geprüft noch gespeichert
        app(Settings::class)->set([RegistrySettings::MUNICIPALITY_DETAILS => true]);
        $this->stale('editor');
        $url = '/verwaltung/schulen/'.$municipality->id;
        $base = fn (): array => [
            'name' => 'Testgemeinde G', 'domain' => 'Schule-G.example ', 'contact_email' => 'info@schule-g.example', 'teacher_email_domains' => 'schule-g.example, schulhaus.example', 'school_head_emails' => 'a@schule-g.example, b@schule-g.example',
            'platform_id' => $municipality->refresh()->platform_id, 'has_agreement' => false, 'archived' => false, 'sort_order' => 0, 'lock_version' => $municipality->lock_version,
        ];

        $this->put($url, ['name' => 'Testgemeinde H', 'contact_phone' => '044 000 00 00', 'postal_locality' => '8888 Musterhausen', 'has_agreement' => true, 'agreement_signed_on' => today()->toDateString(), 'sort_order' => 5] + $base(), self::INERTIA)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Testgemeinde H', $municipality->refresh()->name);

        foreach ([
            ['domain' => 'andere.example'], ['domain' => ''], ['contact_email' => 'neu@andere.example'], ['teacher_email_domains' => 'andere.example'],
            ['school_head_emails' => 'leitung@andere.example'], ['platform_id' => '019a0000-0000-7000-8000-00000000000c'], ['archived' => true],
        ] as $change) {
            // zusammen mit einer harmlosen Änderung: nichts davon wird gespeichert
            $this->put($url, $change + ['name' => 'Umgehung'] + $base(), self::INERTIA)->assertStatus(423)->assertJsonPath('step_up', 'code');
        }
        $municipality->refresh();
        $this->assertSame(['Testgemeinde H', 'schule-g.example', null], [$municipality->name, $municipality->domain, $municipality->archived_at]);

        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->put($url, ['domain' => 'andere.example'] + $base(), self::INERTIA)->assertRedirect();
        $this->assertSame('andere.example', $municipality->refresh()->domain);

        // Wiederherstellen einer archivierten Gemeinde ebenfalls nur frisch
        $municipality->forceFill(['archived_at' => now()])->save();
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(11)->getTimestamp()]);
        $this->put($url, ['domain' => 'andere.example', 'archived' => false] + $base(), self::INERTIA)->assertStatus(423);
    }

    /** Welche Aktion welche Frist hat (AD8, #590): Eine Änderung braucht einen Entscheid. */
    public function test_nur_die_entschiedenen_aktionen_gelten_60_minuten(): void
    {
        $extended = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => in_array('two-factor.fresh:extended', $route->gatherMiddleware(), true))
            ->map(fn ($route): string => (string) $route->getName())->sort()->values()->all();

        $this->assertSame([
            'admin.benutzer.parents.index', 'admin.benutzer.parents.search', 'admin.benutzer.teachers.revoke', 'admin.benutzer.teachers.unlock', // #1051, Auflage 2650
            'admin.mail.signatur.update', 'admin.mail.vorlage.update', 'primar.gemeinde.signature', 'primar.gemeinde.talk_waiver', 'verwaltung.kinder.appeal', 'verwaltung.kinder.board', 'verwaltung.kinder.board.letter', 'verwaltung.kinder.board.letter-preview',
            'verwaltung.kinder.hearing', 'verwaltung.kinder.hearing.destroy', 'verwaltung.kinder.hearing.held', 'verwaltung.kinder.hearing.invite', 'verwaltung.kinder.hearing.letter',
            'verwaltung.parent_accesses.deny', 'verwaltung.parent_accesses.revoke', 'verwaltung.parent_accesses.unlock', 'verwaltung.zugaenge.revoke', 'verwaltung.zugaenge.unlock',
        ], $extended);
        $this->assertSame([10, 60], [TwoFactor::minutes(), TwoFactor::minutes(extended: true)]);
    }

    public function test_mail_vorlage_nach_30_minuten_ohne_code_absender_nicht(): void
    {
        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(30)->getTimestamp()]);

        $this->get('/admin/mail/vorlagen')->assertInertia(fn (AssertableInertia $page) => $page->where('step_up_fresh', true));
        $this->get('/admin/mail/verbindungen')->assertInertia(fn (AssertableInertia $page) => $page->where('mail.step_up_fresh', false));
        $this->put('/admin/mail/signatur', ['signature' => 'Freundliche Grüsse'], self::INERTIA)->assertRedirect();
        $this->put('/admin/mail/absender', [], self::INERTIA)->assertStatus(423);
    }
}
