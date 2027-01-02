<?php

namespace Tests\Feature;

use App\Access\PasswordLinks;
use App\Access\PrimaryStaff;
use App\Access\RegistryAccounts;
use App\Access\SubjectAccessRole;
use App\Auth\TwoFactor;
use App\Mail\AccountConfirmationMail;
use App\Mail\AccountInvitationMail;
use App\Mail\AccountNoticeMail;
use App\Mail\RoleRequestMail;
use App\Models\SendingMunicipality;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Konten direkt anlegen und E-Mail-Adresse bestätigen (#593, KONZEPT-ADMIN AD47, Auflagen 1640–1648). Nur erfundene Konten. */
final class DirectAccountTest extends TestCase
{
    use RefreshDatabase;

    private const START = 'start-passwort-2027-x';

    private const OWN = 'mein-eigenes-passwort-2027';

    private const EMAIL = 'neu@example.org';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_direkt_anlegen_bestaetigen_und_anmelden(): void
    {
        $this->signIn('admin');
        $user = $this->direct();

        $this->assertTrue($user->isUnconfirmed());
        $this->assertTrue(Hash::check(self::START, $user->password));
        Mail::assertNotQueued(AccountInvitationMail::class);
        $mail = $this->confirmation(self::EMAIL);
        $this->assertStringNotContainsString(self::START, $mail->render());
        $this->assertStringNotContainsString('Lesen', $mail->render());
        $this->get('/admin/benutzer')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('users', fn ($users): bool => collect($users)->firstWhere('email', self::EMAIL)['unconfirmed'] === true));

        // richtiges Startpasswort allein öffnet nichts und nennt den Grund, ein falsches nicht
        auth()->logout();
        $this->post('/anmelden', ['email' => self::EMAIL, 'password' => self::START])
            ->assertSessionHasErrors(['email' => 'Bitte zuerst die E-Mail-Adresse bestätigen: Der Link steht in der E-Mail zu Ihrem Konto. Ist er abgelaufen, sendet ihn die Schulverwaltung erneut.']);
        $this->assertNull(session(TwoFactor::SESSION_PENDING_ID));
        $this->post('/anmelden', ['email' => self::EMAIL, 'password' => 'falsch-falsch-falsch'])
            ->assertSessionHasErrors(['email' => 'E-Mail oder Passwort stimmt nicht.']);

        // der Aufruf allein (Mail-Scanner) bestätigt nichts
        $this->get($mail->link)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('auth/konto-bestaetigen')->where('account', self::EMAIL));
        $this->assertTrue($user->refresh()->isUnconfirmed());

        $this->post($mail->link, $this->form('falsches-startpasswort'))->assertSessionHasErrors('initial_password');
        $this->post($mail->link, $this->form(self::START, self::START))->assertSessionHasErrors('password');
        $this->assertTrue($user->refresh()->isUnconfirmed());

        $this->post($mail->link, $this->form())->assertRedirect(route('login'));
        $this->assertFalse($user->refresh()->isUnconfirmed());
        $this->get($mail->link)->assertForbidden();
        $this->post('/anmelden', ['email' => self::EMAIL, 'password' => self::START])->assertSessionHasErrors('email');
        $this->post('/anmelden', ['email' => self::EMAIL, 'password' => self::OWN])->assertRedirect(route('two-factor.setup'));

        $events = DB::table('security_events')->get()->toJson();
        $this->assertStringContainsString('account.email_confirmed', $events);
        foreach ([self::START, self::OWN, self::EMAIL] as $secret) {
            $this->assertStringNotContainsString($secret, $events);
        }
    }

    public function test_startpasswort_noetig_und_nach_regeln(): void
    {
        $this->signIn('admin');
        $data = ['name' => 'Neu', 'email' => self::EMAIL, 'role' => 'reader', 'direct' => true];

        $this->post('/admin/benutzer', $data)->assertSessionHasErrors('initial_password');
        $this->post('/admin/benutzer', $data + ['initial_password' => 'kurz'])->assertSessionHasErrors('initial_password')
            ->assertSessionMissing('_old_input.initial_password');
        $this->post('/admin/benutzer', ['role' => 'admin', 'initial_password' => self::START] + $data)->assertSessionHasErrors('role');
        $this->assertFalse(User::query()->where('email', self::EMAIL)->exists());

        // Einladung: ein mitgeschicktes Passwort zählt nicht
        $this->post('/admin/benutzer', ['direct' => false, 'initial_password' => self::START] + $data)->assertSessionHasNoErrors();
        $user = User::query()->where('email', self::EMAIL)->sole();
        $this->assertFalse($user->isUnconfirmed());
        $this->assertFalse(Hash::check(self::START, $user->password));
        Mail::assertQueued(AccountInvitationMail::class);
    }

    public function test_link_verfaellt_und_laesst_sich_erneut_senden(): void
    {
        $this->signIn('admin');
        $user = $this->direct();
        $link = $this->confirmation(self::EMAIL)->link;
        auth()->logout();
        $this->flushSession();
        // 14 Tage gültig (#734)
        $this->travel(13)->days();
        $this->get($link)->assertOk();
        $this->travel(25)->hours();
        $this->get($link)->assertForbidden();

        Mail::fake();
        $this->signIn('admin');
        $this->post('/admin/benutzer/'.$user->id.'/bestaetigung')->assertSessionHasNoErrors();
        $this->post($this->confirmation(self::EMAIL)->link, $this->form())->assertRedirect(route('login'));
        $this->post('/admin/benutzer/'.$user->id.'/bestaetigung')->assertSessionHasErrors('invitation');
    }

    public function test_gesperrtes_konto_laesst_sich_nicht_bestaetigen(): void
    {
        $this->signIn('admin');
        $user = $this->direct();
        $link = $this->confirmation(self::EMAIL)->link;
        $this->post('/admin/benutzer/'.$user->id.'/sperren', ['reason' => 'left'])->assertSessionHasNoErrors();

        $this->post($link, $this->form())->assertForbidden();
        $this->post('/admin/benutzer/'.$user->id.'/bestaetigung')->assertSessionHasErrors('invitation');
        $this->assertTrue($user->refresh()->isUnconfirmed());
    }

    public function test_einladung_ersetzt_das_startpasswort(): void
    {
        $this->signIn('admin');
        $user = $this->direct();
        $link = $this->confirmation(self::EMAIL)->link;

        $this->post('/admin/benutzer/'.$user->id.'/einladung')->assertSessionHasNoErrors();
        $this->assertFalse(Hash::check(self::START, $user->refresh()->password));
        $this->get($link)->assertForbidden();
        Mail::assertQueued(AccountInvitationMail::class, fn (AccountInvitationMail $mail): bool => $mail->hasTo(self::EMAIL));
    }

    public function test_keine_weiteren_rechte_vor_der_bestaetigung(): void
    {
        $this->signIn('admin');
        $user = $this->direct();
        foreach (['admin', User::SUBJECT_ACCESS] as $role) {
            $this->post('/admin/benutzer/'.$user->id.'/rollenantrag', ['role' => $role, 'mandate_reference' => 'SB-2027-1'])->assertSessionHasErrors('role');
        }
        $this->assertSame(0, DB::table('role_requests')->count());
        $this->assertFalse($user->isInUse());
        $this->assertFalse(User::query()->inUse()->whereKey($user->id)->exists());
    }

    public function test_adressaenderung_verlangt_neue_bestaetigung(): void
    {
        $this->signIn('admin');
        $user = User::factory()->role('editor')->withTwoFactor()->create(['email' => 'alt@example.org']);
        $user->forceFill(['last_login_on' => today()])->save();

        $this->put('/admin/benutzer/'.$user->id, ['name' => $user->name, 'email' => self::EMAIL, 'check' => 'in_person'])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->isUnconfirmed());
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->hasTo('alt@example.org'));
        auth()->logout();
        $this->post('/anmelden', ['email' => self::EMAIL, 'password' => UserFactory::PASSWORD])->assertSessionHasErrors('email');

        // nie automatisch gelöscht, und der Link lässt sich erneut senden
        $this->travel(40)->days();
        $this->artisan('registry:primar-personen-aufraeumen')->assertSuccessful();
        Mail::fake();
        $this->flushSession();
        $this->signIn('admin');
        $this->post('/admin/benutzer/'.$user->id.'/bestaetigung')->assertSessionHasNoErrors();
        $mail = $this->confirmation(self::EMAIL);
        $this->assertTrue($mail->changed);
        $this->assertStringNotContainsString('Startpasswort', $mail->render());
        auth()->logout();
        $this->get($mail->link)->assertOk();
        $this->post($mail->link, ['password' => self::OWN, 'password_confirmation' => self::OWN])->assertRedirect(route('login'));
        $this->assertFalse($user->refresh()->isUnconfirmed());
        $this->post('/anmelden', ['email' => self::EMAIL, 'password' => self::OWN])->assertRedirect(route('login.code'));
    }

    public function test_tippfehler_in_der_adresse_vor_der_bestaetigung(): void
    {
        $this->signIn('admin');
        $user = $this->direct();
        $old = $this->confirmation(self::EMAIL)->link;

        $this->put('/admin/benutzer/'.$user->id, ['name' => $user->name, 'email' => 'richtig@example.org'])->assertSessionHasNoErrors();
        Mail::assertNotQueued(AccountNoticeMail::class);
        $this->get($old)->assertForbidden();
        $this->post($this->confirmation('richtig@example.org')->link, $this->form())->assertRedirect(route('login'));
    }

    public function test_schulgemeinde_direkt_ohne_einschulung(): void
    {
        $municipality = SendingMunicipality::factory()->create(['name' => 'Beispielhausen', 'domain' => 'beispielhausen.example']);
        $url = '/verwaltung/schulen/'.$municipality->id.'/konten';
        $data = ['name' => 'Petra Meier', 'email' => 'p.meier@beispielhausen.example', 'initial_password' => self::START];
        $this->signIn('reader');
        $this->post($url, $data)->assertForbidden();

        $this->signIn('admin');
        $this->post($url, ['email' => 'p.meier@andere.example'] + $data)->assertSessionHasErrors('email');
        $this->post($url, $data)->assertSessionHasNoErrors();
        $user = User::query()->where('email', $data['email'])->sole();
        $this->assertSame(User::PRIMARY_OFFICE_ADMIN, $user->role);
        $this->assertSame($municipality->id, $user->sending_municipality_id);
        $this->assertTrue($user->isUnconfirmed());

        // bestehendes Konto nie überschreiben (Auflage 1642)
        $this->post($url, ['initial_password' => 'ein-anderes-passwort-9'] + $data)->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check(self::START, $user->refresh()->password));

        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('municipalities.0.accounts.0.status', 'unconfirmed')->where('municipalities.0.open', true)->where('municipalities.0.will_be_admin', true));
        $this->post('/verwaltung/schulen/konten/'.$user->id.'/bestaetigung')->assertSessionHasNoErrors();
        $this->post($this->confirmation($data['email'])->link, $this->form())->assertRedirect(route('login'));
        $this->assertFalse($user->refresh()->isUnconfirmed());
    }

    public function test_verlangt_frische_bestaetigung(): void
    {
        $municipality = SendingMunicipality::factory()->create(['domain' => 'beispielhausen.example']);
        $this->signIn('admin');
        $this->travel(11)->minutes();
        $this->post('/verwaltung/schulen/'.$municipality->id.'/konten', ['name' => 'P', 'email' => 'p@beispielhausen.example', 'initial_password' => self::START]);
        $this->assertFalse(User::query()->where('email', 'p@beispielhausen.example')->exists());
    }

    public function test_nie_bestaetigte_konten_nach_30_tagen_geloescht(): void
    {
        $this->signIn('admin');
        $user = $this->direct();
        $this->travel(29)->days();
        $this->artisan('registry:primar-personen-aufraeumen')->assertSuccessful();
        $this->assertTrue(User::query()->whereKey($user->id)->exists());
        $this->travel(2)->days();
        $this->artisan('registry:primar-personen-aufraeumen')->assertSuccessful();
        $this->assertFalse(User::query()->whereKey($user->id)->exists());
    }

    public function test_notfall_macht_startpasswoerter_ungueltig(): void
    {
        $this->signIn('admin');
        $user = $this->direct();
        $link = $this->confirmation(self::EMAIL)->link;
        $this->travel(80)->hours();   // älter als die Gültigkeit eines Links

        $this->assertSame(1, PasswordLinks::revokeOpen());
        $this->assertFalse(Hash::check(self::START, $user->refresh()->password));
        $this->assertFalse($user->isUnconfirmed());   // gilt als eingeladen: Der nächste Link kommt aus der Einladung
        $this->travelBack();
        $this->get($link)->assertForbidden();
    }

    public function test_neue_adresse_und_neuer_zweiter_faktor_nicht_durch_eine_person(): void
    {
        $first = $this->signIn('admin');
        $without = User::factory()->role('editor')->create();
        $without->forceFill(['last_login_on' => today()])->save();
        $this->put('/admin/benutzer/'.$without->id, ['name' => $without->name, 'email' => 'fremd@example.org', 'check' => 'in_person'])->assertSessionHasErrors('email');

        $user = $this->changed();
        $this->post('/admin/benutzer/'.$user->id.'/zwei-faktor-zuruecksetzen')->assertSessionHasErrors('account');
        $this->put('/admin/benutzer/'.$user->id.'/rolle', ['role' => 'reader'])->assertSessionHasErrors('role');
        $link = $this->confirmation(self::EMAIL)->link;
        $this->post($link, ['password' => self::OWN, 'password_confirmation' => self::OWN])->assertRedirect(route('login'));
        $this->assertNull($user->refresh()->confirmed_email);
        $this->post('/admin/benutzer/'.$user->id.'/zwei-faktor-zuruecksetzen')->assertSessionHasErrors('account');
        $this->assertTrue($user->refresh()->hasTwoFactor());

        User::factory()->role('admin')->withTwoFactor()->create();   // die zweite Person
        // später nur zu zweit, solange der Faktor von vor der Änderung stammt (#606)
        $user->forceFill(['email_changed_at' => now()->subDays(8), 'two_factor_confirmed_at' => now()->subDays(30), 'role' => 'reader', 'role_changed_at' => null, 'password_set_by_other_at' => null])->save();
        $this->get('/admin/benutzer/'.$user->id)->assertInertia(fn (AssertableInertia $p) => $p->where('access.can_reset', true)->where('access.second_person', true)->where('access.address_changed', true)->where('access.code_required', true));
        $this->post('/admin/benutzer/'.$user->id.'/zwei-faktor-zuruecksetzen', ['with_code' => true, 'check' => 'in_person'])->assertSessionHasNoErrors()->assertSessionMissing('factorCode');
        $this->assertTrue($user->refresh()->hasTwoFactor());
        $this->post('/admin/benutzer/'.$user->id.'/zwei-faktor-bestaetigen')->assertSessionHasErrors('account');   // nie dieselbe Person
        $this->assertTrue($user->refresh()->hasTwoFactor());
        $this->flushSession();
        $second = $this->signIn('admin');
        // wer die Adresse geändert hat, bestätigt auch den Antrag einer anderen Person nicht
        DB::table('security_events')->where('action', 'account.email_changed')->update(['actor_id' => $second->id]);
        $this->get('/admin/benutzer/'.$user->id)->assertInertia(fn (AssertableInertia $p) => $p->where('access.request.block_reason', fn (?string $r): bool => str_contains((string) $r, 'E-Mail-Adresse')));
        $this->post('/admin/benutzer/'.$user->id.'/zwei-faktor-bestaetigen')->assertSessionHasErrors('account');
        DB::table('security_events')->where('action', 'account.email_changed')->update(['actor_id' => $first->id]);
        $this->post('/admin/benutzer/'.$user->id.'/zwei-faktor-bestaetigen')->assertSessionHasNoErrors()->assertSessionHas('factorCode');
        $this->assertFalse($user->refresh()->hasTwoFactor());
        $this->assertTrue(RegistryAccounts::resetNeedsTwo($user));   // verfällt der Link, braucht es wieder zwei

        // danach neu eingerichtet: wieder wie jedes Konto
        $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        $this->assertFalse(RegistryAccounts::resetNeedsTwo($user->refresh()));
    }

    public function test_mitteilungen_nur_an_bestaetigte_adressen(): void
    {
        $this->signIn('admin');
        $user = $this->changed();
        Mail::fake();
        $this->put('/admin/benutzer/'.$user->id, ['name' => $user->name, 'email' => 'dritte@example.org', 'check' => 'in_person'])->assertSessionHasNoErrors();
        $this->post('/admin/benutzer/'.$user->id.'/sperren', ['reason' => 'left'])->assertSessionHasNoErrors();
        Mail::assertQueued(AccountNoticeMail::class, 2);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->hasTo('alt@example.org'));
        Mail::assertNotQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => ! $mail->hasTo('alt@example.org'));

        // Entzug der Zusatzrolle: ebenfalls nur an die bestätigte Adresse
        SubjectAccessRole::notify('withdrawn', $user->refresh(), 'SB-2027-1');
        Mail::assertQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->hasTo('alt@example.org'));
        Mail::assertNotQueued(RoleRequestMail::class, fn (RoleRequestMail $mail): bool => $mail->hasTo('dritte@example.org'));

        // Entsperren: statt «Sie können sich wieder anmelden» die Bestätigung
        Mail::fake();
        $this->post('/admin/benutzer/'.$user->id.'/entsperren', ['check' => 'in_person'])->assertSessionHasNoErrors();
        Mail::assertNotQueued(AccountNoticeMail::class);
        $this->assertTrue($this->confirmation('dritte@example.org')->changed);

        // nie bestätigt: gar keine Mitteilung
        $direct = $this->direct();
        $this->post('/admin/benutzer/'.$direct->id.'/sperren', ['reason' => 'left'])->assertSessionHasNoErrors();
        Mail::assertNotQueued(AccountNoticeMail::class);
    }

    public function test_primar_admin_hebt_die_bestaetigung_nicht_auf(): void
    {
        $municipality = SendingMunicipality::factory()->create(['domain' => 'beispielhausen.example']);
        $user = User::factory()->role(User::PRIMARY_OFFICE)->withTwoFactor()->create(['email' => 'p@beispielhausen.example', 'sending_municipality_id' => $municipality->id]);
        $user->forceFill(['last_login_on' => today(), 'email_unconfirmed_since' => now()])->save();
        $admin = User::factory()->role(User::PRIMARY_OFFICE_ADMIN)->withTwoFactor()->create(['email' => 'a@beispielhausen.example', 'sending_municipality_id' => $municipality->id]);

        $this->expectException(ValidationException::class);
        try {
            app(PrimaryStaff::class)->resetPassword($admin, $user);
        } finally {
            $this->assertTrue($user->refresh()->isUnconfirmed());
            $this->assertTrue(PrimaryStaff::hasActiveAdmin($municipality));
            $admin->forceFill(['email_unconfirmed_since' => now()])->save();
            $this->assertFalse(PrimaryStaff::hasActiveAdmin($municipality));
        }
    }

    /** Benutztes Konto mit geänderter, noch nicht bestätigter Adresse */
    private function changed(): User
    {
        $user = User::factory()->role('editor')->withTwoFactor()->create(['email' => 'alt@example.org']);
        $user->forceFill(['last_login_on' => today()])->save();
        $this->put('/admin/benutzer/'.$user->id, ['name' => $user->name, 'email' => self::EMAIL, 'check' => 'in_person'])->assertSessionHasNoErrors();

        return $user->refresh();
    }

    private function direct(): User
    {
        $this->post('/admin/benutzer', ['name' => 'Neue Person', 'email' => self::EMAIL, 'role' => 'reader', 'direct' => true, 'initial_password' => self::START])
            ->assertSessionHasNoErrors()->assertRedirect();

        return User::query()->where('email', self::EMAIL)->sole();
    }

    private function confirmation(string $email): AccountConfirmationMail
    {
        $mail = Mail::queued(AccountConfirmationMail::class, fn (AccountConfirmationMail $mail): bool => $mail->hasTo($email))->last();
        $this->assertInstanceOf(AccountConfirmationMail::class, $mail);

        return $mail;
    }

    /** @return array<string, string> */
    private function form(string $initial = self::START, string $own = self::OWN): array
    {
        return ['initial_password' => $initial, 'password' => $own, 'password_confirmation' => $own];
    }
}
