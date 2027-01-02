<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Access\PasswordLinks;
use App\Access\RoleRequests;
use App\Access\SubjectAccessRole;
use App\Auth\TwoFactor;
use App\Mail\AccountInvitationMail;
use App\Mail\AccountNoticeMail;
use App\Mail\RoleRequestMail;
use App\Models\RoleRequest;
use App\Models\SendingMunicipality;
use App\Models\User;
use Database\Factories\UserFactory;
use EduKSX\Core\Accounts\AccountManagementMail;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Administration › Benutzer (#43, KONZEPT-ADMIN AD6–AD9, U32, Auflagen 84, 85). Nur erfundene Konten.
 */
final class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.accounts.school_head_email' => 'schulleitung@example.org']);
    }

    public function test_gast_und_ohne_recht_kein_zugriff(): void
    {
        $this->get('/admin/benutzer')->assertRedirect('/anmelden');
        foreach (['reader', 'editor', 'special_needs', 'school_head', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get('/admin/benutzer')->assertForbidden();
        }
    }

    public function test_liste_zeigt_konten_ohne_geheimnisse(): void
    {
        $admin = $this->signIn('admin');
        User::factory()->role('editor')->withTwoFactor()->create(['name' => 'Erfundene Editorin']);

        $this->get('/admin/benutzer')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/benutzer/index')
            ->has('users', 2)
            ->where('users', fn ($users): bool => collect($users)->contains(fn (array $u): bool => $u['name'] === 'Erfundene Editorin' && $u['two_factor'] === true)
                && collect($users)->every(fn (array $u): bool => ! array_key_exists('password', $u) && ! array_key_exists('two_factor_secret', $u)))
            ->where('schoolHeadAddressMissing', false));
        $this->assertNotNull($admin);
    }

    public function test_konto_anlegen_mit_einladung_und_passwort_setzen(): void
    {
        $this->signIn('admin');

        $this->post('/admin/benutzer', ['name' => 'Neue Person', 'email' => 'Neu@Example.org', 'role' => 'editor'])->assertRedirect();
        $user = User::query()->where('email', 'neu@example.org')->firstOrFail();
        $this->assertSame('editor', $user->role);
        $this->assertFalse(Hash::check(UserFactory::PASSWORD, $user->password));

        $link = null;
        Mail::assertQueued(AccountInvitationMail::class, function (AccountInvitationMail $mail) use (&$link): bool {
            $link = $mail->link;

            return $mail->hasTo('neu@example.org');
        });
        $this->assertIsString($link);

        auth()->logout();
        $this->get($link)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('auth/passwort-setzen'))
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('content="no-referrer"', false);
        $this->post($link, ['password' => 'kurz', 'password_confirmation' => 'kurz'])->assertSessionHasErrors('password');
        $this->post($link, ['password' => 'Ein-neues-Passwort-2026', 'password_confirmation' => 'Ein-neues-Passwort-2026'])
            ->assertRedirect('/anmelden');
        $this->assertTrue(Hash::check('Ein-neues-Passwort-2026', $user->refresh()->password));

        // nur einmal gültig, und nach Ablauf ungültig
        $this->get($link)->assertForbidden();
        $this->travel(4)->days();
        $this->get(AccountAdministration::passwordLink($user))->assertOk();

        $event = DB::table('security_events')->where('action', 'account.created')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('neu@example.org', (string) $event->details);
        $this->assertSame($user->id, AccountLog::accountOf($event));
    }

    public function test_einladungslink_nach_email_aenderung_ungueltig(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('reader')->create(['email' => 'vorher@example.org']);
        $link = AccountAdministration::passwordLink($target);

        $this->put('/admin/benutzer/'.$target->id, ['name' => $target->name, 'email' => 'nachher@example.org'])->assertRedirect();

        auth()->logout();
        $this->get($link)->assertForbidden();
        $this->get(AccountAdministration::passwordLink($target->refresh()))->assertOk();
    }

    public function test_einladungslink_verfaellt(): void
    {
        $user = User::factory()->role('reader')->create();
        $link = AccountAdministration::passwordLink($user);

        $this->travel(73)->hours();
        $this->get($link)->assertForbidden();
    }

    /** #734: 14 Tage nur für Konten der Schulverwaltung Primar, die sich noch nie angemeldet haben; der Notfall-Widerruf findet sie bis zuletzt. */
    public function test_einladungslink_der_schulverwaltung_primar_gilt_14_tage(): void
    {
        $admin = $this->signIn('admin');
        $municipality = SendingMunicipality::factory()->create();
        $new = User::factory()->role('primary_office')->create(['last_login_on' => null, 'sending_municipality_id' => $municipality->id]);
        $used = User::factory()->role('primary_office')->create(['last_login_on' => now(), 'sending_municipality_id' => $municipality->id]);
        $staff = User::factory()->role('reader')->create(['last_login_on' => null]);
        $this->assertSame([336, 72, 72], array_map(AccountAdministration::invitationHours(...), [$new, $used, $staff]));
        $this->assertStringContainsString(now()->addDays(14)->timezone('Europe/Zurich')->format('d.m.Y, H:i'), AccountAdministration::linkValidUntil($new));
        SecurityLog::record('account.created', null, ['user_id' => $new->id], null, new Actor('user', $admin->id));
        $links = array_map(AccountAdministration::passwordLink(...), [$new, $used]);
        auth()->logout();

        $this->travel(13)->days();
        $this->get($links[0])->assertOk();
        $this->get($links[1])->assertForbidden();
        $this->assertSame([$new->id], PasswordLinks::open());
        $this->travel(25)->hours();
        $this->get($links[0])->assertForbidden();
    }

    public function test_sensible_rolle_nicht_direkt(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create();

        foreach (['school_head', 'special_needs', 'secretariat', 'admin'] as $role) {
            $this->post('/admin/benutzer', ['name' => 'X', 'email' => 'x-'.$role.'@example.org', 'role' => $role])->assertSessionHasErrors('role');
            $this->put('/admin/benutzer/'.$target->id.'/rolle', ['role' => $role])->assertSessionHasErrors('role');
        }
        $this->assertSame('editor', $target->refresh()->role);
        $this->assertFalse(User::query()->where('email', 'like', 'x-%')->exists());
    }

    public function test_eigenes_konto_nicht_sperren_und_rolle_nicht_aendern(): void
    {
        $admin = $this->signIn('admin');

        $this->put('/admin/benutzer/'.$admin->id.'/rolle', ['role' => 'reader'])->assertSessionHasErrors('role');
        $this->post('/admin/benutzer/'.$admin->id.'/sperren', ['reason' => 'left'])->assertSessionHasErrors('account');
        $this->post('/admin/benutzer/'.$admin->id.'/zwei-faktor-zuruecksetzen')->assertSessionHasErrors('account');
        $this->put('/admin/benutzer/'.$admin->id, ['name' => 'Neu', 'email' => 'anders@example.org'])->assertSessionHasErrors('email');
        $admin->refresh();
        $this->assertSame('admin', $admin->role);
        $this->assertTrue($admin->isActive());
    }

    public function test_rolle_aendern_mit_mitteilung_und_protokoll(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create();

        $this->put('/admin/benutzer/'.$target->id.'/rolle', ['role' => 'reader'])->assertRedirect();
        $this->assertSame('reader', $target->refresh()->role);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'role_changed' && $mail->hasTo($target->email));
        $event = DB::table('security_events')->where('action', 'roles.changed')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('"to":"reader"', (string) $event->details);
        $this->assertStringNotContainsString($target->email, (string) $event->details);
        $this->assertStringNotContainsString($target->name, (string) $event->details);
    }

    public function test_heikle_aktion_verlangt_frische_bestaetigung(): void
    {
        $admin = $this->signIn('admin');
        $target = User::factory()->role('editor')->create();

        $this->travel(11)->minutes();
        $this->from('/admin/benutzer/'.$target->id)
            ->put('/admin/benutzer/'.$target->id.'/rolle', ['role' => 'reader'])
            ->assertRedirect('/admin/bestaetigen');
        $this->assertSame('editor', $target->refresh()->role);

        $this->post('/admin/bestaetigen', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->travel(31)->seconds();
        $this->post('/admin/bestaetigen', ['code' => Totp::code((string) $admin->refresh()->two_factor_secret)])
            ->assertRedirect('/admin/benutzer/'.$target->id);
        $this->assertNotNull(session(TwoFactor::SESSION_STEP_UP));

        $this->put('/admin/benutzer/'.$target->id.'/rolle', ['role' => 'reader'])->assertRedirect();
        $this->assertSame('reader', $target->refresh()->role);
    }

    public function test_jede_aenderung_an_konten_verlangt_frische_bestaetigung(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create();
        $disabled = User::factory()->role('editor')->create(['disabled_at' => now()]);
        $request = $this->pendingRequest($target, 'school_head');

        $this->travel(11)->minutes();
        $this->post('/admin/benutzer', ['name' => 'Neu', 'email' => 'spaet@example.org', 'role' => 'reader'])->assertRedirect('/admin/bestaetigen');
        $this->post('/admin/benutzer/'.$target->id.'/sperren', ['reason' => 'left'])->assertRedirect('/admin/bestaetigen');
        $this->post('/admin/benutzer/'.$disabled->id.'/entsperren')->assertRedirect('/admin/bestaetigen');
        $this->post('/admin/benutzer/'.$disabled->id.'/rollenantrag', ['role' => 'special_needs', 'mandate_reference' => 'SB-2026-30'])->assertRedirect('/admin/bestaetigen');
        $this->post('/admin/rollenantraege/'.$request->id.'/ablehnen')->assertRedirect('/admin/bestaetigen');

        $this->assertFalse(User::query()->where('email', 'spaet@example.org')->exists());
        $this->assertTrue($target->refresh()->isActive());
        $this->assertFalse($disabled->refresh()->isActive());
        $this->assertSame('pending', $request->refresh()->status);
        $this->assertSame(1, RoleRequest::query()->count());
    }

    public function test_geschuetzte_konten_kein_email_und_kein_2fa_reset(): void
    {
        $this->signIn('admin');
        foreach (['admin', 'school_head', 'special_needs', 'secretariat'] as $role) {
            $target = User::factory()->role($role)->withTwoFactor()->create();

            $this->put('/admin/benutzer/'.$target->id, ['name' => $target->name, 'email' => 'geaendert-'.$role.'@example.org'])
                ->assertSessionHasErrors('email');
            $this->post('/admin/benutzer/'.$target->id.'/zwei-faktor-zuruecksetzen', ['check' => 'in_person']);   // Verwaltung: nur Server, sonst nur ein Antrag zu zweit (#532)
            $this->assertSame($role === 'admin' ? 0 : 1, FactorReset::query()->where('account_id', $target->id)->where('status', 'pending')->count());
            $this->post('/admin/benutzer/'.$target->id.'/einladung')->assertSessionHasErrors('account');

            $fresh = $target->refresh();
            $this->assertNotSame('geaendert-'.$role.'@example.org', $fresh->email);
            $this->assertTrue($fresh->hasTwoFactor());
        }
        // Name darf geändert werden
        $this->put('/admin/benutzer/'.$target->id, ['name' => 'Neuer Name', 'email' => $target->email])->assertRedirect();
        $this->assertSame('Neuer Name', $target->refresh()->name);
    }

    public function test_2fa_reset_und_email_aenderung_informieren_bisherige_adresse(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('reader')->withTwoFactor()->create(['email' => 'alt@example.org']);

        $this->post('/admin/benutzer/'.$target->id.'/zwei-faktor-zuruecksetzen', ['with_code' => true])->assertSessionHasNoErrors();
        $this->assertFalse($target->refresh()->hasTwoFactor());
        Mail::assertQueued(AccountManagementMail::class, fn (AccountManagementMail $mail): bool => $mail->kind === 'reset' && $mail->hasTo('alt@example.org'));

        // wer zurückgesetzt hat, ändert die Adresse nicht (ZF6), eine andere Person schon
        $this->put('/admin/benutzer/'.$target->id, ['name' => $target->name, 'email' => 'neu-adresse@example.org'])->assertSessionHasErrors('email');
        $this->flushSession();
        $this->signIn('admin');

        $this->put('/admin/benutzer/'.$target->id, ['name' => $target->name, 'email' => 'neu-adresse@example.org'])->assertSessionHasNoErrors();
        $this->assertSame('neu-adresse@example.org', $target->refresh()->email);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'email_changed' && $mail->hasTo('alt@example.org'));
        $this->assertTrue(DB::table('security_events')->where('action', 'account.email_changed')->exists());
    }

    public function test_sitzungen_der_person_werden_beendet(): void
    {
        $target = User::factory()->role('editor')->create();
        $other = User::factory()->role('editor')->create();
        foreach ([$target, $other] as $user) {
            DB::table('sessions')->insert(['id' => 'sitzung-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        }
        config(['session.driver' => 'database']);

        app(AccountAdministration::class)->endSessions($target);

        $this->assertFalse(DB::table('sessions')->where('user_id', $target->id)->exists());
        $this->assertTrue(DB::table('sessions')->where('user_id', $other->id)->exists());
    }

    public function test_vier_augen_fuer_sensible_rolle(): void
    {
        $first = $this->signIn('admin');
        $target = User::factory()->role('editor')->create(['email' => 'ziel@example.org']);

        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'school_head', 'mandate_reference' => ''])
            ->assertSessionHasErrors('mandate_reference');
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'school_head', 'mandate_reference' => 'SB-2026-21'])
            ->assertRedirect();
        $request = RoleRequest::query()->firstOrFail();
        $this->assertSame('pending', $request->status);
        $this->assertSame('editor', $target->refresh()->role);
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'requested' && $mail->hasTo('ziel@example.org'));
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'requested' && $mail->hasTo('schulleitung@example.org'));

        // kein zweiter offener Antrag; antragstellende Person bestätigt nicht selbst
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'special_needs', 'mandate_reference' => 'SB-2026-22'])
            ->assertSessionHasErrors('role');
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->assertSame('editor', $target->refresh()->role);

        // Zielperson ohne users.manage kommt nicht an die Route
        $this->actingAs($target)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $target->forceFill(['two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now()])->save();
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertForbidden();

        // zweite Person bestätigt
        $second = $this->signIn('admin');
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertRedirect();
        $this->assertSame('school_head', $target->refresh()->role);
        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertSame($second->id, $request->decided_by_id);
        $this->assertSame($first->id, $request->requested_by_id);
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'approved' && $mail->hasTo('schulleitung@example.org'));

        foreach (['roles.requested', 'roles.approved', 'roles.changed'] as $action) {
            $event = DB::table('security_events')->where('action', $action)->first();
            $this->assertNotNull($event, $action);
            $this->assertStringNotContainsString('ziel@example.org', (string) $event->details);
            $this->assertStringNotContainsString($target->name, (string) $event->details);
        }
    }

    public function test_antrag_fuer_admin_als_zielperson_nur_durch_dritte(): void
    {
        $requester = $this->signIn('admin');
        $target = User::factory()->role('admin')->withTwoFactor()->create();
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'special_needs', 'mandate_reference' => 'SB-2026-23'])->assertRedirect();
        $request = RoleRequest::query()->firstOrFail();

        // die Zielperson hat users.manage, darf aber nicht über den eigenen Antrag entscheiden
        $this->actingAs($target)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->post('/admin/rollenantraege/'.$request->id.'/ablehnen')->assertSessionHasErrors('request');

        // antragstellende Person darf zurückziehen
        $this->actingAs($requester);
        $this->post('/admin/rollenantraege/'.$request->id.'/ablehnen')->assertRedirect();
        $this->assertSame('rejected', $request->refresh()->status);
        $this->assertNull($request->decided_by_id);
        $this->assertSame('admin', $target->refresh()->role);
    }

    public function test_antrag_verfaellt_nach_sieben_tagen(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('reader')->create();
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'special_needs', 'mandate_reference' => 'SB-2026-24'])->assertRedirect();
        $request = RoleRequest::query()->firstOrFail();

        // neue Sitzung: die alte endet nach höchstens 12 Stunden (AN5)
        $this->travel(8)->days();
        $this->flushSession();
        $this->signIn('admin');
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->assertSame('expired', $request->refresh()->status);
        $this->assertSame('reader', $target->refresh()->role);
    }

    public function test_ohne_adresse_der_schulleitung_nur_an_die_person_und_warnung(): void
    {
        config(['registry.accounts.school_head_email' => '']);
        $this->signIn('admin');
        $target = User::factory()->role('reader')->create(['email' => 'person@example.org']);

        $this->get('/admin/benutzer/'.$target->id)->assertInertia(fn (AssertableInertia $page) => $page->where('schoolHeadAddressMissing', true));
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'special_needs', 'mandate_reference' => 'SB-2026-25'])->assertRedirect();
        Mail::assertQueued(RoleRequestMail::class, 1);
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->hasTo('person@example.org'));
    }

    public function test_administration_nur_ueber_vier_augen(): void
    {
        $first = $this->signIn('admin');
        $target = User::factory()->role('editor')->create();

        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'admin', 'mandate_reference' => 'SB-2026-40'])->assertRedirect();
        $request = RoleRequest::query()->firstOrFail();
        $this->assertSame('editor', $target->refresh()->role);
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');

        $this->signIn('admin');
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertRedirect();
        $target->refresh();
        $this->assertSame('admin', $target->role);
        $this->assertNotNull($target->role_changed_at);
        $this->assertSame($first->id, $request->refresh()->requested_by_id);
    }

    public function test_schulleitung_bestaetigt_ohne_benutzerverwaltung(): void
    {
        $requester = $this->signIn('admin');
        $target = User::factory()->role('editor')->create();
        $request = $this->pendingRequest($target, 'special_needs');

        // lesen und bearbeiten dürfen weder die Liste sehen noch entscheiden
        foreach (['reader', 'editor', 'special_needs', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get('/admin/rollenantraege')->assertForbidden();
            $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertForbidden();
            $this->post('/admin/rollenantraege/'.$request->id.'/ablehnen')->assertForbidden();
        }
        $this->assertSame('pending', $request->refresh()->status);

        // Schulleitung: Antragsliste und Bestätigung, aber keine Benutzerverwaltung
        $head = $this->signIn('school_head');
        $this->get('/admin/benutzer')->assertForbidden();
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'admin', 'mandate_reference' => 'SB-2026-43'])->assertForbidden();
        $this->get('/admin/rollenantraege')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/rollenantraege')
            ->has('openRequests', 1)
            ->where('openRequests.0.can_approve', true)
            ->where('auth.can', fn ($can): bool => ($can['roles.confirm'] ?? null) === true && ($can['users.manage'] ?? null) === false));
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertRedirect();

        $this->assertSame('special_needs', $target->refresh()->role);
        $request->refresh();
        $this->assertSame($head->id, $request->decided_by_id);
        $this->assertSame($requester->id, $request->requested_by_id);
    }

    public function test_bestaetigen_nicht_durch_neue_admins_oder_strohmann(): void
    {
        $requester = $this->signIn('admin');
        $target = User::factory()->role('editor')->create();
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'school_head', 'mandate_reference' => 'SB-2026-41'])->assertRedirect();
        $request = RoleRequest::query()->firstOrFail();

        // Administration erst vor zwei Tagen erhalten
        $recent = $this->signIn('admin');
        $recent->forceFill(['role_changed_at' => now()->subDays(2)])->save();
        $this->get('/admin/benutzer')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('openRequests.0.can_approve', false)
            ->where('openRequests.0.approve_blocked', 'Wer die eigene Rolle in den letzten 7 Tagen erhalten hat, bestätigt keine Anträge.'));
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');

        // von der antragstellenden Person angelegt
        $puppet = $this->signIn('admin');
        $puppet->forceFill(['created_by_id' => $requester->id])->save();
        $this->get('/admin/benutzer')->assertInertia(fn (AssertableInertia $page) => $page->where('openRequests.0.can_approve', false));
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->assertSame('editor', $target->refresh()->role);

        // nach Ablauf der Sperrfrist darf die erste Person bestätigen
        $this->travel(6)->days();
        $this->flushSession();
        $this->actingAs($recent->refresh())->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertRedirect();
        $this->assertSame('school_head', $target->refresh()->role);
    }

    public function test_angelegtes_konto_merkt_sich_wer_es_angelegt_hat(): void
    {
        $admin = $this->signIn('admin');
        $this->post('/admin/benutzer', ['name' => 'Neu', 'email' => 'neu-ersteller@example.org', 'role' => 'reader'])->assertRedirect();

        $this->assertSame($admin->id, User::query()->where('email', 'neu-ersteller@example.org')->value('created_by_id'));
    }

    public function test_erlaubte_domains_beim_anlegen_und_aendern(): void
    {
        config(['registry.accounts.allowed_domains' => ['example.org']]);
        $this->signIn('admin');
        $target = User::factory()->role('reader')->create(['email' => 'person@example.org']);

        $this->post('/admin/benutzer', ['name' => 'Fremd', 'email' => 'fremd@example.com', 'role' => 'reader'])->assertSessionHasErrors('email');
        $this->post('/admin/benutzer', ['name' => 'Sub', 'email' => 'sub@mail.example.org', 'role' => 'reader'])->assertSessionHasErrors('email');
        $this->assertFalse(User::query()->where('name', 'Fremd')->exists());
        $this->post('/admin/benutzer', ['name' => 'Gut', 'email' => 'gut@Example.org', 'role' => 'reader'])->assertRedirect();

        $this->put('/admin/benutzer/'.$target->id, ['name' => $target->name, 'email' => 'person@example.com'])->assertSessionHasErrors('email');
        $this->assertSame('person@example.org', $target->refresh()->email);
        $this->get('/admin/benutzer')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('allowedDomains', ['example.org'])
            ->where('allowedDomainsMissing', false));
    }

    public function test_doppelter_offener_antrag_auch_per_index_ausgeschlossen(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create();
        $this->pendingRequest($target, 'school_head');

        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'special_needs', 'mandate_reference' => 'SB-2026-42'])
            ->assertSessionHasErrors('role');

        $this->expectException(UniqueConstraintViolationException::class);
        DB::transaction(fn () => $this->pendingRequest($target, 'special_needs'));
    }

    public function test_gleichzeitiges_entscheiden(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create();
        $request = $this->pendingRequest($target, 'school_head');
        $stale = RoleRequest::query()->findOrFail($request->id);

        $rejecter = User::factory()->role('admin')->withTwoFactor()->create();
        app(RoleRequests::class)->reject($rejecter, RoleRequest::query()->findOrFail($request->id));

        $approver = User::factory()->role('admin')->withTwoFactor()->create();
        try {
            app(RoleRequests::class)->approve($approver, $stale);
            $this->fail('Ein schon entschiedener Antrag darf nicht bestätigt werden.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('request', $e->errors());
        }
        $this->assertSame('editor', $target->refresh()->role);
        $this->assertSame('rejected', $request->refresh()->status);
    }

    public function test_gesperrtes_ziel_oder_geaenderte_rolle_nicht_bestaetigen(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create();
        $request = $this->pendingRequest($target, 'school_head');
        $target->forceFill(['disabled_at' => now()])->save();

        $this->signIn('admin');
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->assertSame('editor', $target->refresh()->role);
        $this->assertSame('pending', $request->refresh()->status);

        $target->forceFill(['disabled_at' => null, 'role' => 'reader'])->save();
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->assertSame('reader', $target->refresh()->role);
    }

    public function test_antraege_verfallen_wenn_antragsteller_gesperrt_oder_herabgestuft(): void
    {
        $this->signIn('admin');
        $requester = User::factory()->role('admin')->withTwoFactor()->create();
        $other = User::factory()->role('admin')->withTwoFactor()->create();
        $first = $this->pendingRequest(User::factory()->role('editor')->create(), 'school_head', $requester);
        $second = $this->pendingRequest(User::factory()->role('editor')->create(), 'special_needs', $other);

        $this->post('/admin/benutzer/'.$requester->id.'/sperren', ['reason' => 'left'])->assertRedirect();
        $this->assertSame('expired', $first->refresh()->status);

        $this->put('/admin/benutzer/'.$other->id.'/rolle', ['role' => 'editor'])->assertRedirect();
        $this->assertSame('expired', $second->refresh()->status);
        $this->assertTrue(DB::table('security_events')->where('action', 'roles.request_expired')->exists());
    }

    public function test_herabstufen_mit_schutzfrist_und_mitteilung_an_schulleitung(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('school_head')->withTwoFactor()->create(['email' => 'sl-alt@example.org']);

        $this->put('/admin/benutzer/'.$target->id.'/rolle', ['role' => 'reader'])->assertRedirect();
        $target->refresh();
        $this->assertSame('reader', $target->role);
        $this->assertTrue($target->isProtectedAccount());
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'revoked' && $mail->hasTo('schulleitung@example.org'));

        $this->put('/admin/benutzer/'.$target->id, ['name' => $target->name, 'email' => 'sl-neu@example.org'])->assertSessionHasErrors('email');
        $this->post('/admin/benutzer/'.$target->id.'/zwei-faktor-zuruecksetzen')->assertSessionHasErrors('account');
        $this->assertTrue($target->refresh()->hasTwoFactor());

        $this->travel(25)->hours();
        $this->flushSession();
        $this->signIn('admin');
        $this->put('/admin/benutzer/'.$target->id, ['name' => $target->name, 'email' => 'sl-neu@example.org', 'check' => 'in_person'])->assertSessionHasNoErrors();
        $this->assertSame('sl-neu@example.org', $target->refresh()->email);
    }

    public function test_letztes_aktives_admin_konto_bleibt(): void
    {
        $admin = User::factory()->role('admin')->withTwoFactor()->create();
        $actor = User::factory()->role('editor')->withTwoFactor()->create();
        $accounts = app(AccountAdministration::class);

        $actions = [
            function () use ($actor, $admin): void {
                $this->lockAccount($actor, $admin);
            },
            function () use ($accounts, $actor, $admin): void {
                $accounts->changeRole($actor, $admin, 'editor');
            },
        ];
        foreach ($actions as $action) {
            try {
                $action();
                $this->fail('Das letzte Admin-Konto darf nicht gesperrt oder herabgestuft werden.');
            } catch (ValidationException) {
                // erwartet
            }
        }
        $admin->refresh();
        $this->assertSame('admin', $admin->role);
        $this->assertTrue($admin->isActive());

        // mit einem zweiten aktiven Admin-Konto geht es
        User::factory()->role('admin')->create();
        $this->lockAccount($actor, $admin);
        $this->assertFalse($admin->refresh()->isActive());
    }

    public function test_entsperren_mit_mitteilung(): void
    {
        config(['eduksx.account_management.contact' => 'kontrolle@example.org']);
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create(['email' => 'gesperrt@example.org', 'disabled_at' => now(), 'lock_cause' => 'left']);

        $this->post('/admin/benutzer/'.$target->id.'/entsperren', ['check' => 'in_person'])->assertRedirect();
        $this->assertTrue($target->refresh()->isActive());
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'enabled' && $mail->hasTo('gesperrt@example.org'));
    }

    public function test_auftragsreferenz_nur_geschaeftsnummer(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create();

        foreach (['Müller', 'SB, Kind X', str_repeat('A', 51), 'Ref: 12'] as $reference) {
            $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'school_head', 'mandate_reference' => $reference])
                ->assertSessionHasErrors('mandate_reference');
        }
        $this->assertSame(0, RoleRequest::query()->count());
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'school_head', 'mandate_reference' => 'SB 2026/12-3.a'])->assertRedirect();
    }

    public function test_mailtext_frist_aus_konfiguration(): void
    {
        config(['registry.accounts.role_request_days' => 3]);
        $mail = new RoleRequestMail('requested', 'Erfundene Person', 'Schulleitung Sek', 'SB-2026-50');

        $this->assertStringContainsString('innert 3 Tagen', $mail->content()->with['body']);
    }

    public function test_entschiedene_antraege_werden_nach_einem_jahr_geloescht(): void
    {
        $this->signIn('admin');
        $old = $this->pendingRequest(User::factory()->role('editor')->create(), 'school_head');
        $old->forceFill(['status' => 'rejected', 'decided_at' => now()->subDays(366)])->save();
        $recent = $this->pendingRequest(User::factory()->role('editor')->create(), 'school_head');
        $recent->forceFill(['status' => 'rejected', 'decided_at' => now()->subDays(10)])->save();
        $open = $this->pendingRequest(User::factory()->role('editor')->create(), 'special_needs');

        $this->artisan('registry:rollenantraege-aufraeumen')->assertSuccessful();

        $this->assertNull(RoleRequest::query()->find($old->id));
        $this->assertNotNull(RoleRequest::query()->find($recent->id));
        $this->assertNotNull(RoleRequest::query()->find($open->id));
    }

    public function test_konto_einer_anderen_organisation_nicht_erreichbar(): void
    {
        $this->signIn('admin');
        $foreign = User::factory()->role('editor')->create();
        DB::table('users')->where('id', $foreign->id)->update(['organization_id' => '01937a00-0000-7000-8000-0000000000ff']);

        $this->get('/admin/benutzer/'.$foreign->id)->assertNotFound();
        $this->post('/admin/benutzer/'.$foreign->id.'/sperren', ['reason' => 'left'])->assertNotFound();
        $this->put('/admin/benutzer/'.$foreign->id.'/rolle', ['role' => 'reader'])->assertNotFound();
        $this->get('/admin/benutzer')->assertInertia(fn (AssertableInertia $page) => $page->has('users', 1));
    }

    /** Offener Antrag direkt in der Datenbank (ohne Mail und Prüfungen), für Tests der Entscheidung. */
    private function pendingRequest(User $target, string $role, ?User $requester = null): RoleRequest
    {
        $requester ??= auth()->user();
        $this->assertInstanceOf(User::class, $requester);
        $request = new RoleRequest;
        $request->forceFill([
            'target_user_id' => $target->id,
            'requested_role' => $role,
            'previous_role' => $target->role,
            'mandate_reference' => 'SB-2026-99',
            'requested_by_id' => $requester->id,
            'expires_at' => now()->addDays(7),
        ])->save();

        return $request;
    }

    public function test_rolle_sekretariat_ueber_vier_augen_antrag(): void
    {
        // #27: Sekretariat / Fachabteilung Lernende (AHV-Nummer) nur über Antrag und zweite Bestätigung
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create();
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'secretariat', 'mandate_reference' => 'SB-2026-27'])->assertRedirect();
        $request = RoleRequest::query()->firstOrFail();
        $this->assertSame('secretariat', $request->requested_role);
        $this->assertSame('editor', $target->refresh()->role);

        $this->signIn('admin');
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertRedirect();
        $this->assertSame('secretariat', $target->refresh()->role);
    }

    public function test_zusatzrolle_auskunft_ueber_antrag_bestaetigt_eine_zweite_berechtigte_person(): void
    {
        // #261, Auflage 927: Hauptrolle bleibt, nur subject_access_at wird gesetzt; bestätigen wie jeden Rollenantrag
        // (Auflage 926 aufgehoben durch Entscheid 13.12.2026: auch die Administration)
        $requester = $this->signIn('admin');
        $target = User::factory()->role('secretariat')->create(['email' => 'sekretariat@example.org']);
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'subject_access', 'mandate_reference' => ''])
            ->assertSessionHasErrors('mandate_reference');
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'subject_access', 'mandate_reference' => 'DS-2027/7'])->assertRedirect();
        $request = RoleRequest::query()->firstOrFail();
        $this->assertSame('subject_access', $request->requested_role);
        $this->assertSame('secretariat', $request->previous_role);
        $this->assertNull($target->refresh()->subject_access_at);
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'requested' && $mail->additionalRole && $mail->roleLabel === 'Auskunft' && $mail->hasTo('schulleitung@example.org'));

        // solange der Antrag offen ist, kein zweiter Antrag für das Konto
        $this->get('/admin/benutzer/'.$target->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('subjectAccess.pending_request', true)
            ->where('subjectAccess.since', null)
            ->where('roleRequests.0.role_label', 'Zusatzrolle «Auskunft» (zur Rolle Sekretariat / Fachabteilung Lernende)'));
        $this->post('/admin/benutzer/'.$target->id.'/rollenantrag', ['role' => 'school_head', 'mandate_reference' => 'DS-2027/8'])
            ->assertSessionHasErrors('role');

        // antragstellende Person bestätigt nicht
        $this->get('/admin/rollenantraege')->assertInertia(fn (AssertableInertia $page) => $page->where('openRequests.0.can_approve', false));
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->assertNull($target->refresh()->subject_access_at);
        $this->assertSame('pending', $request->refresh()->status);

        // die Schulleitung Sek dürfte bestätigen; eine andere Person der Administration bestätigt
        $this->signIn('school_head');
        $this->get('/admin/rollenantraege')->assertInertia(fn (AssertableInertia $page) => $page->where('openRequests.0.can_approve', true));
        $head = $this->signIn('admin');
        $this->get('/admin/rollenantraege')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('openRequests.0.can_approve', true)
            ->where('openRequests.0.can_reject', true));
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertRedirect();
        $target->refresh();
        $this->assertNotNull($target->subject_access_at);
        $this->assertSame('secretariat', $target->role);
        $this->assertNull($target->role_changed_at);
        $this->assertTrue($target->hasSubjectAccess());
        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertSame($head->id, $request->decided_by_id);
        $this->assertSame($requester->id, $request->requested_by_id);
        // Mitteilung wie bei der Zuweisung (Zusatzrolle, Hauptrolle bleibt), nicht wie ein Rollenwechsel
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'granted' && $mail->roleLabel === 'Auskunft' && $mail->hasTo('sekretariat@example.org'));
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'granted' && $mail->hasTo('schulleitung@example.org'));
        Mail::assertNotQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'approved');

        // Protokoll: nur IDs, Rolle, Weg und Geschäftsnummer; kein Rollenwechsel
        $this->assertFalse(DB::table('security_events')->where('action', 'roles.changed')->exists());
        $approved = DB::table('security_events')->where('action', 'roles.approved')->first();
        $this->assertNotNull($approved);
        $granted = DB::table('security_events')->where('action', 'subject_access.role_granted')->first();
        $this->assertNotNull($granted);
        $this->assertSame('DS-2027/7', $granted->reason);
        $this->assertSame($head->id, $granted->actor_id);
        $details = (string) $granted->details;
        $this->assertStringContainsString('role_request', $details);
        $this->assertStringContainsString($request->id, $details);
        foreach ([$approved, $granted] as $event) {
            $this->assertStringNotContainsString('sekretariat@example.org', (string) $event->details);
            $this->assertStringNotContainsString($target->name, (string) $event->details);
        }

        // Liste: Kennzeichen für den Filter «Auskunft»
        $this->signIn('admin');
        $this->get('/admin/benutzer')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('users', fn ($users): bool => collect($users)->filter(fn (array $u): bool => $u['subject_access'])->pluck('id')->all() === [$target->id]));
    }

    public function test_zusatzrolle_auskunft_zielperson_und_ablehnen(): void
    {
        // Zielperson mit Rolle Schulleitung bestätigt den eigenen Antrag nicht; ablehnen darf auch die Administration
        $this->signIn('admin');
        $target = User::factory()->role('school_head')->withTwoFactor()->create();
        $request = $this->pendingRequest($target, 'subject_access');

        $this->actingAs($target)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->assertNull($target->refresh()->subject_access_at);

        $this->signIn('admin');
        $this->post('/admin/rollenantraege/'.$request->id.'/ablehnen')->assertRedirect();
        $this->assertSame('rejected', $request->refresh()->status);
        $this->assertNull($target->refresh()->subject_access_at);
    }

    public function test_zusatzrolle_auskunft_nicht_fuer_testperson_primar_oder_doppelt(): void
    {
        // Testpersonen, «Alle Rollen», Primar-Verwaltung, schon gesetzt; Hauptrolle Administration ist erlaubt
        // (Auflage 925 aufgehoben durch Entscheid 13.12.2026)
        $this->signIn('admin');
        $already = User::factory()->role('editor')->subjectAccess()->create();
        $this->post('/admin/benutzer/'.$already->id.'/rollenantrag', ['role' => 'subject_access', 'mandate_reference' => 'DS-2027/9'])
            ->assertSessionHasErrors('role');
        $this->get('/admin/benutzer/'.$already->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('subjectAccess.denial', 'Das Konto hat die Zusatzrolle «Auskunft» schon.'));
        $this->assertSame(0, RoleRequest::query()->count());

        $admin = User::factory()->role('admin')->create();
        $this->get('/admin/benutzer/'.$admin->id)->assertInertia(fn (AssertableInertia $page) => $page->where('subjectAccess.denial', null));
        $this->assertNull(SubjectAccessRole::denialReason($admin));

        $this->assertNotNull(SubjectAccessRole::denialReason(User::factory()->role('primary_office')->make()));
        $this->assertNotNull(SubjectAccessRole::denialReason(User::factory()->role('editor')->make(['is_test_persona' => true])));
        $this->assertNotNull(SubjectAccessRole::denialReason(User::factory()->role(User::TEST_ALL)->make(['is_test_persona' => true])));
        $this->assertNotNull(SubjectAccessRole::denialReason(User::factory()->role('editor')->make(['disabled_at' => now()])));
        $this->assertNull(SubjectAccessRole::denialReason(User::factory()->role('editor')->make()));
    }

    public function test_zusatzrolle_auskunft_scheitert_wenn_hauptrolle_wechselt_oder_schon_gesetzt(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create();
        $request = $this->pendingRequest($target, 'subject_access');
        // Hauptrolle wechselt während des Antrags (auch zu Administration): Bestätigung scheitert
        $target->forceFill(['role' => 'admin'])->save();

        $this->signIn('school_head');
        $this->post('/admin/rollenantraege/'.$request->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->assertNull($target->refresh()->subject_access_at);
        $this->assertSame('pending', $request->refresh()->status);

        // Zusatzrolle inzwischen per Notweg gesetzt: in der Transaktion erneut geprüft (Auflage 927)
        $other = User::factory()->role('reader')->create();
        $second = $this->pendingRequest($other, 'subject_access', $target);
        $other->forceFill(['subject_access_at' => now()->subDay()])->save();
        $this->post('/admin/rollenantraege/'.$second->id.'/bestaetigen')->assertSessionHasErrors('request');
        $this->assertSame('pending', $second->refresh()->status);
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.role_granted')->exists());
    }

    public function test_zusatzrolle_auskunft_entziehen_mit_geschaeftsnummer_und_mitteilung(): void
    {
        $admin = $this->signIn('admin');
        $target = User::factory()->role('editor')->subjectAccess()->create(['email' => 'auskunft@example.org']);
        $without = User::factory()->role('editor')->create();

        $this->get('/admin/benutzer/'.$target->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('subjectAccess.effective', true)
            ->where('subjectAccess.since', fn ($since): bool => is_string($since)));
        $this->post('/admin/benutzer/'.$target->id.'/auskunft-entziehen', ['mandate_reference' => ''])->assertSessionHasErrors('mandate_reference');
        $this->post('/admin/benutzer/'.$target->id.'/auskunft-entziehen', ['mandate_reference' => 'Erika Müller'])->assertSessionHasErrors('mandate_reference');
        $this->post('/admin/benutzer/'.$without->id.'/auskunft-entziehen', ['mandate_reference' => 'DS-2027/10'])->assertSessionHasErrors('subject_access');
        $this->post('/admin/benutzer/'.$admin->id.'/auskunft-entziehen', ['mandate_reference' => 'DS-2027/10'])->assertSessionHasErrors('subject_access');
        $this->assertNotNull($target->refresh()->subject_access_at);

        // ohne frische Bestätigung mit dem zweiten Faktor abgewiesen
        $this->travel(11)->minutes();
        $this->post('/admin/benutzer/'.$target->id.'/auskunft-entziehen', ['mandate_reference' => 'DS-2027/10'])->assertRedirect('/admin/bestaetigen');
        $this->assertNotNull($target->refresh()->subject_access_at);
        $this->travelBack();

        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->post('/admin/benutzer/'.$target->id.'/auskunft-entziehen', ['mandate_reference' => 'DS-2027/10'])->assertRedirect();
        $target->refresh();
        $this->assertNull($target->subject_access_at);
        $this->assertSame('editor', $target->role);
        $event = DB::table('security_events')->where('action', 'subject_access.role_revoked')->first();
        $this->assertNotNull($event);
        $this->assertSame('DS-2027/10', $event->reason);
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertStringContainsString('"via":"ui"', (string) $event->details);
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'withdrawn' && $mail->hasTo('auskunft@example.org'));
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'withdrawn' && $mail->hasTo('schulleitung@example.org'));

        // erneut entziehen (z. B. zweiter Tab): Fehler, kein zweiter Protokolleintrag, keine zweite Mitteilung
        $this->post('/admin/benutzer/'.$target->id.'/auskunft-entziehen', ['mandate_reference' => 'DS-2027/10'])->assertSessionHasErrors('subject_access');
        $this->assertSame(1, DB::table('security_events')->where('action', 'subject_access.role_revoked')->count());
        $this->assertCount(1, Mail::queued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->kind === 'withdrawn' && $mail->hasTo('auskunft@example.org')));

        // ohne users.manage keine Route
        $this->signIn('school_head');
        $this->post('/admin/benutzer/'.$target->id.'/auskunft-entziehen', ['mandate_reference' => 'DS-2027/11'])->assertForbidden();
    }

    public function test_mailtext_zusatzrolle_auskunft(): void
    {
        config(['registry.accounts.role_request_days' => 7]);
        $render = fn (string $kind, string $reference, bool $additional = false): string => (string) (new RoleRequestMail($kind, 'Erfundene Person', 'Auskunft', $reference, $additional))
            ->content()->with['body'];
        $text = $render('withdrawn', 'DS-2027/12');
        $this->assertStringContainsString('Zusatzrolle «Auskunft» entzogen (Auftrag DS-2027/12)', $text);
        $this->assertStringContainsString('an die Person und an die Schulleitung', $text);
        $this->assertStringContainsString('zugewiesen (Auftrag DS-2027/13)', $render('granted', 'DS-2027/13'));
        $this->assertStringNotContainsString('(Auftrag', $render('withdrawn', ''));
        $this->assertSame('Zusatzrolle entzogen: Auskunft', (new RoleRequestMail('withdrawn', 'Erfundene Person', 'Auskunft', ''))->envelope()->subject);

        // Antrag auf die Zusatzrolle: Bestätigung wie jeder Rollenantrag durch eine zweite berechtigte Person
        $requested = $render('requested', 'DS-2027/14', true);
        $this->assertStringContainsString('Zusatzrolle «Auskunft» beantragt (Auftrag DS-2027/14)', $requested);
        $this->assertStringContainsString('Die Hauptrolle bleibt. Eine zweite berechtigte Person muss den Antrag innert 7 Tagen bestätigen.', $requested);
        $this->assertStringNotContainsString('Die Schulleitung muss', $requested);
        $this->assertSame('Zusatzrolle beantragt: Auskunft', (new RoleRequestMail('requested', 'Erfundene Person', 'Auskunft', 'DS-2027/14', true))->envelope()->subject);
        $this->assertSame('Rolle beantragt: Schulleitung', (new RoleRequestMail('requested', 'Erfundene Person', 'Schulleitung', 'DS-2027/14'))->envelope()->subject);
    }
}
