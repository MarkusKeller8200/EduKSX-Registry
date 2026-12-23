<?php

namespace Tests\Feature;

use App\Access\Ident\IdentHeld;
use App\Auth\TwoFactor;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\SendsPlatformEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\WithIdent;

/** Sperren und Löschungen aus EduKSX-Ident (#430): Wirkung und Schutzregeln. Nur erfundene Konten. */
final class IdentEventsTest extends TestCase
{
    use RefreshDatabase, SendsPlatformEvents, WithIdent;

    private function send(string $type, string $subject = 'fake-sub-0001'): TestResponse
    {
        return $this->postPlatformEvent($type, ['user_id' => (string) Str::uuid7(), 'subject' => $subject]);
    }

    private function linked(string $role = 'editor', string $subject = 'fake-sub-0001'): User
    {
        $user = User::factory()->role($role)->withTwoFactor()->create();
        $this->linkIdent($user, $subject);

        return $user;
    }

    private function held(): int
    {
        return DB::table('security_events')->where('action', IdentHeld::ACTION)->count();
    }

    public function test_sperre_beendet_sitzungen_und_ist_wiederholbar(): void
    {
        Mail::fake();
        config(['session.driver' => 'database']);
        $user = $this->linked();
        $user->forceFill(['subject_access_at' => now()])->save();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->send('ident.user.disabled')->assertNoContent();
        $first = $user->fresh()?->disabled_at;
        $this->travel(5)->minutes();
        $this->send('ident.user.disabled')->assertNoContent();

        $this->assertNotNull($first);
        $this->assertEquals($first, $user->fresh()?->disabled_at);
        $this->assertNull($user->fresh()?->subject_access_at);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertSame(1, DB::table('security_events')->where('action', 'account.disabled')->count());
        Mail::assertQueued(AccountNoticeMail::class, 1);
        $this->assertSame(0, $this->held());
    }

    /** Auflage 1295: Eine gemeldete Löschung sperrt das Konto und bleibt offen; gelöscht wird nichts. */
    public function test_loeschung_sperrt_und_wird_zurueckgehalten(): void
    {
        $user = $this->linked();

        $this->send('ident.user.deleted')->assertStatus(500);
        $this->send('ident.user.deleted')->assertStatus(500);

        $this->assertFalse($user->fresh()?->isActive());
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $user->id]);
        $this->assertSame(1, $this->held(), 'ein Eintrag je Konto, Art und Tag');
        $this->assertSame([$user->id => IdentHeld::DELETE], IdentHeld::open());
        $this->signIn('admin');
        $this->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('ident.2.name', 'Gemeldete Löschungen')->has('ident', 4));
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('account.ident_held', 'delete'));

        // wieder entsperrt: die Anzeige sagt nicht mehr «gesperrt»
        $user->forceFill(['disabled_at' => null])->save();
        $this->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('ident.2.name', 'Gelöscht, hier noch aktiv')->has('ident', 4));
    }

    public function test_unbekannte_kennung_hat_keine_wirkung(): void
    {
        $user = $this->linked();

        $this->send('ident.user.deleted', 'andere-kennung')->assertNoContent();

        $this->assertTrue($user->fresh()?->isActive());
    }

    public function test_letztes_konto_der_administration_bleibt_und_wird_gemeldet(): void
    {
        $admin = $this->linked('admin');

        $this->send('ident.user.disabled')->assertStatus(500);

        $this->assertTrue($admin->fresh()?->isActive());
        $this->assertSame([$admin->id => IdentHeld::LOCK], IdentHeld::open());

        $other = User::factory()->role('admin')->withTwoFactor()->create();
        $this->actingAs($other)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get('/admin/benutzer')->assertInertia(fn (Assert $p) => $p->where('users', fn ($users): bool => collect($users)->firstWhere('id', $admin->id)['ident_held'] === IdentHeld::LOCK));
        $this->send('ident.user.disabled')->assertNoContent();
        $this->assertFalse($admin->fresh()?->isActive());
        $this->assertSame([], IdentHeld::open());

        // war es seit der Meldung gesperrt, bleibt sie nach dem Entsperren erledigt
        $admin->fresh()?->forceFill(['disabled_at' => null])->save();
        $this->assertSame([], IdentHeld::open());
    }

    public function test_geloeschtes_letztes_konto_der_administration_steht_als_noch_aktiv(): void
    {
        $admin = $this->linked('admin');

        $this->send('ident.user.deleted')->assertStatus(500);

        $this->assertTrue($admin->fresh()?->isActive());
        $this->actingAs($admin)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('ident.2.name', 'Gelöscht, hier noch aktiv')->where('ident.2.status', 'error')->has('ident', 4));
    }

    /** Sperren wirken auch bei Konten, die sich nicht mehr über Ident anmelden dürfen (Auflage 1302). */
    public function test_sperre_wirkt_ohne_zweiten_faktor(): void
    {
        $user = User::factory()->role('editor')->create();
        $this->linkIdent($user);

        $this->send('ident.user.disabled')->assertNoContent();

        $this->assertFalse($user->fresh()?->isActive());
    }
}
