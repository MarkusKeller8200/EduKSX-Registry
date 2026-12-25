<?php

namespace Tests\Feature;

use App\Access\Ident\IdentConnection;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\SendsPlatformEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Ab Werk bleibt die Anbindung an EduKSX-Ident aus (#430). */
final class IdentOffTest extends TestCase
{
    use RefreshDatabase, SendsPlatformEvents;

    private function link(User $user): void
    {
        DB::table(Federation::TABLE)->insert(['id' => (string) Str::uuid7(), 'issuer' => 'https://ident.eduksx.example', 'subject' => '4711', 'account_id' => $user->id, 'linked_at' => now()]);
    }

    public function test_kein_knopf_keine_route_keine_seite(): void
    {
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('ident', false));
        $this->get('/anmelden/extern/ident')->assertNotFound();
        $user = $this->signIn('admin');
        $this->get('/konto/ident')->assertNotFound();
        $this->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('ident.0.text', 'ausgeschaltet')->where('ident.1.text', 'ausgeschaltet')->where('auth.ident', false));

        // eine bestehende Verknüpfung lässt sich weiter ansehen und lösen
        $this->link($user);
        $this->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('ident.1.status', 'error'));
        $this->get('/konto/ident')->assertOk();
        $this->delete('/konto/ident')->assertRedirect('/');
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    /** Anbindung während der Sitzung ausgeschaltet: Lösen meldet ab und bleibt in der Registry. */
    public function test_loesen_aus_einer_sitzung_ueber_ident(): void
    {
        $this->link($this->signIn('editor'));

        $this->withSession([Federation::SESSION_PROVIDER => 'ident'])->delete('/konto/ident')->assertRedirect('/anmelden')->assertSessionHas('status');

        $this->assertGuest();
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    /** Ident meldet Sperren an eine Adresse; mit mehreren Schulen in einer Datenbank bleibt die Anbindung darum aus. */
    public function test_mit_mehreren_schulen_bleibt_die_anbindung_aus(): void
    {
        $environment = [
            'EDUKSX_AUTH_LOCAL' => 'true', 'EDUKSX_IDENT_ISSUER' => 'https://ident.eduksx.example', 'EDUKSX_IDENT_CLIENT_ID' => 'fake-client-1',
            'REGISTRY_TENANTS' => 'a.example='.Str::uuid7().',b.example='.Str::uuid7(),
        ];
        $before = array_intersect_key($_ENV, $environment);
        try {
            foreach ($environment as $name => $value) {
                $_ENV[$name] = $_SERVER[$name] = $value;
            }
            $this->assertFalse((require config_path('eduksx.php'))['federation']['routes']);
            unset($_ENV['REGISTRY_TENANTS'], $_SERVER['REGISTRY_TENANTS']);
            $this->assertTrue((require config_path('eduksx.php'))['federation']['routes']);
            foreach (['off', 'no', 'false', '0', ''] as $off) {   // wie im Core (EduKSX-Core #512)
                $_ENV['EDUKSX_AUTH_LOCAL'] = $_SERVER['EDUKSX_AUTH_LOCAL'] = $off;
                $this->assertFalse((require config_path('eduksx.php'))['federation']['routes'], $off);
            }
        } finally {
            foreach (array_keys($environment) as $name) {
                unset($_ENV[$name], $_SERVER[$name]);
            }
            foreach ($before as $name => $value) {
                $_ENV[$name] = $_SERVER[$name] = $value;
            }
        }
    }

    /** Auflage 1378: Mit einem ungültigen Aussteller bleibt das Sperren, Lösen und Löschen möglich. */
    public function test_ungueltig_eingerichtet_gilt_als_ausgeschaltet(): void
    {
        config(['eduksx.federation.routes' => true, 'eduksx.federation.ident_provider' => 'ident', 'eduksx.federation.providers' => [
            'ident' => ['kind' => 'generic', 'issuer' => 'http://ident.eduksx.example', 'client_id' => 'fake-client-1', 'scopes' => ['openid'], 'second_factor' => false, 'label' => 'EduKSX-Ident'],
        ]]);
        IdentConnection::dropInvalid();
        $this->assertFalse(Federation::enabled());
        $this->assertSame([], config('eduksx.federation.providers'));
        $this->signIn('admin');
        $this->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('ident.0.status', 'error'));

        $user = User::factory()->withTwoFactor()->create();
        $this->link($user);
        AccessState::record(Organization::id(), AccessState::ACCOUNT, 'locked', $user->id);
        $this->assertTrue(AccessState::isBlocked(Organization::id(), AccessState::ACCOUNT, $user->id));
        $user->update(['email' => 'neue.adresse@schule.example']);
        $this->assertDatabaseMissing(Federation::TABLE, ['account_id' => $user->id]);

        $this->link($user);
        $user->delete();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    public function test_ereignisse_werden_nur_mit_verknuepfungen_abgewiesen(): void
    {
        $this->link(User::factory()->withTwoFactor()->create());
        $data = ['user_id' => (string) Str::uuid7(), 'subject' => '4711'];

        $this->postPlatformEvent('ident.user.disabled', $data)->assertStatus(500);
        $this->assertDatabaseEmpty('received_events');

        DB::table(Federation::TABLE)->delete();
        $this->postPlatformEvent('ident.user.disabled', $data)->assertNoContent();
    }
}
