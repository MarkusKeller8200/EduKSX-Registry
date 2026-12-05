<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Auth\TwoFactor;
use App\Mail\AccountInvitationMail;
use App\Mail\AccountNoticeMail;
use App\Mail\RoleRequestMail;
use App\Models\RoleRequest;
use App\Models\User;
use Database\Factories\UserFactory;
use EduKSX\Core\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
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
        foreach (['reader', 'editor', 'special_needs', 'school_head'] as $role) {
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
        $this->assertStringContainsString($user->id, (string) $event->details);
    }

    public function test_einladungslink_verfaellt(): void
    {
        $user = User::factory()->role('reader')->create();
        $link = AccountAdministration::passwordLink($user);

        $this->travel(73)->hours();
        $this->get($link)->assertForbidden();
    }

    public function test_sensible_rolle_nicht_direkt(): void
    {
        $this->signIn('admin');
        $target = User::factory()->role('editor')->create();

        $this->post('/admin/benutzer', ['name' => 'X', 'email' => 'x@example.org', 'role' => 'school_head'])->assertSessionHasErrors('role');
        $this->put('/admin/benutzer/'.$target->id.'/rolle', ['role' => 'special_needs'])->assertSessionHasErrors('role');
        $this->assertSame('editor', $target->refresh()->role);
    }

    public function test_eigenes_konto_nicht_sperren_und_rolle_nicht_aendern(): void
    {
        $admin = $this->signIn('admin');

        $this->put('/admin/benutzer/'.$admin->id.'/rolle', ['role' => 'reader'])->assertSessionHasErrors('role');
        $this->post('/admin/benutzer/'.$admin->id.'/sperren')->assertSessionHasErrors('account');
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

        // Sperren ist nicht heikel im Sinne der Auflage und geht ohne neue Bestätigung
        $this->travel(11)->minutes();
        $this->post('/admin/benutzer/'.$target->id.'/sperren')->assertRedirect();
        $this->assertFalse($target->refresh()->isActive());
    }

    public function test_geschuetzte_konten_kein_email_und_kein_2fa_reset(): void
    {
        $this->signIn('admin');
        foreach (['admin', 'school_head', 'special_needs'] as $role) {
            $target = User::factory()->role($role)->withTwoFactor()->create();

            $this->put('/admin/benutzer/'.$target->id, ['name' => $target->name, 'email' => 'geaendert-'.$role.'@example.org'])
                ->assertSessionHasErrors('email');
            $this->post('/admin/benutzer/'.$target->id.'/zwei-faktor-zuruecksetzen')->assertSessionHasErrors('account');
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
        $target = User::factory()->role('editor')->withTwoFactor()->create(['email' => 'alt@example.org']);

        $this->post('/admin/benutzer/'.$target->id.'/zwei-faktor-zuruecksetzen')->assertRedirect();
        $this->assertFalse($target->refresh()->hasTwoFactor());
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'mfa_reset' && $mail->hasTo('alt@example.org'));

        $this->put('/admin/benutzer/'.$target->id, ['name' => $target->name, 'email' => 'neu-adresse@example.org'])->assertRedirect();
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

    public function test_konto_einer_anderen_organisation_nicht_erreichbar(): void
    {
        $this->signIn('admin');
        $foreign = User::factory()->role('editor')->create();
        DB::table('users')->where('id', $foreign->id)->update(['organization_id' => '01937a00-0000-7000-8000-0000000000ff']);

        $this->get('/admin/benutzer/'.$foreign->id)->assertNotFound();
        $this->post('/admin/benutzer/'.$foreign->id.'/sperren')->assertNotFound();
        $this->put('/admin/benutzer/'.$foreign->id.'/rolle', ['role' => 'reader'])->assertNotFound();
        $this->get('/admin/benutzer')->assertInertia(fn (AssertableInertia $page) => $page->has('users', 1));
    }
}
