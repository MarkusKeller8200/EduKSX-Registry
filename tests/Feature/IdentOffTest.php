<?php

namespace Tests\Feature;

use App\Models\User;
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
