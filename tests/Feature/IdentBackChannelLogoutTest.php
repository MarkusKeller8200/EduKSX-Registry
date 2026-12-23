<?php

namespace Tests\Feature;

use App\Access\Ident\IdentStatus;
use App\Escola\EscolaSession;
use App\Models\User;
use Database\Factories\UserFactory;
use EduKSX\Core\Federation\FederatedSessions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tests\WithIdent;

/** Abmeldung bei EduKSX-Ident oder in einem anderen Modul beendet die Sitzung hier (#434). Nur erfundene Konten. */
final class IdentBackChannelLogoutTest extends TestCase
{
    use RefreshDatabase;
    use WithIdent {
        setUp as private setUpIdent;
        tearDown as private tearDownIdent;
    }

    private const SWITCH = 'EDUKSX_IDENT_BACKCHANNEL_LOGOUT';

    private const RECEIVER = '/anmelden/extern/ident/abmeldung';

    protected function setUp(): void
    {
        $_ENV[self::SWITCH] = $_SERVER[self::SWITCH] = 'true';
        $this->setUpIdent();
    }

    protected function tearDown(): void
    {
        unset($_ENV[self::SWITCH], $_SERVER[self::SWITCH]);
        $this->tearDownIdent();
    }

    private function signedIn(): User
    {
        $user = User::factory()->role('editor')->withTwoFactor()->create(['email' => 'nadia@schule.example']);
        $this->linkIdent($user);
        $this->viaIdent()->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code', ['code' => $this->code($user)]);
        $this->assertAuthenticatedAs($user);
        $this->get('/verwaltung/einschulungen')->assertOk();

        return $user;
    }

    /** @param array<string, mixed> $claims */
    private function report(array $claims = []): TestResponse
    {
        return $this->call('POST', self::RECEIVER, ['logout_token' => $this->ident->logoutToken($claims)]);
    }

    private function events(string $action): int
    {
        return DB::table('security_events')->where('action', $action)->count();
    }

    public function test_abmeldung_bei_ident_beendet_die_sitzung(): void
    {
        $this->signedIn();

        $this->report()->assertOk();

        $this->get('/verwaltung/einschulungen')->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->get('/anmelden')->assertInertia(fn ($page) => $page->where('flash.status', __('eduksx::auth.session_ended_by_provider')));
        $this->assertSame(1, $this->events('logout.by_provider'));
        $this->assertStringNotContainsString($this->ident->subject, (string) json_encode(DB::table(FederatedSessions::TABLE)->get()));
    }

    public function test_abmeldung_waehrend_der_code_abfrage(): void
    {
        $user = User::factory()->role('editor')->withTwoFactor()->create();
        $this->linkIdent($user);
        $this->viaIdent()->assertRedirect('/anmelden/code');

        $this->report()->assertOk();

        $this->post('/anmelden/code', ['code' => $this->code($user)])->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_andere_personen_und_lokale_sitzungen_bleiben(): void
    {
        $user = $this->signedIn();
        $this->report(['sub' => 'fake-sub-0002', 'sid' => 'fake-sid-0002'])->assertOk();
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->flushSession();
        auth()->logout();

        $local = User::factory()->role('editor')->withTwoFactor()->create(['email' => 'remo@schule.example']);
        $this->viaIdent();   // angefangen, dann mit einem anderen Konto und Passwort angemeldet
        $this->post('/anmelden', ['email' => $local->email, 'password' => UserFactory::PASSWORD])->assertSessionMissing(FederatedSessions::SESSION);
        $this->post('/anmelden/code', ['code' => $this->code($local)]);
        $this->report()->assertOk();
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertAuthenticatedAs($local);
    }

    /** Token ohne Sitzung: alle Sitzungen der Person über Ident; eine wiederholte Meldung wirkt nicht nochmals. */
    public function test_meldung_nur_mit_person_und_wiederholung(): void
    {
        $this->signedIn();
        $this->withSession([EscolaSession::SESSION_KEY => ['token' => Crypt::encryptString('fake-escola-token'), 'handle' => 'fake', 'authenticated' => true, 'expires_at' => now()->addMinutes(10)->getTimestamp()]]);
        $token = $this->ident->logoutToken(['sid' => null]);

        $this->call('POST', self::RECEIVER, ['logout_token' => $token])->assertOk();
        $this->call('POST', self::RECEIVER, ['logout_token' => $token])->assertStatus(400);

        $this->get('/verwaltung/einschulungen')->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertSame([1, 1], [$this->events('logout.by_provider'), $this->events('escola.logout')]);
    }

    public function test_meldung_ohne_gueltige_unterschrift_wirkt_nicht(): void
    {
        $user = $this->signedIn();

        $this->call('POST', self::RECEIVER, ['logout_token' => $this->ident->logoutToken().'x'])->assertStatus(400);

        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertSame([0, 1], [$this->events('logout.by_provider'), $this->events('logout.rejected')]);
    }

    public function test_system_zeigt_den_schalter(): void
    {
        $this->assertContains(['name' => 'Abmeldung durch EduKSX-Ident', 'status' => 'ok', 'text' => 'eingeschaltet; ob Meldungen ankommen, zeigt das Sicherheitsprotokoll'], IdentStatus::checks());
        config(['eduksx.federation.backchannel_logout' => false]);
        $this->assertNotContains('Abmeldung durch EduKSX-Ident', array_column(IdentStatus::checks(), 'name'));
    }
}
