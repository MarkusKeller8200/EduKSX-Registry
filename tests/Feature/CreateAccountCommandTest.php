<?php

namespace Tests\Feature;

use App\Access\AccountLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Befehl registry:konto-anlegen (Entscheid U6): einmaliges Passwort, TOTP beim ersten Anmelden. Erfundene Adressen.
 */
final class CreateAccountCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_konto_wird_mit_einmaligem_passwort_angelegt(): void
    {
        $exit = Artisan::call('registry:konto-anlegen', ['email' => 'Verwaltung.Test@Example.org', '--rolle' => 'editor', '--name' => 'Verwaltung Test']);
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $user = User::query()->where('email', 'verwaltung.test@example.org')->firstOrFail();
        $this->assertSame('editor', $user->role);
        $this->assertSame('Verwaltung Test', $user->name);
        $this->assertFalse($user->hasTwoFactor());

        $this->assertMatchesRegularExpression('/Einmaliges Passwort \(wird nur jetzt angezeigt\): (\S+)/', $output);
        preg_match('/Einmaliges Passwort \(wird nur jetzt angezeigt\): (\S+)/', $output, $m);
        $this->assertGreaterThanOrEqual(15, strlen($m[1]));
        $this->assertTrue(Hash::check($m[1], $user->password));
        $this->assertTrue(DB::table('security_events')->where('action', 'account.created')->exists());
    }

    public function test_vorgabe_ist_die_rolle_reader(): void
    {
        Artisan::call('registry:konto-anlegen', ['email' => 'leserin@example.org']);

        $this->assertSame('reader', User::query()->where('email', 'leserin@example.org')->value('role'));
    }

    public function test_fachrollen_nur_mit_auftragsreferenz(): void
    {
        // Auflage 84: sensible Rollen nur mit Referenz des schriftlichen Auftrags
        $this->assertSame(1, Artisan::call('registry:konto-anlegen', ['email' => 'sl@example.org', '--rolle' => 'school_head']));
        $this->assertSame(0, User::query()->count());

        $this->assertSame(0, Artisan::call('registry:konto-anlegen', ['email' => 'sl@example.org', '--rolle' => 'school_head', '--auftrag' => 'SB-2026-17']));
        $this->assertSame(0, Artisan::call('registry:konto-anlegen', ['email' => 'shp@example.org', '--rolle' => 'special_needs', '--auftrag' => 'SB-2026-18']));
        $this->assertSame(1, Artisan::call('registry:konto-anlegen', ['email' => 'sek@example.org', '--rolle' => 'secretariat']));
        $this->assertSame(0, Artisan::call('registry:konto-anlegen', ['email' => 'sek@example.org', '--rolle' => 'secretariat', '--auftrag' => 'SB-2026-19']));
        $this->assertSame('secretariat', User::query()->where('email', 'sek@example.org')->value('role'));

        $this->assertSame('school_head', User::query()->where('email', 'sl@example.org')->value('role'));
        $this->assertSame('special_needs', User::query()->where('email', 'shp@example.org')->value('role'));
        $this->assertTrue(DB::table('security_events')->where('action', 'account.created')->where('reason', 'like', '%SB-2026-17%')->exists());
    }

    public function test_zuruecksetzen_auf_sensible_rolle_nur_mit_auftrag_und_protokoll(): void
    {
        $user = User::factory()->role('editor')->create(['email' => 'konto@example.org']);

        $this->assertSame(1, Artisan::call('registry:konto-anlegen', ['email' => 'konto@example.org', '--rolle' => 'special_needs', '--zuruecksetzen' => true]));
        $this->assertSame('editor', $user->refresh()->role);

        $this->assertSame(0, Artisan::call('registry:konto-anlegen', ['email' => 'konto@example.org', '--rolle' => 'special_needs', '--zuruecksetzen' => true, '--auftrag' => 'SB-2026-19']));
        $this->assertSame('special_needs', $user->refresh()->role);
        $event = DB::table('security_events')->where('action', 'roles.changed')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('SB-2026-19', (string) $event->reason);
        $this->assertSame($user->id, AccountLog::accountOf($event));
        $this->assertStringNotContainsString('konto@example.org', (string) $event->details);
    }

    public function test_unbekannte_rolle_und_ungueltige_adresse_werden_abgelehnt(): void
    {
        $this->assertSame(1, Artisan::call('registry:konto-anlegen', ['email' => 'test@example.org', '--rolle' => 'superuser']));
        $this->assertSame(1, Artisan::call('registry:konto-anlegen', ['email' => 'keine-adresse']));
        $this->assertSame(0, User::query()->count());
    }

    public function test_bestehendes_konto_nur_mit_zuruecksetzen(): void
    {
        $user = User::factory()->withTwoFactor()->create(['email' => 'admin@example.org']);
        $oldHash = $user->password;

        $this->assertSame(1, Artisan::call('registry:konto-anlegen', ['email' => 'admin@example.org']));
        $this->assertSame($oldHash, $user->refresh()->password);

        $this->assertSame(0, Artisan::call('registry:konto-anlegen', ['email' => 'admin@example.org', '--rolle' => 'admin', '--zuruecksetzen' => true]));
        $user->refresh();
        $this->assertNotSame($oldHash, $user->password);
        $this->assertTrue($user->hasTwoFactor(), 'den zweiten Faktor setzt nur eduksx:zweiter-faktor zurück (#532)');
        $this->assertNotNull($user->password_set_by_other_at);
        $this->assertTrue(DB::table('security_events')->where('action', 'password.reset')->exists());
        $this->assertFalse(DB::table('security_events')->where('action', 'mfa.reset')->exists());
    }
}
