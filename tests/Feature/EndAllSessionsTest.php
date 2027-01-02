<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Access\PasswordLinks;
use App\Auth\TwoFactor;
use App\Models\AccessLink;
use App\Models\User;
use App\Transition\Access\OneTimeCodes;
use App\Transition\Calendar\ScheduleSubscriptions;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Notfall (#408): registry:sitzungen-beenden meldet alle ab, ohne Personendaten in Ausgabe und Protokoll. */
final class EndAllSessionsTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['session.driver' => 'database', 'session.encrypt' => false]);
    }

    /** @param  array<string, mixed>  $payload */
    private function addSession(?string $userId, array $payload = []): string
    {
        $id = Str::random(40);
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'ip_address' => '192.0.2.1', 'user_agent' => 'Test',
            'payload' => base64_encode((string) json_encode($payload)), 'last_activity' => time(),
        ]);

        return $id;
    }

    private function run_(string $reason = 'Vorfall 2026-01'): int
    {
        return Artisan::call('registry:sitzungen-beenden', ['--ausfuehren' => true, '--grund' => $reason]);
    }

    public function test_vorschau_und_ungueltiger_grund_aendern_nichts(): void
    {
        $user = User::factory()->role('admin')->create();
        $this->addSession($user->id);
        $this->addSession(null);

        $this->assertSame(0, Artisan::call('registry:sitzungen-beenden'));
        $this->assertStringContainsString('2 Sitzungen, davon 1 mit Konto', Artisan::output());
        foreach (['', 'Max Muster', 'max@schule.example 1'] as $reason) {
            $this->assertSame(1, $this->run_($reason), $reason);
        }
        $this->assertSame(2, DB::table('sessions')->count());
        $this->assertFalse(DB::table('security_events')->where('action', 'system.sessions_ended')->exists());
    }

    public function test_beendet_alle_sitzungen_ohne_personendaten(): void
    {
        $user = User::factory()->role('admin')->create();
        $this->addSession($user->id);
        $this->addSession(null);
        ScheduleSubscriptions::create($user);

        $this->assertSame(0, $this->run_());
        $output = Artisan::output();
        $this->assertStringContainsString('2 Sitzungen beendet', $output);
        $this->assertSame(0, DB::table('sessions')->count());
        $this->assertSame(0, DB::table('calendar_subscriptions')->count());

        $event = DB::table('security_events')->where('action', 'system.sessions_ended')->sole();
        $this->assertSame(['count' => 2, 'password_links' => 0, 'calendar_subscriptions' => 1], json_decode((string) $event->details, true));
        $this->assertSame('Vorfall 2026-01', $event->reason);
        foreach ([$output, (string) json_encode($event)] as $text) {
            $this->assertStringNotContainsString($user->id, $text);
            $this->assertStringNotContainsString($user->email, $text);
            $this->assertStringNotContainsString('192.0.2.1', $text);
        }
        $this->assertTrue(SecurityLog::verify()['valid']);
    }

    public function test_angemeldeter_browser_muss_sich_neu_anmelden(): void
    {
        $user = User::factory()->role('admin')->withTwoFactor()->create();
        $id = $this->addSession($user->id, [
            Auth::guard('web')->getName() => $user->id, TwoFactor::SESSION_CONFIRMED => now()->getTimestamp(),
        ]);
        $open = function () use ($id): TestResponse {
            Auth::forgetGuards();
            $this->app?->forgetInstance('session');
            $this->app?->forgetInstance('session.store');
            $this->app?->forgetInstance(StartSession::class);

            return $this->withCredentials()->withCookie((string) config('session.cookie'), $id)->get('/verwaltung/schulen');
        };

        $open()->assertOk();
        $this->run_('Übung');   // Umlaut und keine Ziffer: abgelehnt
        $open()->assertOk();
        $this->assertSame(0, $this->run_('A12'));
        $open()->assertRedirect(route('login'));
    }

    public function test_nur_offene_passwort_links_werden_ungueltig(): void
    {
        $admin = $this->signIn('admin');
        $accounts = app(AccountAdministration::class);
        $make = function (string $email): User {
            $user = User::factory()->role('reader')->create(['email' => $email]);
            $user->forceFill(['last_login_on' => null])->save();

            return $user;
        };
        $invited = $make('eingeladen@schule.example');
        $accounts->resendInvitation($this->requestOf($admin), $invited);
        $link = AccountAdministration::passwordLink($invited->refresh());

        $done = $make('gesetzt@schule.example');
        $accounts->resendInvitation($this->requestOf($admin), $done);
        $this->post(AccountAdministration::passwordLink($done->refresh()), [
            'password' => 'Erfunden-Lang-4711-Satz', 'password_confirmation' => 'Erfunden-Lang-4711-Satz',
        ])->assertRedirect(route('login'));

        Auth::logout();   // der Befehl läuft ohne angemeldete Person
        $this->assertSame(0, Artisan::call('registry:konto-anlegen', ['email' => 'befehl@schule.example', '--rolle' => 'reader']));
        $command = User::query()->where('email', 'befehl@schule.example')->sole();
        $kept = [$done->refresh()->password, $command->password];

        $this->get($link)->assertOk();
        $this->assertSame(0, $this->run_());
        $this->assertStringContainsString('1 offene Passwort-Links', Artisan::output());
        $this->get($link)->assertForbidden();
        $this->assertSame($kept, [$done->refresh()->password, $command->refresh()->password]);
    }

    public function test_link_aus_erinnerung_und_neu_gesetztes_passwort_per_befehl(): void
    {
        $admin = $this->signIn('admin');
        $user = User::factory()->role('reader')->create(['email' => 'erinnert@schule.example']);
        $marked = fn (bool $link): string => SecurityLog::record('delivery.reminded', null, ['user_id' => $user->id, 'password_link' => $link], null, new Actor('user', $admin->id));
        // Erinnerung mit Link, danach mit dem bisherigen Passwort angemeldet: Der Link gilt weiter
        $marked(true);
        $user->forceFill(['last_login_on' => now()])->save();
        $this->assertSame([$user->id], PasswordLinks::open());
        SecurityLog::record('password.set', null, ['user_id' => $user->id], null, new Actor('user', $user->id));
        $marked(false);
        $this->assertSame([], PasswordLinks::open());

        // Einladung, danach neues Passwort über den Befehl: Das bekannte Passwort bleibt
        $user->forceFill(['last_login_on' => null])->save();
        app(AccountAdministration::class)->resendInvitation($this->requestOf($admin), $user);
        $this->assertSame([$user->id], PasswordLinks::open());
        Auth::logout();
        $this->assertSame(0, Artisan::call('registry:konto-anlegen', ['email' => $user->email, '--rolle' => 'reader', '--zuruecksetzen' => true]));
        $this->assertSame([], PasswordLinks::open());
    }

    public function test_alter_eintrag_ohne_angabe_gilt_als_offen_und_neues_passwort_bleibt(): void
    {
        $admin = $this->signIn('admin');
        $user = User::factory()->role('reader')->create();
        // Eintrag von vor #408: ohne die Angabe password_link
        SecurityLog::record('delivery.reminded', null, ['user_id' => $user->id], null, new Actor('user', $admin->id));
        $this->assertSame([$user->id], PasswordLinks::open());

        // Während des Widerrufs setzt die Person ihr Passwort: Es wird nicht überschrieben
        $new = null;
        DB::listen(function (QueryExecuted $query) use (&$new, $user): void {
            if ($new === null && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'security_events')) {
                $new = Hash::make('Neues-Passwort-2026');
                DB::table('users')->where('id', $user->id)->update(['password' => $new]);
            }
        });
        $this->assertSame(0, PasswordLinks::revokeOpen());
        $this->assertNotNull($new);
        $this->assertSame($new, $user->refresh()->password);
        $this->assertSame(1, PasswordLinks::revokeOpen());
    }

    public function test_teilfehler_wird_gemeldet_und_protokolliert(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->markTestSkipped('PostgreSQL bricht nach dem Fehler die Transaktion des Tests ab.');
        }
        $this->addSession(null);
        Schema::rename('one_time_codes', 'one_time_codes_weg');

        $this->assertSame(1, $this->run_());
        $this->assertStringContainsString('Befehl wiederholen', Artisan::output());
        $this->assertSame(0, DB::table('sessions')->count());
        $event = DB::table('security_events')->where('action', 'system.sessions_ended')->sole();
        $this->assertSame(['one_time_codes'], json_decode((string) $event->details, true)['failed']);
    }

    public function test_offene_einmalcodes_gelten_nicht_mehr(): void
    {
        $this->createClassWithStudents();
        $this->signIn('editor');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/einladungen', ['teacher_id' => $this->teacher->id])->assertRedirect();
        $link = AccessLink::query()->firstOrFail();
        app(OneTimeCodes::class)->send($link);
        $this->assertTrue(DB::table('one_time_codes')->whereNull('consumed_at')->exists());

        $this->assertSame(0, $this->run_());
        $this->assertFalse(DB::table('one_time_codes')->whereNull('consumed_at')->exists());
        $this->assertNull($link->refresh()->revoked_at, 'der Zugangslink bleibt');
    }

    public function test_ohne_datenbank_sitzungen_bricht_der_befehl_ab(): void
    {
        config(['session.driver' => 'file']);

        $this->assertSame(1, $this->run_());
        $this->assertStringContainsString('nichts beendet', Artisan::output());
    }
}
