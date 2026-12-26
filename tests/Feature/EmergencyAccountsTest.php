<?php

namespace Tests\Feature;

use App\Access\AuditHoldArea;
use App\Access\EmergencyAccounts;
use App\Access\Ident\IdentAccounts;
use App\Access\Ident\IdentLogin;
use App\Access\RoleModel;
use App\Http\Middleware\EmergencyAccountOnly;
use App\Models\User;
use EduKSX\Core\Access\AccessManifest;
use EduKSX\Core\Access\AssignmentRefused;
use EduKSX\Core\Access\EmergencyAccountSetup;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\AuthMode;
use EduKSX\Core\Federation\EmergencyAccess;
use EduKSX\Core\Federation\EmergencyNoticeMail;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\Identity;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use LogicException;
use RuntimeException;
use Tests\Concerns\EmergencyFixtures;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Zwei Notfallkonten für den Ausfall von EduKSX-Ident (#432 R21, Plan 432 Abschnitt 9), geführt vom Core (#531). */
final class EmergencyAccountsTest extends TestCase
{
    use EmergencyFixtures, RefreshDatabase, RoleModelFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->emergencyContacts();
    }

    private function mailed(string $event, int $times = 2): void
    {
        Mail::assertQueued(EmergencyNoticeMail::class, $times);
        Mail::assertQueued(EmergencyNoticeMail::class, fn (EmergencyNoticeMail $mail): bool => $mail->event === $event && $mail->hasTo('aufsicht@schule.example'));
    }

    public function test_befehl_legt_das_konto_erst_mit_richtigem_code_an(): void
    {
        $this->switchOn();
        $this->artisan('eduksx:notfallkonto', ['aktion' => 'anlegen', 'nummer' => 1, '--auftrag' => self::EMERGENCY_ORDER])
            ->expectsQuestion('Code aus der App', '000000')->expectsQuestion('Code aus der App', 'abc')->expectsQuestion('Code aus der App', null)
            ->expectsOutputToContain('nichts gespeichert')->assertFailed();
        $this->assertDatabaseMissing('users', ['emergency_no' => 1]);
        Mail::assertNothingQueued();
    }

    public function test_befehl_verlangt_voraussetzungen(): void
    {
        $run = fn (array $arguments) => $this->artisan('eduksx:notfallkonto', $arguments + ['aktion' => 'anlegen', 'nummer' => 1, '--auftrag' => self::EMERGENCY_ORDER]);
        try {
            $this->emergency();
            $this->fail('Ohne neues Rollenmodell angelegt.');
        } catch (AssignmentRefused $e) {
            $this->assertStringContainsString('nur im neuen Rollenmodell', $e->problems[0]);
        }
        $this->assertSame(0, User::query()->whereNotNull('emergency_no')->count());
        $this->switchOn();
        $run(['nummer' => 3])->expectsOutputToContain('1 oder 2')->assertFailed();
        $run(['--auftrag' => ''])->expectsOutputToContain('--auftrag')->assertFailed();
        $run(['--auftrag' => 'Beschluss'])->expectsOutputToContain('--auftrag')->assertFailed();
        $run(['--no-interaction' => true])->expectsOutputToContain('Eingabe am Bildschirm')->assertFailed();
        $run(['aktion' => 'sperren'])->expectsOutputToContain('besteht nicht')->assertFailed();
        $this->emergencyContacts('betrieb@schule.example,Betrieb@schule.example');
        $run([])->expectsOutputToContain('zwei verschiedene Funktionsadressen')->assertFailed();
        $this->assertSame(0, User::query()->whereNotNull('emergency_no')->count());
    }

    public function test_anlegen_gibt_genau_ein_recht_und_meldet_es(): void
    {
        $this->switchOn();
        $access = EmergencyAccountSetup::credentials(1);
        $user = $this->emergency(1, $access);
        $this->mailed('created');
        $this->assertTrue(EmergencyAccounts::problem(1) === null);
        $this->assertFalse(EmergencyAccounts::ready());
        $this->emergency(2);
        $this->assertTrue(EmergencyAccounts::ready());
        $this->assertNotContains(true, RoleModel::map($user));
        $this->assertNull($user->two_factor_recovery_codes);

        $rows = json_encode([DB::table('security_events')->get(), DB::table('data_changes')->get()]);
        foreach (['login', 'password', 'secret'] as $key) {
            $this->assertStringNotContainsString((string) $access[$key], (string) $rows, $key);
        }
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.created', 'reason' => self::EMERGENCY_ORDER]);
    }

    public function test_datenbank_erzwingt_zwei_konten_mit_zweitem_faktor(): void
    {
        foreach ([
            ['role' => 'admin', 'emergency_no' => 1],
            ['role' => 'emergency'],
            ['role' => 'emergency', 'emergency_no' => 3],
            ['role' => 'emergency', 'emergency_no' => 1, 'two_factor_confirmed_at' => null],
        ] as $values) {
            $user = User::factory()->withTwoFactor()->make()->forceFill($values);
            try {
                DB::transaction(fn () => $user->save());
                $this->fail('Zulässig: '.json_encode($values));
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_anmeldung_wird_protokolliert_gemeldet_und_fuehrt_auf_die_eigene_seite(): void
    {
        $this->switchOn();
        $access = EmergencyAccountSetup::credentials(1);
        $user = $this->emergency(1, $access);
        Mail::fake();
        $this->get('/verwaltung/runden');   // vorher gewünschte Adresse zählt nicht
        $this->post('/anmelden', ['email' => $access['login'], 'password' => $access['password']])->assertRedirect(route('login.code'));
        $this->post('/anmelden/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/anmelden/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->mailed('code_failed');   // gedrosselt
        $this->post('/anmelden/code', ['code' => Totp::code($access['secret'])])->assertRedirect(route('emergency.show'));
        $this->assertAuthenticatedAs($user);
        $this->mailed('login', 4);
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.login', 'actor_id' => $user->id]);

        $this->get('/notfall')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('notfall')
            ->where('allowed', true)->where('local', true)->has('checks', 1)->where('auth.can', fn ($can): bool => ! collect($can)->contains(true)));
        $this->post('/notfall/pruefen')->assertRedirect(route('emergency.show'))->assertSessionHas('ident_reachable', false);
    }

    public function test_jede_andere_adresse_ist_gesperrt(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->switchOn();
        $this->login($this->emergency());
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! in_array('web', $route->gatherMiddleware(), true) || ! in_array('GET', $route->methods(), true) || $route->named(...EmergencyAccountOnly::OPEN)
                || str_contains($route->uri(), 'fallbackPlaceholder')) {
                continue;
            }
            $uri = '/'.ltrim((string) preg_replace('/\{[^}]+\}/', '0192f000-0000-7000-8000-000000000001', $route->uri()), '/');
            $response = $this->get($uri);
            $this->assertContains($response->getStatusCode(), [303, 404], $uri);
            if ($response->getStatusCode() === 303) {
                $this->assertSame(route('emergency.show'), $response->headers->get('Location'), $uri);
            }
            $checked++;
        }
        $this->assertGreaterThan(80, $checked);
        $this->getJson('/verwaltung/runden')->assertForbidden();
        $this->post('/verwaltung/runden')->assertRedirect(route('emergency.show'));
    }

    public function test_andere_konten_sehen_die_seite_und_die_konten_nicht(): void
    {
        $this->switchOn();
        $user = $this->emergency();
        $this->login($this->account('org_admin'));
        $this->get('/notfall')->assertNotFound();
        $this->get('/admin/benutzer')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('users', 1));
        $this->get('/admin/benutzer/'.$user->id)->assertNotFound();
        $this->assertFalse(AuditHoldArea::eligible($user));
        $this->assertFalse(IdentLogin::eligible($user));
        $this->assertFalse((new IdentAccounts)->emergencyAccountsReady());
        $this->artisan('registry:konto-anlegen', ['email' => $user->email, '--zuruecksetzen' => true])->expectsOutputToContain('eduksx:notfallkonto')->assertFailed();
        $this->assertTrue($user->fresh()?->hasTwoFactor());
    }

    public function test_sitzung_endet_nach_15_minuten(): void
    {
        $this->switchOn();
        $this->login($this->emergency());
        $this->get('/hilfe')->assertOk();
        $this->travel(16)->minutes();
        $this->get('/hilfe')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_zuruecksetzen_sperren_und_entfernen_entziehen_die_bisherige_rolle(): void
    {
        $this->switchOn();
        $user = $this->emergency();
        $before = DB::table('access_platform_assignments')->where('subject', $user->id)->value('id');
        $new = $this->emergency();
        $this->assertSame($user->id, $new->id);
        $this->assertNotSame($user->email, $new->email);
        $this->assertDatabaseHas('access_platform_assignments', ['id' => $before, 'state' => 'revoked']);
        $this->assertTrue(EmergencyAccounts::problem(1) === null);

        $this->artisan('eduksx:notfallkonto', ['aktion' => 'sperren', 'nummer' => 1, '--auftrag' => self::EMERGENCY_ORDER])->assertSuccessful();
        $this->assertFalse(EmergencyAccounts::problem(1) === null);
        $new->forceFill(['disabled_at' => null])->save();   // wie nach einer Wiederherstellung
        $this->assertFalse(EmergencyAccounts::problem(1) === null);
        $this->login($new);
        $this->get('/notfall')->assertInertia(fn (AssertableInertia $page) => $page->where('allowed', false)->where('checks', []));

        $this->artisan('eduksx:notfallkonto', ['aktion' => 'entfernen', 'nummer' => 1, '--auftrag' => self::EMERGENCY_ORDER])->expectsConfirmation('Notfallkonto 1 endgültig entfernen?', 'yes')->assertSuccessful();
        $this->assertDatabaseMissing('users', ['id' => $new->id]);
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.removed', 'reason' => self::EMERGENCY_ORDER]);
        Mail::assertQueued(EmergencyNoticeMail::class, 8);
    }

    /** Ein geöffneter Umschlag lässt sich auch nach dem Rückweg sperren. */
    public function test_sperren_geht_auch_ohne_neues_rollenmodell(): void
    {
        $this->switchOn();
        $user = $this->emergency();
        $this->stage(RoleModel::OFF);
        try {
            EmergencyAccountSetup::remove(1, $user, self::EMERGENCY_ORDER);
            $this->fail('Entfernt, obwohl die Rolle bestehen bliebe.');
        } catch (LogicException) {
            $this->assertTrue($user->refresh()->isActive());
        }
        $this->artisan('eduksx:notfallkonto', ['aktion' => 'sperren', 'nummer' => 1, '--auftrag' => self::EMERGENCY_ORDER])->expectsOutputToContain('nicht entziehen')->assertSuccessful();
        $this->assertFalse($user->fresh()?->isActive());
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.locked']);
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.role_kept']);
    }

    public function test_gescheiterte_zustellung_und_fehlende_adresse_stehen_im_protokoll(): void
    {
        (new EmergencyNoticeMail('login', 1, now()->toIso8601String()))->failed(new RuntimeException('Versand gestört'));
        $this->assertSame(1, DB::table('security_events')->where('action', 'breakglass.notice_failed')->count());
        $this->switchOn();
        $user = $this->emergency();
        $this->emergencyContacts('betrieb@schule.example');
        AuthMode::localLoginSucceeded($user);
        $this->assertSame(2, DB::table('security_events')->where('action', 'breakglass.notice_failed')->count());
        Mail::assertQueued(EmergencyNoticeMail::class, 3);
    }

    public function test_stoerung_beim_versand_haelt_die_anmeldung_nicht_auf(): void
    {
        $this->switchOn();
        $user = $this->emergency();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Versand gestört'));
        AuthMode::localLoginSucceeded($user);
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.login']);
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.notice_failed']);
    }

    public function test_meldung_nennt_nur_ereignis_zeit_instanz_und_nummer(): void
    {
        config(['app.url' => 'https://registry.schule.example']);
        foreach (EmergencyAccess::EVENTS as $event) {
            $html = (new EmergencyNoticeMail($event, 2, '2026-12-23T10:00:00+01:00'))->render();
            $this->assertStringContainsString('otfallkonto 2', $html, $event);
            $this->assertStringContainsString('23.12.2026, 10:00 Uhr', $html, $event);
            $this->assertStringContainsString('registry.schule.example', $html, $event);
            $this->assertStringNotContainsString('href="https://registry.schule.example', $html, $event);
        }
    }

    public function test_stand_unter_system_und_status(): void
    {
        $this->assertNull(EmergencyAccounts::check());
        $this->switchOn();
        $this->assertSame('warning', EmergencyAccounts::check()['status']);
        $this->artisan('eduksx:notfallkonto', ['aktion' => 'status'])->assertFailed();
        $this->emergency(1);
        $this->emergency(2);
        $this->assertSame('ok', EmergencyAccounts::check()['status']);
        $this->artisan('eduksx:notfallkonto', ['aktion' => 'status'])->expectsOutputToContain('Notfallkonto 2: bereit')
            ->expectsOutputToContain('Umschalten des Anmeldemodus noch nicht')->assertFailed();   // solange #28 fehlt
    }

    /** `hybrid` ändert für die Schule nichts: Nur ein Recht gehört zur Plattform, nur eine Rolle nennt es. */
    public function test_manifest_trennt_schule_und_plattform(): void
    {
        $manifest = config('access.core');
        $this->assertSame([], AccessManifest::problems($manifest));
        $platform = array_keys(array_filter($manifest['abilities'], fn (array $ability): bool => $ability['context'] === 'platform'));
        $this->assertSame([EmergencyAccounts::ABILITY], $platform);
        $this->assertSame([EmergencyAccounts::ROLE], array_keys(array_filter($manifest['roles'], fn (array $role): bool => in_array(EmergencyAccounts::ABILITY, $role, true))));
        $this->assertNotContains(EmergencyAccounts::ROLE, array_merge(...array_values($manifest['function_roles'])));
    }

    /** Zugang und Verknüpfung über Ident bleiben zu, und nie trifft ein Aufruf das Konto einer Person. */
    public function test_schnittstelle_schuetzt_notfallkonten_und_personen(): void
    {
        $this->switchOn();
        $access = EmergencyAccountSetup::credentials(1);
        $user = $this->emergency(1, $access);
        $accounts = new IdentAccounts;
        $this->assertTrue(Hash::check($access['password'], $user->password));
        $this->assertFalse($accounts->verifyPassword($user, $access['password']));
        $this->assertFalse($accounts->isLocked($user));
        $this->assertFalse($accounts->mayManageLinks($this->account('org_admin'), $user));
        try {
            $accounts->login(request(), $user, new Identity(provider: IdentLogin::PROVIDER, issuer: 'https://ident.example', subject: 'fremd'));
            $this->fail('Anmeldung über Ident.');
        } catch (FederationFailed) {
            $this->assertGuest();
        }
        $person = User::factory()->withTwoFactor()->create();
        foreach (['lockEmergencyAccount', 'removeEmergencyAccount'] as $method) {
            try {
                $accounts->{$method}($person);
                $this->fail($method);
            } catch (LogicException) {
                $this->assertTrue($person->refresh()->isActive());
            }
        }
    }

    /** Mit 0.5.0 angelegte Konten: `emergency_account.*` im Protokoll, sonst gleich; sie gelten ohne Zutun weiter. */
    public function test_bisheriger_befehl_reicht_weiter(): void
    {
        $this->switchOn();
        $this->emergency(1);
        $this->artisan('registry:notfallkonto', ['aktion' => 'status'])->expectsOutputToContain('eduksx:notfallkonto')->expectsOutputToContain('Notfallkonto 1: bereit')->assertFailed();
        $this->artisan('registry:notfallkonto', ['aktion' => 'sperren', 'nummer' => 1, '--auftrag' => self::EMERGENCY_ORDER])->assertSuccessful();
        $this->assertFalse(EmergencyAccounts::find(1)?->isActive());
        $this->assertSame('gesperrt', EmergencyAccounts::problem(1));
    }

    /** Der bisherige Name gilt weiter, der neue geht vor (bis 0.7.0). */
    public function test_funktionsadressen_auch_unter_dem_bisherigen_namen(): void
    {
        $read = function (?string $new, ?string $old): mixed {
            foreach (['EDUKSX_EMERGENCY_CONTACTS' => $new, 'REGISTRY_EMERGENCY_NOTICE' => $old] as $name => $value) {
                if ($value === null) {
                    unset($_ENV[$name], $_SERVER[$name]);
                } else {
                    $_ENV[$name] = $_SERVER[$name] = $value;
                }
            }

            return (require config_path('eduksx.php'))['federation']['emergency_contacts'];
        };
        try {
            $this->assertSame('alt@schule.example', $read(null, 'alt@schule.example'));
            $this->assertSame('alt@schule.example', $read('', 'alt@schule.example'));
            $this->assertSame('neu@schule.example', $read('neu@schule.example', 'alt@schule.example'));
        } finally {
            $read(null, null);
        }
    }

    /** Der Core kennt nur das Konto; ob die Rolle wirkt, prüft die Registry. */
    public function test_ohne_wirksame_rolle_nicht_bereit(): void
    {
        $this->switchOn();
        $this->emergency(1);
        $this->emergency(2);
        DB::table('access_platform_assignments')->where('subject', EmergencyAccounts::find(2)?->id)->update(['state' => 'revoked', 'ended_by_id' => 'system', 'ended_at' => now()]);
        $this->assertNull(EmergencyAccounts::problem(1));
        $this->assertStringContainsString('ohne wirksame Rolle', (string) EmergencyAccounts::check()['text']);
        $this->assertFalse(EmergencyAccounts::ready());
    }
}
