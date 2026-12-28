<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\User;
use Database\Factories\UserFactory;
use EduKSX\Core\Auth\RecoveryCodes;
use EduKSX\Core\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Lokales Login der Verwaltung mit TOTP-Pflicht (Entscheid U6). Nur erfundene Konten.
 */
final class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_anmeldeseite_wird_angezeigt(): void
    {
        $this->get('/anmelden')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/login'));
    }

    public function test_verwaltung_verlangt_anmeldung(): void
    {
        $this->get('/verwaltung/einschulungen')->assertRedirect('/anmelden');
    }

    public function test_falsches_passwort_wird_abgelehnt_und_protokolliert(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->post('/anmelden', ['email' => $user->email, 'password' => 'falsches-Passwort-123456'])
            ->assertSessionHasErrors(['email' => 'E-Mail oder Passwort stimmt nicht.']);

        $this->assertGuest();
        $this->assertTrue(DB::table('security_events')->where('action', 'login.failed')->exists());
        // Sicherheitsprotokoll ohne E-Mail-Adresse
        foreach (DB::table('security_events')->pluck('details') as $details) {
            $this->assertStringNotContainsString($user->email, (string) $details);
        }
    }

    public function test_sperre_nach_fuenf_fehlversuchen(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/anmelden', ['email' => $user->email, 'password' => 'falsches-Passwort-123456']);
        }

        // auch das richtige Passwort ist jetzt gesperrt
        $response = $this->post('/anmelden', ['email' => $user->email, 'password' => UserFactory::PASSWORD]);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Zu viele Versuche', (string) session('errors')?->first('email'));
        $this->assertNull(session(TwoFactor::SESSION_PENDING_ID));
        $this->assertTrue(DB::table('security_events')->where('action', 'login.locked')->exists());
    }

    public function test_erstes_anmelden_erzwingt_einrichtung_des_zweiten_faktors(): void
    {
        $user = User::factory()->create();

        $this->post('/anmelden', ['email' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertRedirect('/anmelden/zwei-faktor');
        $this->assertGuest();
        // ohne zweiten Faktor keine Verwaltung
        $this->get('/verwaltung/einschulungen')->assertRedirect('/anmelden');

        $this->get('/anmelden/zwei-faktor')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('auth/two-factor-setup')
                ->where('account', $user->email)
                ->has('secret'));

        $secret = (string) $user->refresh()->two_factor_secret;
        $this->assertNotSame('', $secret);

        $this->post('/anmelden/zwei-faktor', ['code' => '000000'])->assertSessionHasErrors('code');

        $this->post('/anmelden/zwei-faktor', ['code' => Totp::code($secret)])
            ->assertRedirect('/anmelden/zwei-faktor/codes');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->refresh()->hasTwoFactor());

        $this->get('/anmelden/zwei-faktor/codes')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('auth/recovery-codes')
                ->has('codes', RecoveryCodes::COUNT));

        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertTrue(DB::table('security_events')->where('action', 'mfa.enabled')->exists());
    }

    public function test_anmelden_mit_code_aus_der_app(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->post('/anmelden', ['email' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertRedirect('/anmelden/code');
        $this->assertGuest();

        $this->get('/anmelden/code')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/two-factor-challenge'));

        $this->post('/anmelden/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/anmelden/code', ['code' => Totp::code((string) $user->two_factor_secret)])
            ->assertRedirect('/verwaltung/einschulungen');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->last_login_on);
        $this->assertTrue(DB::table('security_events')->where('action', 'login.succeeded')->exists());

        $this->get('/verwaltung/einschulungen')->assertOk();
    }

    public function test_anmelden_loescht_die_frueheren_sitzungsdatensaetze(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $handler = session()->driver()->getHandler();
        $this->get('/anmelden')->assertOk();
        $before = session()->getId();
        $this->assertNotSame('', $handler->read($before));

        $this->withCookie(session()->getName(), $before)->post('/anmelden', ['email' => $user->email, 'password' => UserFactory::PASSWORD]);
        $pending = session()->getId();
        $this->assertSame('', $handler->read($before), 'Datensatz vor dem Passwort gelöscht');
        $this->assertNotSame('', $handler->read($pending));

        $this->withCookie(session()->getName(), $pending)->post('/anmelden/code', ['code' => Totp::code((string) $user->two_factor_secret)]);
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($pending, session()->getId());
        $this->assertSame('', $handler->read($pending), 'Datensatz vor dem zweiten Faktor gelöscht');
    }

    public function test_sperre_nach_fuenf_falschen_codes(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->post('/anmelden', ['email' => $user->email, 'password' => UserFactory::PASSWORD]);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/anmelden/code', ['code' => '000000']);
        }

        $this->post('/anmelden/code', ['code' => Totp::code((string) $user->two_factor_secret)])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_wiederherstellungscode_gilt_nur_einmal(): void
    {
        ['plain' => $plain, 'hashes' => $hashes] = RecoveryCodes::generate();
        $user = User::factory()->withTwoFactor()->create(['two_factor_recovery_codes' => $hashes]);

        $this->post('/anmelden', ['email' => $user->email, 'password' => UserFactory::PASSWORD]);
        $this->post('/anmelden/code', ['code' => $plain[0]])->assertRedirect('/verwaltung/einschulungen');
        $this->assertCount(RecoveryCodes::COUNT - 1, $user->refresh()->two_factor_recovery_codes ?? []);

        $this->post('/abmelden')->assertRedirect('/anmelden');
        $this->assertGuest();

        $this->post('/anmelden', ['email' => $user->email, 'password' => UserFactory::PASSWORD]);
        $this->post('/anmelden/code', ['code' => $plain[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_sitzung_ohne_bestaetigten_zweiten_faktor_wird_beendet(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->get('/verwaltung/einschulungen')->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_deaktiviertes_konto_kann_sich_nicht_anmelden(): void
    {
        $user = User::factory()->withTwoFactor()->create(['disabled_at' => now()]);

        $this->post('/anmelden', ['email' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertSessionHasErrors(['email' => 'E-Mail oder Passwort stimmt nicht.']);
    }

    public function test_abmelden(): void
    {
        $this->signIn();

        $this->post('/abmelden')->assertRedirect('/anmelden');
        $this->assertGuest();
    }
}
