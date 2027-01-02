<?php

namespace Tests\Feature;

use App\Access\AccountDisclosure;
use App\Access\AccountRank;
use App\Access\Ident\IdentAccounts;
use App\Access\RegistryAccounts;
use App\Auth\TwoFactor;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\AccountManagementMail;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Sperren und zweiter Faktor über den Core (#532, KONZEPT-ANMELDUNG ZF1 bis ZF10, PP6; Auflagen 2110–2117). Nur erfundene Konten.
 */
final class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Erfundenes-Passwort-2026';

    /** Prüfweg der Anfrage, bei einem geschützten Konto Pflicht (ZF11) */
    private const CHECKED = ['check' => 'in_person'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['eduksx.account_management.contact' => 'kontrolle@example.org']);
    }

    /** Benutztes Konto mit eigenem Passwort, das seit mehr als 7 Tagen niemand geändert hat. */
    private function settled(string $role = 'reader'): User
    {
        $user = User::factory()->role($role)->withTwoFactor()->create(['password' => self::PASSWORD, 'last_login_on' => today()]);
        User::query()->whereKey($user->id)->toBase()->update(['password_set_by_other_at' => now()->subDays(8)]);

        return $user->refresh();
    }

    private function link(User $user): string
    {
        $mail = Mail::queued(AccountManagementMail::class, fn (AccountManagementMail $mail): bool => $mail->kind === 'reset' && $mail->hasTo($user->email))->last();
        $this->assertInstanceOf(AccountManagementMail::class, $mail);

        return (string) parse_url((string) $mail->url, PHP_URL_PATH);
    }

    /** Link öffnen, neuen Schlüssel lesen und mit Passwort oder Code einrichten. */
    private function setUpFactor(string $link, string $secret): void
    {
        $key = '';
        $this->get($link)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertInertia(function (AssertableInertia $page) use (&$key): void {
            $page->component('auth/zweiter-faktor')->missing('account');
            $key = str_replace(' ', '', (string) $page->toArray()['props']['secret']);
        });
        $this->post($link, ['secret' => $secret, 'code' => Totp::code($key)])->assertRedirect('/konto/zweiter-faktor/codes');
    }

    /** @return array<string, array{string, int}> */
    public static function ranks(): array
    {
        return [
            'Lesen' => ['reader', AccountRank::BASIC],
            'Primar' => ['primary_office', AccountRank::BASIC],
            'Primar Admin' => ['primary_office_admin', AccountRank::PROTECTED],
            'Schulleitung' => ['school_head', AccountRank::PROTECTED],
            'Sonderpädagogik' => ['special_needs', AccountRank::PROTECTED],
            'Sekretariat' => ['secretariat', AccountRank::PROTECTED],
            'Administration' => ['admin', AccountRank::ADMINISTRATION],
        ];
    }

    #[DataProvider('ranks')]
    public function test_rang_je_rolle(string $role, int $rank): void
    {
        $this->assertSame($rank, AccountRank::of(User::factory()->role($role)->create(str_starts_with($role, 'primary_') ? ['sending_municipality_id' => SendingMunicipality::factory()] : [])));
    }

    public function test_rang_gilt_sieben_tage_nach_dem_verlust_der_rolle(): void
    {
        $user = $this->settled('admin');
        $user->forceFill(['role' => 'reader', 'role_changed_at' => now()])->save();
        $this->assertSame(AccountRank::ADMINISTRATION, AccountRank::of($user), 'unbekannte frühere Rolle zählt als höhere');

        $this->travel(8)->days();
        $this->assertSame(AccountRank::BASIC, AccountRank::of($user));
    }

    public function test_sperren_verlangt_einen_grund(): void
    {
        $this->signIn();
        $target = $this->settled();
        $this->post("/admin/benutzer/{$target->id}/sperren")->assertSessionHasErrors('reason');
        $this->post("/admin/benutzer/{$target->id}/sperren", ['reason' => 'krank'])->assertSessionHasErrors('reason');
        $this->assertTrue($target->refresh()->isActive());

        $this->post("/admin/benutzer/{$target->id}/sperren", ['reason' => 'left'])->assertSessionHasNoErrors();
        $target->refresh();
        $this->assertSame(['left', null, false], [$target->lock_cause, $target->locked_by_id, $target->isActive()]);
        $this->get("/admin/benutzer/{$target->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('access.cause', 'Austritt'));
        // im Protokoll der Registry und in der Änderungshistorie steht kein Grund
        $this->assertStringNotContainsString('left', (string) DB::table('security_events')->where('action', 'account.disabled')->value('details'));

        $this->post("/admin/benutzer/{$target->id}/entsperren")->assertSessionHasNoErrors();
        $target->refresh();
        $this->assertSame([null, true], [$target->lock_cause, $target->isActive()]);
    }

    public function test_nach_einem_sicherheitsvorfall_entsperrt_bei_geschuetzten_konten_eine_andere_person(): void
    {
        $admin = User::factory()->role('admin')->create();
        $other = User::factory()->role('admin')->create();
        $plain = $this->settled();
        $protected = $this->settled('secretariat');

        $this->lockAccount($admin, $plain, 'suspected_misuse');
        $this->assertNull($plain->refresh()->locked_by_id, 'nur festhalten, wo es eine zweite Person braucht');
        $this->unlockAccount($admin, $plain);

        $this->lockAccount($admin, $protected, 'suspected_misuse');
        try {
            $this->unlockAccount($admin, $protected->refresh());
            $this->fail('Wer gesperrt hat, entsperrt nicht.');
        } catch (ValidationException $e) {
            $this->assertStringNotContainsString('Vorfall', $e->getMessage());
        }
        $this->unlockAccount($other, $protected);
        $this->assertNull($protected->refresh()->locked_by_id);
        $this->assertTrue($protected->isActive());
    }

    public function test_zuruecksetzen_mit_link_und_passwort(): void
    {
        $this->signIn();
        $target = $this->settled();
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen")->assertSessionHasNoErrors()->assertSessionMissing('factorCode');
        $this->assertFalse($target->refresh()->hasTwoFactor());
        Mail::assertQueued(AccountManagementMail::class, fn (AccountManagementMail $mail): bool => $mail->kind === 'notice' && $mail->hasTo('kontrolle@example.org'));

        // das Passwort allein öffnet nichts und richtet nichts ein
        auth()->logout();
        $this->flushSession();
        $this->post('/anmelden', ['email' => $target->email, 'password' => self::PASSWORD])->assertSessionHasErrors('email')->assertSessionMissing(TwoFactor::SESSION_PENDING_ID);

        $link = $this->link($target);
        $this->get($link);
        $this->post($link, ['secret' => self::PASSWORD, 'code' => '000000'])->assertSessionHasErrors('code');
        $this->assertSame(0, FactorReset::query()->firstOrFail()->attempts, 'ein falscher Code der App verbraucht nichts');
        $this->setUpFactor($link, self::PASSWORD);
        $this->assertTrue($target->refresh()->hasTwoFactor());
        $this->assertFalse(AccountManagement::mustUseLink($target->id));

        $this->get($link)->assertInertia(fn (AssertableInertia $page) => $page->where('needs', null)->missing('secret'));
        $this->post('/anmelden', ['email' => $target->email, 'password' => self::PASSWORD])->assertRedirect('/anmelden/code');
    }

    public function test_nach_verfallenem_link_nochmals_zuruecksetzen(): void
    {
        $this->signIn();
        $target = $this->settled();
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen")->assertSessionHasNoErrors();
        $old = $this->link($target);
        $this->travel(61)->minutes();
        $this->flushSession();
        $this->get($old)->assertInertia(fn (AssertableInertia $page) => $page->where('needs', null));

        $this->signIn();
        $this->get("/admin/benutzer/{$target->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('access.waiting', true)->where('access.can_reset', true));
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen")->assertSessionHasNoErrors();
        $this->assertNotSame($old, $this->link($target));
    }

    public function test_kuerzlich_gesetztes_passwort_verlangt_den_code(): void
    {
        $this->signIn();
        $target = $this->settled();
        $target->forceFill(['password' => self::PASSWORD.'x'])->save();
        $this->assertNotNull($target->password_set_by_other_at);

        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen")->assertSessionHasErrors('code');
        $this->assertTrue($target->refresh()->hasTwoFactor());

        $code = $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen", ['with_code' => true])->assertSessionHasNoErrors()->getSession()->get('factorCode')['code'];
        $this->get("/admin/benutzer/{$target->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('access.code', $code)->where('access.waiting', true));
        $this->get("/admin/benutzer/{$target->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('access.code', null));

        auth()->logout();
        $this->flushSession();
        $this->setUpFactor($this->link($target), $code);
        $this->assertTrue($target->refresh()->hasTwoFactor());
    }

    public function test_geschuetztes_konto_nur_zu_zweit_und_mit_code(): void
    {
        $first = $this->signIn();
        $target = $this->settled('secretariat');
        // ohne zweite Person der Benutzerverwaltung geht es nur auf dem Server (ZF10)
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen", self::CHECKED)->assertSessionHasErrors('account');
        $this->settled('admin');
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen", self::CHECKED)->assertSessionHasNoErrors();
        $this->assertTrue($target->refresh()->hasTwoFactor(), 'bis zur Bestätigung ändert sich nichts');
        Mail::assertNothingQueued();
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-bestaetigen")->assertSessionHasErrors('account');
        $this->assertTrue($target->refresh()->hasTwoFactor());

        // von der ersten Person angelegt: zählt nicht als zweite
        $this->flushSession();
        $straw = $this->signIn();
        $straw->forceFill(['created_by_id' => $first->id])->save();
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-bestaetigen")->assertSessionHasErrors('account');

        $this->flushSession();
        $second = $this->signIn();
        $this->get('/admin/benutzer')->assertInertia(fn (AssertableInertia $page) => $page->has('factorResets', 1));
        $code = $this->post("/admin/benutzer/{$target->id}/zwei-faktor-bestaetigen")->assertSessionHasNoErrors()->getSession()->get('factorCode')['code'];
        $this->assertFalse($target->refresh()->hasTwoFactor());
        // beide ändern 7 Tage lang weder Adresse noch Passwort
        $this->travel(6)->days();
        foreach ([$first, $second] as $person) {
            $this->assertFalse(RegistryAccounts::mayChangeCredentials($person, $target));
        }
        $this->travelBack();

        auth()->logout();
        $this->flushSession();
        $link = $this->link($target);
        $this->get($link)->assertInertia(fn (AssertableInertia $page) => $page->where('needs', 'code'));
        $this->setUpFactor($link, $code);
        $this->assertTrue($target->refresh()->hasTwoFactor());
    }

    /** ZF11: Bei einem geschützten Konto geht es ohne Prüfweg nicht weiter; der Weg steht im Protokoll, sonst nichts. */
    public function test_geschuetztes_konto_nur_mit_pruefweg(): void
    {
        $this->signIn();
        $this->settled('admin');
        $target = $this->settled('secretariat');
        $url = "/admin/benutzer/{$target->id}";
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('access.check_required', true)->has('access.checks', 2));
        $this->post("$url/zwei-faktor-zuruecksetzen")->assertSessionHasErrors('check');
        $this->post("$url/zwei-faktor-zuruecksetzen", ['check' => 'mail'])->assertSessionHasErrors('check');
        $this->assertSame(0, FactorReset::query()->count());
        $this->post("$url/zwei-faktor-zuruecksetzen", ['check' => 'call_back'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('"check":"call_back"', (string) DB::table('security_events')->where('action', 'accounts.factor_reset_requested')->value('details'));

        $this->post("$url/sperren", ['reason' => 'left'])->assertSessionHasNoErrors();
        $this->post("$url/entsperren")->assertSessionHasErrors('check');
        $this->assertFalse($target->refresh()->isActive());
        $this->post("$url/entsperren", self::CHECKED)->assertSessionHasNoErrors();
        $this->assertTrue($target->refresh()->isActive());

        $plain = $this->settled();
        $this->get("/admin/benutzer/{$plain->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('access.check_required', false));
    }

    /** ZF11 (#1048): Auch eine neue Adresse und eine neue Einladung für ein Konto ab Rang 2, hier die Sachbearbeitung. */
    public function test_neue_adresse_und_einladung_nur_mit_pruefweg(): void
    {
        $this->signIn();
        $editor = $this->settled('editor');
        $url = "/admin/benutzer/{$editor->id}";
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('access.check_required', true)->where('account.is_protected', false));
        $this->put($url, ['name' => 'Anderer Name', 'email' => $editor->email])->assertSessionHasNoErrors();   // der Name allein braucht keine Prüfung
        $this->put($url, ['name' => 'Anderer Name', 'email' => 'neu@example.org'])->assertSessionHasErrors('check');
        $this->put($url, ['name' => 'Anderer Name', 'email' => 'neu@example.org', 'check' => 'anruf'])->assertSessionHasErrors('check');
        $this->assertNotSame('neu@example.org', $editor->refresh()->email);
        $this->put($url, ['name' => 'Anderer Name', 'email' => 'neu@example.org', 'check' => 'call_back'])->assertSessionHasNoErrors();
        $this->assertSame('neu@example.org', $editor->refresh()->email);

        $invited = User::factory()->role('editor')->create();
        $before = $invited->password;
        $this->post("/admin/benutzer/{$invited->id}/einladung")->assertSessionHasErrors('check');
        $this->assertSame($before, $invited->refresh()->password);
        $this->post("/admin/benutzer/{$invited->id}/einladung", self::CHECKED)->assertSessionHasNoErrors();
        $this->assertNotSame($before, $invited->refresh()->password);

        $events = DB::table('security_events')->where('action', 'accounts.request_checked')->pluck('details')->implode(' ');
        $this->assertStringContainsString('"check":"call_back"', $events);
        $this->assertStringContainsString('"check":"in_person"', $events);
        $this->assertStringNotContainsString('@', $events);

        // ein Konto ohne erweiterte Rechte braucht die Angabe nicht
        $reader = $this->settled();
        $this->put("/admin/benutzer/{$reader->id}", ['name' => $reader->name, 'email' => 'lesen-neu@example.org'])->assertSessionHasNoErrors();
        $this->assertSame('lesen-neu@example.org', $reader->refresh()->email);
    }

    /** AU4 (#1048): Nach dem Rückweg von Ident gilt der Prüfweg für jedes Konto, und ein eigenes Passwort zählt als Anmeldung. */
    public function test_nach_dem_rueckweg_von_ident_prueft_jede_anfrage(): void
    {
        $this->signIn();
        $reader = $this->settled();
        $this->assertFalse(RegistryAccounts::needsRequestCheck($reader));
        DB::table(IdentTransitions::TABLE)->insert(['id' => (string) Str::uuid7(), 'organization_id' => Organization::id(), 'started_at' => now()->subYear(), 'ended_at' => now()->subDay(), 'returned_at' => now()->subDay(), 'reconciled_at' => now()->subDay()]);
        $url = "/admin/benutzer/{$reader->id}";
        $data = ['name' => $reader->name, 'email' => 'lesen-neu@example.org'];
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('access.check_required', true));
        $this->put($url, $data)->assertSessionHasErrors('check');
        $this->assertNotSame('lesen-neu@example.org', $reader->refresh()->email);
        $this->put($url, $data + ['check' => 'call_back'])->assertSessionHasNoErrors();
        $this->assertSame('lesen-neu@example.org', $reader->refresh()->email);
        $this->assertStringContainsString('"check":"call_back"', (string) DB::table('security_events')->where('action', 'accounts.request_checked')->value('details'));
    }

    public function test_antrag_ablehnen_und_konten_der_verwaltung_nur_auf_dem_server(): void
    {
        $this->signIn();
        $admin = $this->settled('admin');
        $target = $this->settled('special_needs');
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen", self::CHECKED)->assertSessionHasNoErrors();
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-ablehnen")->assertSessionHasNoErrors();
        $this->assertSame('rejected', FactorReset::query()->sole()->status);

        $this->post("/admin/benutzer/{$admin->id}/zwei-faktor-zuruecksetzen", ['with_code' => true])->assertSessionHasErrors(['account' => 'Das geht hier nicht. Bitte an den Betrieb wenden.']);
        $this->assertTrue($admin->refresh()->hasTwoFactor());
        $this->byTwoPeople('eduksx:zweiter-faktor', ['konto' => $admin->id, '--organisation' => $admin->organization_id, '--auftrag' => 'SB-2026-12'])->expectsConfirmation('Alle Faktoren dieses Kontos löschen und seine Sitzungen beenden?', 'yes')->assertSuccessful();
        $this->assertFalse($admin->refresh()->hasTwoFactor());
    }

    public function test_ohne_adresse_fuer_die_kontrolle_kein_zuruecksetzen(): void
    {
        config(['eduksx.account_management.contact' => null]);
        $this->signIn();
        $target = $this->settled();
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen")->assertSessionHasErrors('account');
        $this->assertTrue($target->refresh()->hasTwoFactor());
    }

    public function test_nur_die_benutzerverwaltung_sperrt_und_setzt_zurueck(): void
    {
        $target = $this->settled();
        foreach (['reader', 'editor', 'secretariat', 'special_needs', 'school_head'] as $role) {
            $this->signIn($role);
            foreach (['sperren', 'entsperren', 'zwei-faktor-zuruecksetzen', 'zwei-faktor-bestaetigen', 'zwei-faktor-ablehnen'] as $step) {
                $this->post("/admin/benutzer/{$target->id}/$step", ['reason' => 'left'])->assertForbidden();
            }
        }
    }

    public function test_gesperrte_person_hat_nichts_mehr_in_gang(): void
    {
        $first = $this->signIn();
        User::factory()->role('admin')->create();
        $target = $this->settled('secretariat');
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen", self::CHECKED)->assertSessionHasNoErrors();
        $first->forceFill(['disabled_at' => now()])->save();
        $this->assertSame('expired', FactorReset::query()->sole()->status);
    }

    public function test_befehl_setzt_nur_das_passwort_und_entsperrt_nur_mit_auftrag(): void
    {
        $target = $this->settled('secretariat');
        $locker = User::factory()->role('admin')->create();
        $other = User::factory()->role('admin')->create();
        $this->artisan('registry:konto-anlegen', ['email' => $target->email, '--rolle' => 'secretariat', '--auftrag' => 'SB 2026-12', '--zuruecksetzen' => true])->assertSuccessful();
        $this->assertTrue($target->refresh()->hasTwoFactor());

        $this->lockAccount($locker, $target, 'suspected_misuse');
        $options = ['email' => $target->email, '--auftrag' => 'SB 2026-13'];
        $this->artisan('registry:konto-anlegen', $options + ['--rolle' => 'secretariat', '--zuruecksetzen' => true])->assertFailed();
        $this->artisan('registry:konto-anlegen', ['email' => $target->email, '--entsperren' => true])->assertFailed();
        $this->artisan('registry:konto-anlegen', $options + ['--entsperren' => true])->assertFailed();
        $this->artisan('registry:konto-anlegen', $options + ['--entsperren' => true, '--person' => $locker->email])->assertFailed();
        $this->assertFalse($target->refresh()->isActive());
        $this->artisan('registry:konto-anlegen', $options + ['--entsperren' => true, '--person' => $other->email])->assertSuccessful();
        $this->assertTrue($target->refresh()->isActive());
        $this->assertSame('secretariat', $target->role);
    }

    public function test_anzahl_je_person_begrenzt(): void
    {
        $admin = User::factory()->role('admin')->create();
        $target = $this->settled();
        for ($i = 0; $i < 25; $i++) {
            $this->lockAccount($admin, $target->refresh());
            $this->unlockAccount($admin, $target->refresh());
        }
        $this->assertTrue($target->refresh()->isActive());
        $this->expectExceptionMessage('Zu viele Sperren');
        $this->lockAccount($admin, $target);
    }

    public function test_befehl_behaelt_die_rolle_und_trennt_faktor_und_passwort(): void
    {
        $first = $this->signIn();
        $target = $this->settled();
        $target->forceFill(['role' => 'secretariat'])->save();
        $this->settled('admin');
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen", self::CHECKED)->assertSessionHasNoErrors();
        $this->flushSession();
        $second = $this->signIn();
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-bestaetigen")->assertSessionHasNoErrors();
        $command = ['email' => $target->email, '--zuruecksetzen' => true, '--auftrag' => 'SB-2026-12'];
        foreach ([$first, $second] as $person) {
            $this->artisan('registry:konto-anlegen', $command + ['--person' => $person->email])->expectsOutputToContain('zweiten Faktor')->assertFailed();
        }
        $this->artisan('registry:konto-anlegen', $command)->expectsOutputToContain('--person')->assertFailed();
        $other = User::factory()->role('admin')->create();
        $this->artisan('registry:konto-anlegen', $command + ['--person' => $other->email])->assertSuccessful();
        $this->assertSame('secretariat', $target->refresh()->role);
    }

    public function test_auskunft_nennt_sperre_und_zuruecksetzen_ohne_personen(): void
    {
        $first = $this->signIn();
        $this->settled('admin');
        $target = $this->settled('secretariat');
        $this->post("/admin/benutzer/{$target->id}/zwei-faktor-zuruecksetzen", self::CHECKED)->assertSessionHasNoErrors();
        $this->lockAccount($first, $target->refresh(), 'suspected_misuse');
        $report = (string) json_encode(AccountDisclosure::of($target->refresh()), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('von der Schule gesperrt: Sicherheitsvorfall', $report);
        $this->assertStringContainsString('Zurücksetzen des zweiten Faktors', $report);
        $this->assertStringNotContainsString($first->name, $report);
        $this->assertStringNotContainsString($first->id, $report);
    }

    public function test_migration_uebernimmt_bestehende_sperren_und_geht_zurueck(): void
    {
        $migration = require database_path('migrations/2026_12_28_090000_add_account_management_to_users.php');
        $actor = User::factory()->role('admin')->create();
        [$school, $ident, $unknown, $unlinked] = [$this->settled(), $this->settled(), $this->settled(), $this->settled()];
        DB::table('identity_links')->insert(['id' => (string) Str::uuid7(), 'issuer' => 'https://ident.example', 'subject' => 'fake-1', 'account_id' => $ident->id, 'linked_at' => now()]);
        $this->lockAccount($actor, $school);
        IdentAccounts::block($ident->id);
        IdentAccounts::block($unlinked->id);
        try {
            $migration->down();
            $this->fail('Gründe gingen verloren.');
        } catch (RuntimeException) {
            $this->assertSame('left', $school->refresh()->lock_cause);
        }
        DB::table('users')->update(['lock_cause' => null, 'locked_by_id' => null, 'ident_locked_at' => null]);
        DB::table('users')->where('id', $unknown->id)->update(['disabled_at' => now()]);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'lock_cause'));
        $migration->up();
        $this->assertSame(['unrecorded', null], [$school->refresh()->lock_cause, $school->ident_locked_at]);
        $this->assertSame([null, true], [$ident->refresh()->lock_cause, $ident->ident_locked_at !== null]);
        $this->assertSame(['unrecorded', null], [$unlinked->refresh()->lock_cause, $unlinked->ident_locked_at], 'ohne Verknüpfung entscheidet die Schule');
        $this->assertSame([null, null], [$unknown->refresh()->lock_cause, $unknown->ident_locked_at]);
        $this->assertTrue($actor->refresh()->password_set_by_other_at?->isToday());
    }

    public function test_letztes_konto_der_verwaltung_bleibt(): void
    {
        $admin = User::factory()->role('admin')->create();
        $this->assertTrue(app(RegistryAccounts::class)->isLastAdministrator($admin->id, $admin->organization_id));
        User::factory()->role('admin')->create();
        $this->assertFalse(app(RegistryAccounts::class)->isLastAdministrator($admin->id, $admin->organization_id));
    }
}
