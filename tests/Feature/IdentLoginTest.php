<?php

namespace Tests\Feature;

use App\Access\Ident\IdentAccounts;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentLogin;
use App\Access\PasswordLinks;
use App\Auth\TwoFactor;
use App\Mail\AccountNoticeMail;
use App\Models\SendingMunicipality;
use App\Models\User;
use Database\Factories\UserFactory;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Federation\Events\IdentityLinkChanged;
use EduKSX\Core\Federation\FederatedLogin;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\LinkRequests;
use EduKSX\Core\Http\Controllers\FederationLinkController;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Tests\WithIdent;

/** Anmeldung bestehender Konten mit EduKSX-Ident (#430): anmelden, verknüpfen, lösen, abmelden. Nur erfundene Konten. */
final class IdentLoginTest extends TestCase
{
    use RefreshDatabase, WithIdent;

    private const LINK = '/anmelden/extern/verknuepfen';

    private function person(string $email = 'lea@schule.example', string $role = 'editor'): User
    {
        return User::factory()->role($role)->withTwoFactor()->create(['email' => $email]);
    }

    /** @param  array<string, string>  $data */
    private function confirmLink(User $user, array $data = []): TestResponse
    {
        return $this->post(self::LINK, $data + ['login' => $user->email, 'password' => UserFactory::PASSWORD, 'code' => $this->code($user)]);
    }

    private function events(string $action): int
    {
        return DB::table('security_events')->where('action', $action)->count();
    }

    public function test_knopf_und_nur_openid(): void
    {
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('ident', true)->where('identFailed', false));

        $this->viaIdent();

        $this->assertSame('openid', $this->ident->authorizations[0]['scope']);
        $this->assertSame('S256', $this->ident->authorizations[0]['code_challenge_method']);
    }

    public function test_verknuepftes_konto_braucht_den_eigenen_code_und_meldet_sich_bei_ident_ab(): void
    {
        $user = $this->person();
        $this->linkIdent($user);

        $this->viaIdent()->assertRedirect('/anmelden/code');
        $this->assertGuest();
        $this->post('/anmelden/code', ['code' => $this->code($user)])->assertRedirect('/verwaltung/einschulungen');

        $this->assertAuthenticatedAs($user);
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertSame([1, 1], [$this->events('login.succeeded'), $this->events('login.second_factor')]);
        $this->assertSame(today()->toDateString(), $user->fresh()?->last_login_on?->toDateString());

        $this->post('/abmelden')->assertRedirectContains(FakeIdent::ISSUER.'/oidc/v1/end_session');
        $this->assertGuest();
        $this->assertSame(1, $this->events('logout.succeeded'));
    }

    public function test_abmelden_aus_der_oberflaeche_verlaesst_die_seite(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->viaIdent();
        $this->post('/anmelden/code', ['code' => $this->code($user)]);

        $response = $this->withHeaders(['X-Inertia' => 'true'])->post('/abmelden');

        $response->assertStatus(409);
        $this->assertStringStartsWith(FakeIdent::ISSUER, (string) $response->headers->get('X-Inertia-Location'));
    }

    /**
     * Nimmt Ident die direkte Abmeldung nicht an, liefert der Core eine Seite statt einer Weiterleitung (#461).
     *
     * @param  array<string, string>  $headers
     */
    #[TestWith([[]])]
    #[TestWith([['X-Inertia' => 'true']])]
    public function test_abmelden_ohne_antwort_von_ident_zeigt_eine_seite(array $headers): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->viaIdent();
        $this->post('/anmelden/code', ['code' => $this->code($user)]);
        $this->assertAuthenticatedAs($user);
        config(['eduksx.federation.providers.ident.kind' => 'ident']);   // wie mit eingeschaltetem Rollenmodell

        $response = $this->withHeaders($headers)->post('/abmelden');

        $target = route('ident.signed-out');
        $headers === [] ? $response->assertRedirect($target) : $response->assertStatus(409)->assertHeader('X-Inertia-Location', $target);
        $this->assertGuest();
        $this->flushHeaders();
        for ($visit = 0; $visit < 2; $visit++) {   // auch nach dem Neuladen
            $this->get($target)->assertOk()->assertInertia(fn ($page) => $page->component('auth/ident-abgemeldet')
                ->where('continueUrl', fn (string $url): bool => str_starts_with($url, FakeIdent::ISSUER.'/oidc/v1/end_session?')));
        }
        $this->get('/anmelden')->assertOk();
        $this->get('/anmelden')->assertOk();
        $this->get($target)->assertRedirect('/anmelden');
    }

    /** Auflage 1501: Blieb die Sitzung bei Ident offen, verlangt die nächste Anmeldung dort die Angaben neu, auch nach einer lokalen dazwischen (#533). */
    public function test_nach_offener_abmeldung_fragt_ident_neu(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->viaIdent();
        $this->post('/anmelden/code', ['code' => $this->code($user)]);
        config(['eduksx.federation.providers.ident.kind' => 'ident']);   // wie mit eingeschaltetem Rollenmodell
        $this->post('/abmelden')->assertRedirect(route('ident.signed-out'));

        $remo = $this->person('remo@schule.example');
        $this->post('/anmelden', ['email' => $remo->email, 'password' => UserFactory::PASSWORD]);
        $this->post('/anmelden/code', ['code' => $this->code($remo)]);
        $this->assertAuthenticatedAs($remo);
        $this->post('/abmelden')->assertRedirect('/anmelden');
        $this->assertGuest();

        for ($attempt = 0; $attempt < 2; $attempt++) {   // auch wenn die erste Anmeldung abgebrochen wird
            $this->get('/anmelden/extern/ident')->assertRedirectContains('prompt=login');
        }
    }

    /** Auflage 1501: Bei Ident angemeldet, hier aber mit einem anderen Konto weitergemacht. */
    public function test_nach_abgebrochener_anmeldung_fragt_ident_neu(): void
    {
        $this->linkIdent($this->person());
        $remo = $this->person('remo@schule.example');
        $this->viaIdent()->assertRedirect('/anmelden/code');
        config(['eduksx.federation.providers.ident.kind' => 'ident']);   // wie mit eingeschaltetem Rollenmodell

        $this->post('/anmelden', ['email' => $remo->email, 'password' => UserFactory::PASSWORD]);
        $this->post('/anmelden/code', ['code' => $this->code($remo)]);
        $this->post('/abmelden')->assertRedirect('/anmelden');

        $this->get('/anmelden/extern/ident')->assertRedirectContains('prompt=login');
    }

    public function test_ohne_offene_abmeldung_fragt_ident_nicht_neu(): void
    {
        $remo = $this->person('remo@schule.example');
        $this->post('/anmelden', ['email' => $remo->email, 'password' => UserFactory::PASSWORD]);
        $this->post('/anmelden/code', ['code' => $this->code($remo)]);
        $this->post('/abmelden')->assertRedirect('/anmelden');

        $location = (string) $this->get('/anmelden/extern/ident')->headers->get('Location');
        $this->assertStringStartsWith(FakeIdent::ISSUER, $location);
        $this->assertStringNotContainsString('prompt=login', $location);
    }

    public function test_lokale_anmeldung_nach_offenem_ident_vergisst_ident(): void
    {
        $this->linkIdent($this->person());
        $remo = $this->person('remo@schule.example');
        $this->viaIdent()->assertRedirect('/anmelden/code');

        $this->post('/anmelden', ['email' => $remo->email, 'password' => UserFactory::PASSWORD])
            ->assertSessionMissing(Federation::SESSION_PROVIDER)->assertSessionMissing(FederatedLogin::SESSION);
        $this->post('/anmelden/code', ['code' => $this->code($remo)]);

        $this->assertAuthenticatedAs($remo);
        $this->assertSame(0, $this->events('login.second_factor'));
        $this->post('/abmelden')->assertRedirect('/anmelden');
    }

    public function test_abgebrochener_code_vergisst_ident(): void
    {
        $this->linkIdent($this->person());
        $this->viaIdent();

        // auch bei Ident abmelden, sonst führt der Knopf auf einem geteilten Gerät wieder zum vorigen Konto
        $this->post('/anmelden/code/abbrechen')->assertRedirectContains(FakeIdent::ISSUER.'/oidc/v1/end_session')->assertSessionMissing(Federation::SESSION_PROVIDER);
        $this->get('/anmelden/code')->assertRedirect('/anmelden');

        $this->assertSame(1, $this->events('login.failed'));
    }

    public function test_abbrechen_nach_sperre_meldet_trotzdem_bei_ident_ab(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->viaIdent()->assertRedirect('/anmelden/code');
        $user->forceFill(['disabled_at' => now()])->save();

        $this->post('/anmelden/code/abbrechen')->assertRedirectContains(FakeIdent::ISSUER.'/oidc/v1/end_session');
        $this->assertGuest();
    }

    public function test_verknuepfen_mit_passwort_und_code_ohne_neues_konto(): void
    {
        Mail::fake();
        $user = $this->person();

        $this->viaIdent()->assertRedirect(self::LINK);
        $this->assertGuest();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->get(self::LINK)->assertOk()->assertSee('Konto verknüpfen')->assertSee('Abbrechen und bei EduKSX-Ident abmelden');

        $this->confirmLink($user, ['password' => 'falsch'])->assertSessionHasErrors('login');
        $this->confirmLink($user, ['code' => ''])->assertSessionHasErrors('login');
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->confirmLink($user, ['login' => 'Lea@Schule.example'])->assertRedirect('/verwaltung/einschulungen');

        $this->assertAuthenticatedAs($user);
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $user->id, 'subject' => 'fake-sub-0001']);
        $this->assertSame(1, User::query()->count());
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->kind === 'ident_linked' && $m->hasTo($user->email));
        // weder Kennung noch E-Mail-Adresse im Protokoll
        $log = DB::table('security_events')->pluck('details')->implode('|');
        $this->assertStringNotContainsString('fake-sub-0001', $log);
        $this->assertStringNotContainsString($user->email, $log);
    }

    /** Auflagen 1299, 1302: diese Konten verknüpfen nicht und melden sich nicht über Ident an, bei gleicher Antwort. */
    public function test_ausgenommene_konten(): void
    {
        $office = User::factory()->withTwoFactor()->make(['email' => 'p.meier@beispielhausen.example', 'role' => 'primary_office']);
        $office->forceFill(['sending_municipality_id' => SendingMunicipality::factory()->create(['archived_at' => now()])->id])->save();
        $blocked = $this->person('gesperrt@schule.example');
        $blocked->forceFill(['disabled_at' => now()])->save();
        $noFactor = User::factory()->role('editor')->create(['email' => 'neu@schule.example']);

        $persona = $this->person('lea@testpersonen.registry.example');
        $persona->forceFill(['is_test_persona' => true])->save();

        foreach ([$office, $blocked, $noFactor, $persona] as $index => $user) {
            $this->ident->subject = "fake-sub-{$index}";
            $this->viaIdent()->assertRedirect(self::LINK);
            $this->confirmLink($user, ['code' => $user->hasTwoFactor() ? $this->code($user) : '123456'])->assertSessionHasErrors('login');
            $this->assertDatabaseEmpty(Federation::TABLE);

            $this->linkIdent($user, "fake-sub-{$index}");
            $this->viaIdent()->assertRedirect('/anmelden')->assertSessionHas(Federation::FAILURE);
            $this->get('/anmelden/zwei-faktor')->assertRedirect('/anmelden');
            $this->assertGuest();
            DB::table(Federation::TABLE)->delete();
        }
    }

    /** #433 P1, P8: Ein Primar-Konto verknüpft sich selbst; ein Wechsel der Gemeinde löst die Verknüpfung. */
    public function test_primar_konto_verknuepft_sich_und_verliert_die_verknuepfung_beim_wechsel(): void
    {
        Mail::fake();
        $user = $this->person();
        $user->forceFill(['role' => User::PRIMARY_OFFICE, 'sending_municipality_id' => SendingMunicipality::factory()->create()->id])->save();

        $this->assertTrue(IdentLogin::eligible($user));
        $this->app['env'] = 'production';   // mit echten Daten gesperrt (1402)
        $this->assertFalse(IdentLogin::eligible($user));
        $this->assertFalse(IdentLinks::visible($user));
        $this->app['env'] = 'testing';
        $this->viaIdent()->assertRedirect(self::LINK);
        $this->get(self::LINK)->assertSee('verknüpfen Sie hier ebenso');
        $this->confirmLink($user);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $user->id]);

        $user->fresh()?->forceFill(['sending_municipality_id' => SendingMunicipality::factory()->create()->id])->save();
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    public function test_verknuepfung_endet_zwischen_ident_und_code(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->viaIdent()->assertRedirect('/anmelden/code');
        DB::table(Federation::TABLE)->delete();

        $this->post('/anmelden/code', ['code' => $this->code($user)])->assertRedirect('/anmelden');

        $this->assertGuest();
    }

    /** Auflage 1300: Passwort und Code zählen auf der Anmeldeseite und beim Verknüpfen gemeinsam. */
    public function test_fehlversuche_zaehlen_auf_beiden_wegen(): void
    {
        $user = $this->person();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/anmelden', ['email' => $user->email, 'password' => 'falsch']);
        }
        $this->viaIdent();
        $this->confirmLink($user)->assertSessionHasErrors('login');
        $this->assertDatabaseEmpty(Federation::TABLE);

        $remo = $this->person('remo@schule.example');
        for ($i = 0; $i < 3; $i++) {
            $this->confirmLink($remo, ['code' => '000000'])->assertSessionHasErrors('login');
        }
        $this->post('/anmelden', ['email' => $remo->email, 'password' => UserFactory::PASSWORD])->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code', ['code' => '000000']);
        $this->post('/anmelden/code', ['code' => '000000']);
        $this->post('/anmelden/code', ['code' => $this->code($remo)])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_angemeldete_sitzung_wechselt_nie_das_konto_und_verknuepft_nie(): void
    {
        $remo = $this->person('remo@schule.example');
        $lea = $this->signIn('editor');
        $this->viaIdent()->assertRedirect('/verwaltung/einschulungen');
        $this->assertDatabaseEmpty(Federation::TABLE);

        $this->linkIdent($remo);
        $this->viaIdent()->assertRedirect('/verwaltung/einschulungen');
        $this->get(self::LINK)->assertRedirect('/verwaltung/einschulungen');
        $this->confirmLink($remo)->assertRedirect('/verwaltung/einschulungen');
        $this->get('/anmelden/extern/ident/rueck?error=access_denied&state=falsch')->assertRedirect('/verwaltung/einschulungen')->assertSessionHas('status');

        $this->assertAuthenticatedAs($lea);
    }

    public function test_abbrechen_verwirft_die_verknuepfung_und_meldet_bei_ident_ab(): void
    {
        $this->get('/anmelden/ident/abbrechen')->assertRedirect('/anmelden');
        $this->viaIdent();

        $this->get('/anmelden/ident/abbrechen')->assertRedirectContains(FakeIdent::ISSUER.'/oidc/v1/end_session');

        $this->get(self::LINK)->assertRedirect('/anmelden');
    }

    public function test_eigene_verknuepfung_ansehen_und_loesen(): void
    {
        Mail::fake();
        $remo = $this->person('remo@schule.example');
        $this->linkIdent($remo, 'fake-sub-0002');
        $lea = $this->signIn('editor');
        $this->linkIdent($lea);

        $this->get('/konto/ident')->assertInertia(fn (Assert $p) => $p->component('konto/ident')->where('enabled', true)
            ->has('links', 1)->where('links.0.subject', 'fake-sub-0001')->where('auth.ident', true));

        $this->travel(11)->minutes();
        $this->delete('/konto/ident')->assertRedirect('/bestaetigen');
        $this->assertDatabaseCount(Federation::TABLE, 2);
        $this->post('/bestaetigen', ['code' => $this->code($lea)])->assertSessionHasNoErrors();
        $this->delete('/konto/ident')->assertRedirect('/konto/ident')->assertSessionHas('status');

        $this->assertSame([$remo->id], DB::table(Federation::TABLE)->pluck('account_id')->all());
        $this->assertSame(1, $this->events('identity.unlinked'));
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->kind === 'ident_unlinked' && $m->hasTo($lea->email));
        $this->delete('/konto/ident')->assertNotFound();
    }

    /** KONZEPT-ANMELDUNG §4a, VK5: Lösen beendet die Sitzungen; nur die eigene mit Passwort begonnene bleibt. */
    public function test_loesen_beendet_die_sitzungen(): void
    {
        $this->travelTo(now()->startOfMinute());
        config(['session.driver' => 'database']);
        $remo = $this->person('remo@schule.example');
        $lea = $this->person();
        foreach ([$lea, $remo] as $user) {
            DB::table('sessions')->insert(['id' => 'geraet-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        }
        $this->linkIdent($lea);
        $this->post('/anmelden', ['email' => $lea->email, 'password' => UserFactory::PASSWORD]);
        $this->post('/anmelden/code', ['code' => $this->code($lea)]);

        $this->delete('/konto/ident')->assertRedirect('/konto/ident');

        $this->assertAuthenticatedAs($lea);
        $this->assertDatabaseMissing('sessions', ['id' => 'geraet-'.$lea->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'geraet-'.$remo->id]);
    }

    public function test_loesen_nach_anmeldung_mit_ident_meldet_ab(): void
    {
        $lea = $this->person();
        $this->linkIdent($lea);
        $this->viaIdent();
        $this->post('/anmelden/code', ['code' => $this->code($lea)]);
        $this->assertAuthenticatedAs($lea);

        // aus der Oberfläche (Inertia): Ident liegt ausserhalb, darum voller Seitenaufruf
        $response = $this->withHeaders(['X-Inertia' => 'true'])->delete('/konto/ident');

        $response->assertStatus(409)->assertSessionHas('status', 'Verknüpfung mit EduKSX-Ident gelöst. Sie sind abgemeldet.');
        $this->assertStringStartsWith(FakeIdent::ISSUER.'/oidc/v1/end_session', (string) $response->headers->get('X-Inertia-Location'));
        $this->assertGuest();
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    /** Auflage 1334: Lösen, Sitzungen und Protokoll gelingen zusammen oder gar nicht. */
    public function test_scheitert_das_beenden_der_sitzungen_bleibt_die_verknuepfung(): void
    {
        $lea = $this->signIn('editor');
        $this->linkIdent($lea);
        config(['session.driver' => 'database', 'session.table' => 'gibt_es_nicht']);

        try {
            IdentLinks::dissolve($lea);
            $this->fail('Das Beenden der Sitzungen hätte scheitern müssen.');
        } catch (QueryException) {
            $this->assertDatabaseCount(Federation::TABLE, 1);
        }
    }

    /** KONZEPT-ANMELDUNG §4a, VK1 und VK3: Ein Konto hat höchstens eine Verknüpfung mit Ident; die bestehende bleibt. */
    public function test_zweite_verknuepfung_wird_abgewiesen(): void
    {
        $user = $this->person();
        $this->linkIdent($user, 'fake-sub-0009');
        $this->viaIdent()->assertRedirect(self::LINK);

        $this->confirmLink($user);

        $this->assertGuest();
        $this->assertSame(['fake-sub-0009'], DB::table(Federation::TABLE)->pluck('subject')->all());
        $this->assertSame(1, $this->events('identity.link_refused'));
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('identFailed', true)->where('identReason', __('eduksx::auth.federation_account_linked')));
    }

    /** Auflagen 1301, 1302: Diese Änderungen am Konto lösen die Verknüpfung, eine andere nicht. */
    public function test_aenderungen_am_konto_loesen_die_verknuepfung(): void
    {
        $municipality = SendingMunicipality::factory()->create();
        Mail::fake();
        foreach ([
            ['email' => 'andere@schule.example'],
            ['two_factor_secret' => null, 'two_factor_confirmed_at' => null],
            ['role' => 'primary_office', 'sending_municipality_id' => $municipality->id],
        ] as $index => $change) {
            $user = $this->person("person{$index}@schule.example");
            $this->linkIdent($user, "sub-{$index}");
            $user->forceFill(['name' => 'Neuer Name'])->save();
            $this->assertDatabaseCount(Federation::TABLE, 1);

            $user->forceFill($change)->save();

            $this->assertDatabaseEmpty(Federation::TABLE);
            $user->forceFill(['name' => 'Noch ein Name'])->save();
        }
        $this->assertSame(3, $this->events('identity.unlinked'));
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->kind === 'ident_unlinked_by_admin' && $m->hasTo('person0@schule.example'));
    }

    public function test_kontoloeschung_entfernt_die_verknuepfung(): void
    {
        $user = $this->person();
        $this->linkIdent($user);

        $user->delete();

        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    public function test_ident_antwortet_nicht(): void
    {
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstances();
        Http::fake(['*' => Http::response('', 503)]);

        $this->get('/anmelden/extern/ident')->assertRedirect('/anmelden');
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('identFailed', true)->where('identReason', fn (string $reason): bool => str_contains($reason, 'zurzeit gestört') && str_contains($reason, 'zuständige Stelle Ihrer Schule')));
        // mit der Stelle des Betriebs (#1048)
        config(['eduksx.federation.support' => 'Informatikdienst, support@schule.example']);
        $this->get('/anmelden/extern/ident')->assertRedirect('/anmelden');
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('identReason', fn (string $reason): bool => str_ends_with($reason, 'Fragen beantwortet: Informatikdienst, support@schule.example')));
        $user = $this->person();
        $this->post('/anmelden', ['email' => $user->email, 'password' => UserFactory::PASSWORD])->assertRedirect('/anmelden/code');
    }

    public function test_system_nennt_den_zustand_ohne_geheimnis(): void
    {
        $this->signIn('admin');
        $this->get('/admin/system')->assertOk()->assertDontSee('fake-secret')->assertDontSee('fake-client')
            ->assertInertia(fn (Assert $p) => $p->where('ident.0.text', 'eingeschaltet')->where('ident.1.text', 'eingeschaltet')->where('ident.2.name', 'Bestandsabgleich')->where('ident.2.status', 'warning')->has('ident', 3));

        config(['eduksx.events.keys' => []]);
        $this->linkIdent($this->person(), issuer: 'https://frueher.example');
        $this->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('ident.1.status', 'warning')->where('ident.2.name', 'Verknüpfungen'));
    }

    public function test_ohne_client_geheimnis_kein_knopf(): void
    {
        unset($_ENV['EDUKSX_FEDERATION_IDENT_SECRET'], $_SERVER['EDUKSX_FEDERATION_IDENT_SECRET']);
        putenv('EDUKSX_FEDERATION_IDENT_SECRET');

        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('ident', false));
        $this->signIn('admin');
        $this->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('ident.0.status', 'warning'));
    }

    /** Auflagen 1335, 1336 (#442, VK4): Nach dem Lösen durch die Verwaltung verknüpft die Person erst nach der Freigabe. */
    public function test_nach_dem_zuruecksetzen_erst_nach_freigabe_neu_verknuepfen(): void
    {
        $lea = $this->person(role: 'reader');
        $this->linkIdent($lea);
        $this->signIn('admin');
        Mail::fake();
        $this->post("/admin/benutzer/{$lea->id}/zwei-faktor-zuruecksetzen", ['with_code' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->get("/admin/benutzer/{$lea->id}")->assertInertia(fn (Assert $p) => $p->where('ident.linked_at', null)->where('ident.blocked_at', today()->toDateString())->where('ident.released_until', null)->where('ident.problem', null));
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->kind === 'ident_unlinked_by_admin' && $m->hasTo($lea->email));

        // die Person richtet den Faktor neu ein; ohne Freigabe weist der Core ab und nennt den Grund
        $this->post('/abmelden');
        $secret = User::factory()->withTwoFactor()->make();
        FactorReset::query()->update(['status' => 'used', 'token_hash' => null, 'code_hash' => null]);   // über den Link (AccountManagementTest)
        $lea->refresh()->forceFill(['two_factor_secret' => $secret->two_factor_secret, 'two_factor_confirmed_at' => now(), 'two_factor_last_step' => null])->save();
        $this->viaIdent()->assertRedirect(self::LINK);
        $this->confirmLink($lea);
        $this->assertGuest();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('identReason', __('eduksx::auth.federation_relink_not_released')));

        $this->signIn('admin');
        $this->post("/admin/benutzer/{$lea->id}/ident-freigeben")->assertSessionHasNoErrors();
        $this->assertSame(1, $this->events('identity.relink_released'));
        $this->assertStringNotContainsString('fake-sub-0001', (string) json_encode(DB::table('security_events')->get()));
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->kind === 'ident_released' && $m->hasTo($lea->email));

        $this->post('/abmelden');
        $lea->refresh()->forceFill(['two_factor_last_step' => null])->save();   // derselbe Code nochmals
        $this->viaIdent()->assertRedirect(self::LINK);
        $this->confirmLink($lea);
        $this->assertAuthenticatedAs($lea);
        $this->assertDatabaseCount(Federation::TABLE, 1);
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKS);
    }

    public function test_verwaltung_loest_und_gibt_frei(): void
    {
        $this->travelTo(now()->startOfMinute());   // die Seite zeigt Minuten
        $lea = $this->person();
        $this->linkIdent($lea);
        $this->signIn('admin');
        Mail::fake();

        $this->post("/admin/benutzer/{$lea->id}/ident-freigeben")->assertSessionHasErrors('ident');   // nichts gesperrt
        $this->post("/admin/benutzer/{$lea->id}/ident-loesen")->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->assertSame(1, $this->events('identity.unlinked'));
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->kind === 'ident_unlinked_by_admin');
        $this->assertDatabaseHas(IdentityLinks::BLOCKED_IDENTITIES, ['account_id' => $lea->id]);
        $this->post("/admin/benutzer/{$lea->id}/ident-loesen")->assertSessionHasErrors('ident');

        $lea->forceFill(['disabled_at' => now()])->save();
        $this->post("/admin/benutzer/{$lea->id}/ident-freigeben")->assertSessionHasErrors('ident');
        $lea->forceFill(['disabled_at' => null])->save();
        $this->post("/admin/benutzer/{$lea->id}/ident-freigeben")->assertSessionHasNoErrors();
        $this->get("/admin/benutzer/{$lea->id}")->assertInertia(fn (Assert $p) => $p->where('ident.released_until', now()->addDays(7)->format('d.m.Y, H:i')));

        // die Freigabe galt für den Stand vor dieser Änderung; die Sperre bleibt
        $lea->forceFill(['email' => 'andere@schule.example'])->save();
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $lea->id, 'released_until' => null]);
    }

    /** Auch ohne gelöste Anmeldung gibt es einen Code; entscheiden lässt sich damit nichts (#477, VK4 b). */
    public function test_anfrage_ohne_geloeste_anmeldung(): void
    {
        $lea = $this->person();
        $this->viaIdent()->assertRedirect(self::LINK);
        $this->post(route('eduksx.federation.link.request'))->assertRedirect(self::LINK);
        $code = (string) session(FederationLinkController::REQUEST_CODE);
        $this->assertNotSame('', $code);
        $this->assertStringNotContainsString($code, (string) json_encode(DB::table(LinkRequests::TABLE)->sole()));
        Auth::guard('web')->logout();
        $this->flushSession();

        $this->signIn('admin');
        foreach (['ident-anfrage', 'ident-entscheid'] as $step) {
            $this->post("/admin/benutzer/{$lea->id}/{$step}", ['code' => $code])->assertSessionHasErrors('ident');
        }
        $this->assertDatabaseHas(LinkRequests::TABLE, ['decision' => null]);
    }

    /** VK14, Auflage 1442: Wer das Konto geändert hat, gibt die neue Verknüpfung nicht selbst frei. */
    public function test_wer_das_konto_aendert_gibt_nicht_selbst_frei(): void
    {
        $lea = $this->person(role: 'reader');
        $this->linkIdent($lea);
        $other = $this->person('zweite.verwaltung@schule.example', 'admin');
        $admin = $this->signIn('admin');
        $this->post("/admin/benutzer/{$lea->id}/zwei-faktor-zuruecksetzen", ['with_code' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->assertStringContainsString($admin->id, (string) DB::table(IdentityLinks::BLOCKS)->sole()->triggered_by_ids);
        $this->assertSame([$admin->id], json_decode((string) DB::table(IdentityLinks::BLOCKS)->sole()->involved_ids, true));   // entscheidet auch später nicht (VK4 b)

        $this->post("/admin/benutzer/{$lea->id}/ident-freigeben")->assertSessionHasErrors(['ident' => IdentLinks::RELEASE_BY_OTHER]);
        $this->get("/admin/benutzer/{$lea->id}")->assertInertia(fn (Assert $p) => $p->where('ident.problem', null)->where('ident.release_problem', IdentLinks::RELEASE_BY_OTHER));
        $this->assertSame($admin->id, DB::table('security_events')->where('action', 'identity.unlinked')->sole()->actor_id);
        $this->assertNull(DB::table(IdentityLinks::BLOCKS)->sole()->released_until);

        // eine andere Person gibt frei; ändert die erste danach nochmals, verfällt die Freigabe auch ohne Verknüpfung
        $this->flushSession();   // eigene Sitzung: Die Bestätigung gehört zum Konto, das bestätigt hat (Core #435)
        $this->actingAs($other)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->post("/admin/benutzer/{$lea->id}/ident-freigeben")->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table(IdentityLinks::BLOCKS)->sole()->released_until);
        $lea->refresh()->forceFill(['email' => 'neu@schule.example'])->save();
        $this->assertNull(DB::table(IdentityLinks::BLOCKS)->sole()->released_until);
        $this->post("/admin/benutzer/{$lea->id}/ident-freigeben")->assertSessionHasErrors('ident');
        $this->assertSame(1, $this->events('identity.release_withdrawn'));

        // beide haben geändert: der Befehl mit Auftrag einer dritten Person bleibt
        $release = fn (User $person) => $this->artisan('registry:ident-freigeben', ['email' => $lea->email, '--auftrag' => 'GR 2026-18', '--person' => $person->email]);
        $release($admin)->assertFailed();
        $release($other)->assertFailed();
        $head = $this->person('leitung@schule.example', 'school_head');
        $release($head)->assertSuccessful();
        $this->assertSame(1, DB::table('security_events')->where('action', 'identity.relink_released')->where('actor_id', $head->id)->count());

        // mit dem Konto einer dieser Personen verschwindet ihre ID, die Sperre bleibt
        $admin->delete();
        $this->assertSame([$other->id], json_decode((string) DB::table(IdentityLinks::BLOCKS)->sole()->triggered_by_ids, true));
    }

    /** VK14 a, Auflage 1456 */
    public function test_wer_auf_dem_server_zuruecksetzen_laesst_gibt_nicht_frei(): void
    {
        $lea = $this->person();
        $this->linkIdent($lea);
        $head = $this->person('leitung@schule.example', 'school_head');
        $reset = fn (array $options = []) => $this->artisan('registry:konto-anlegen', ['email' => $lea->email, '--rolle' => 'editor', '--zuruecksetzen' => true] + $options);
        $release = fn (array $options = []) => $this->artisan('registry:ident-freigeben', ['email' => $lea->email, '--auftrag' => 'GR 2026-19'] + $options);
        $reset()->assertFailed();
        $reset(['--person' => $lea->email])->assertFailed();
        // das Passwort allein löst nichts: Der zweite Faktor bleibt (#532)
        $reset(['--person' => $head->email])->assertSuccessful();
        $this->assertDatabaseCount(Federation::TABLE, 1);
        $this->byTwoPeople('eduksx:zweiter-faktor', ['konto' => $lea->id, '--organisation' => $lea->organization_id, '--auftrag' => 'GR-2026-19'])->expectsConfirmation('Alle Faktoren dieses Kontos löschen und seine Sitzungen beenden?', 'yes')->assertSuccessful();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $reset()->assertFailed();
        $reset(['--person' => $head->email])->assertSuccessful();
        $this->assertDatabaseHas(IdentityLinks::BLOCKED_IDENTITIES, ['account_id' => $lea->id]);

        $this->assertSame([], PasswordLinks::open());   // der Befehl setzt ein Passwort, er sendet keinen Link

        $release(['--person' => $head->email])->assertFailed();
        $other = $this->person('zweite.leitung@schule.example', 'school_head');
        $release()->assertFailed();
        $this->assertNull(DB::table(IdentityLinks::BLOCKS)->sole()->released_until);
        // gibt es niemand anderen, bleibt der Auftrag ohne Person
        $other->delete();
        $release()->assertSuccessful();
    }

    /** VK14: Scheitert das Lösen, bleibt auch der zweite Faktor, wie er war. */
    public function test_aenderung_und_loesen_nur_gemeinsam(): void
    {
        $lea = $this->person(role: 'reader');
        $this->linkIdent($lea);
        $this->signIn('admin');
        Schema::rename(IdentityLinks::BLOCKS, 'blocks_weg');
        $this->post("/admin/benutzer/{$lea->id}/zwei-faktor-zuruecksetzen", ['with_code' => true])->assertServerError();
        Schema::rename('blocks_weg', IdentityLinks::BLOCKS);
        $this->assertNotNull($lea->refresh()->two_factor_confirmed_at);
        $this->assertDatabaseCount(Federation::TABLE, 1);
        $this->assertSame(0, $this->events('mfa.reset'));
    }

    /** VK6: nie am eigenen Konto, nicht bei geschützten Konten, nur mit frischer Bestätigung und mit dem Recht. */
    public function test_wer_nicht_loesen_und_freigeben_darf(): void
    {
        $lea = $this->person();
        $this->linkIdent($lea);
        $head = $this->person('leitung@schule.example', 'school_head');
        $this->linkIdent($head, 'fake-sub-0002');
        $admin = $this->signIn('admin');
        $this->linkIdent($admin, 'fake-sub-0003');
        foreach ([$admin, $head] as $target) {
            foreach (['loesen', 'freigeben'] as $step) {
                $this->post("/admin/benutzer/{$target->id}/ident-{$step}")->assertSessionHasErrors('ident');
            }
            $this->get("/admin/benutzer/{$target->id}")->assertInertia(fn (Assert $p) => $p->whereNot('ident.problem', null));
        }
        $this->assertSame(4, $this->events('identity.unlink_refused'));

        $this->travel(11)->minutes();
        $this->post("/admin/benutzer/{$lea->id}/ident-loesen")->assertRedirect('/admin/bestaetigen');
        $this->signIn('editor');
        $this->post("/admin/benutzer/{$lea->id}/ident-loesen")->assertForbidden();
        $this->assertDatabaseCount(Federation::TABLE, 3);
    }

    /** Auflage 1336: Eigenes Lösen sperrt nicht und hebt eine Sperre nicht auf; mit dem Konto fällt sie weg. */
    public function test_eigenes_loesen_hebt_die_sperre_nicht_auf(): void
    {
        $lea = $this->signIn('editor');
        $this->linkIdent($lea);
        $this->delete('/konto/ident')->assertRedirect('/konto/ident');
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKS);

        $this->linkIdent($lea);
        $told = 0;   // der Core behält Sperren aus Ident nur, wenn er das Lösen erfährt
        Event::listen(IdentityLinkChanged::class, function (IdentityLinkChanged $event) use ($lea, &$told): void {
            $told += $event->accountId === $lea->id && ! $event->linked ? 1 : 0;
        });
        IdentLinks::dissolve($lea);
        $this->assertSame(1, $told);
        $this->assertDatabaseCount(IdentityLinks::BLOCKS, 1);
        $this->delete('/konto/ident')->assertNotFound();
        $this->get('/konto/ident')->assertInertia(fn (Assert $p) => $p->where('state.blocked_at', today()->toDateString())->where('state.released_until', null));
        $this->assertDatabaseCount(IdentityLinks::BLOCKS, 1);

        $lea->delete();
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKS);
    }

    public function test_geschuetztes_konto_nur_per_befehl_freigeben(): void
    {
        $head = $this->person('leitung@schule.example', 'school_head');
        $lea = $this->person();
        $command = fn (User $user, array $options = ['--auftrag' => 'GR 2026-17', '--person' => 'zweite.leitung@schule.example']) => $this->artisan('registry:ident-freigeben', ['email' => $user->email] + $options);
        $other = $this->person('zweite.leitung@schule.example', 'school_head');
        $command($head)->assertFailed();   // nichts gesperrt
        $this->linkIdent($head);
        IdentLinks::dissolve($head);
        Mail::fake();

        $command($head, [])->assertFailed();
        $command($head, ['--auftrag' => 'GR 2026-17'])->assertFailed();
        $command($head, ['--auftrag' => 'GR 2026-17', '--person' => $head->email])->assertFailed();   // nie das betroffene Konto
        $other->forceFill(['disabled_at' => now()])->save();
        $command($head)->assertFailed();
        $other->forceFill(['disabled_at' => null])->save();
        $command($lea)->assertFailed();
        $head->forceFill(['ident_held' => 'delete', 'ident_held_at' => now()])->saveQuietly();
        $command($head)->assertFailed();   // die Schule hat noch nicht entschieden
        $head->forceFill(['ident_held' => null, 'ident_held_at' => null])->saveQuietly();
        $command($head)->assertSuccessful();

        $this->assertNotNull(DB::table(IdentityLinks::BLOCKS)->where('account_id', $head->id)->value('released_until'));
        $this->assertSame(1, $this->events('identity.relink_released'));
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->kind === 'ident_released' && $m->hasTo($head->email));
    }

    /** Auflage 1336: Die Freigabe endet nach 7 Tagen und mit einer Sperre des Kontos; danach braucht es eine neue. */
    public function test_freigabe_verfaellt(): void
    {
        $lea = $this->person();
        $this->linkIdent($lea);
        IdentLinks::dissolve($lea);
        $this->signIn('admin');
        $release = fn () => $this->post("/admin/benutzer/{$lea->id}/ident-freigeben")->assertSessionHasNoErrors();
        $release();
        IdentAccounts::block($lea->id);
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $lea->id, 'released_until' => null]);

        $lea->refresh()->forceFill(['disabled_at' => null])->save();
        $release();
        $this->assertNotNull(IdentLinks::state($lea)['released_until']);
        $this->post('/abmelden');
        $this->travel(8)->days();
        $this->assertNull(IdentLinks::state($lea)['released_until']);
        $this->viaIdent();
        $this->confirmLink($lea);
        $this->assertGuest();
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    /** Zweiter Faktor zurückgesetzt, während die Person verknüpft: Die Verknüpfung bleibt nicht. */
    public function test_aenderung_waehrend_des_verknuepfens(): void
    {
        $lea = $this->person();
        DB::listen(function (QueryExecuted $query) use ($lea): void {
            if (str_starts_with($query->sql, 'insert into "'.Federation::TABLE.'"')) {
                DB::table('users')->where('id', $lea->id)->update(['two_factor_confirmed_at' => null, 'two_factor_secret' => null]);
            }
        });
        $this->viaIdent();

        $this->confirmLink($lea);

        $this->assertGuest();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $lea->id]);
    }
}
