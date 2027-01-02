<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Access\AccountErasure;
use App\Access\Ident\IdentAccounts;
use App\Access\Ident\IdentHeld;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentNewAccounts;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Access\Ident\IdentStatus;
use App\Access\PasswordLinks;
use App\Access\RoleModel;
use App\Http\Middleware\EnsureRecentTwoFactor;
use App\Mail\AccountDeletionMail;
use App\Mail\AccountInvitationMail;
use App\Mail\AccountNoticeMail;
use App\Mail\DueAccountsMail;
use App\Models\User;
use App\Retention\Categories\UnusedStaffAccountCategory;
use App\Support\Organization;
use App\Support\RegistrySettings;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\UserFactory;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Federation\AccountOffer;
use EduKSX\Core\Federation\AuthMode;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Testing\ReleasedState;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;
use Tests\WithIdent;

/** Neue Konten aus EduKSX-Ident, Zustand ohne Passwort, Sperrgrund und Umstellen (#432, Plan C2). */
final class IdentNewAccountsTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures, WithIdent;

    private const EMAIL = 'neue.person@schule.example';

    private int $security = 0;

    /** Alles bereit und eingeschaltet. */
    private function ready(string ...$roles): void
    {
        Mail::fake();
        $this->switchOn();
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001', 'new_accounts' => true]]);
        app(Settings::class)->set([RegistrySettings::ALLOWED_DOMAINS => 'schule.example', RegistrySettings::PRIVACY_URL => 'https://schule.example/datenschutz']);
        IdentRoles::apply();
        $this->ident->organization = Organization::id();
        $this->ident->mfa = true;
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        $this->assertTrue(AccessState::applyState([
            'organization_id' => Organization::id(), 'module' => 'registry', 'security_version' => ++$this->security, 'configuration_version' => $this->ident->version,
            'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'complete' => true, 'released' => ReleasedState::of(), 'entries' => [],
        ]));
        $this->profile();
        $this->roles(...($roles !== [] ? $roles : ['secretariat']));
    }

    /** @param array<string, mixed> $claims */
    private function profile(array $claims = []): void
    {
        $this->ident->extraClaims = $claims + ['email' => self::EMAIL, 'email_verified' => true, 'name' => 'Neue Person'];
    }

    private function roles(string ...$roles): void
    {
        $this->ident->roles = ['registry' => array_map(fn (string $role): array => [
            'role' => $role, 'scopes' => ['organization' => Organization::id()], 'inherited' => false, 'assignment' => (string) Str::uuid7(), 'source_role' => 'administration.pupils',
        ], $roles)];
    }

    /** Hinweisseite bestätigen und die zweite Anfrage durchlaufen. */
    private function confirmNotice(): TestResponse
    {
        $response = $this->post(route('eduksx.federation.account.confirm'));
        $response->assertRedirectContains('fake');

        return $this->get($this->ident->authorize((string) $response->headers->get('Location')));
    }

    private function createdAccount(): User
    {
        $this->viaIdent()->assertRedirect(route('eduksx.federation.account'));
        $this->confirmNotice()->assertRedirect(route('eduksx.federation.account.created'));

        return User::query()->where('email', self::EMAIL)->sole();
    }

    private function signOut(): void
    {
        Auth::guard('web')->logout();
        $this->flushSession();
    }

    public function test_ab_werk_entsteht_kein_konto(): void
    {
        $this->ready();
        $this->assertTrue(IdentNewAccounts::enabled());
        config([IdentRoles::SWITCH.'.new_accounts' => false]);
        $this->viaIdent()->assertRedirect(route('eduksx.federation.link'));
        $this->assertSame(0, User::query()->count());
        $this->assertFalse((require config_path('registry.php'))['ident_roles']['new_accounts']);
    }

    public function test_konto_erst_nach_hinweis_und_bestaetigung(): void
    {
        $this->ready();
        $this->viaIdent()->assertRedirect(route('eduksx.federation.account'));
        $this->assertSame(0, User::query()->count());
        $this->assertStringNotContainsString('email', $this->ident->authorizations[0]['scope']);
        $this->get(route('eduksx.federation.account'))->assertOk()
            ->assertSeeInOrder(['Haben Sie schon ein Konto', 'Wozu', 'Ihre Rechte', 'https://schule.example/datenschutz', 'Neues Konto anlegen'])
            ->assertDontSee(self::EMAIL)->assertDontSee('Neue Person');

        $this->confirmNotice()->assertRedirect(route('eduksx.federation.account.created'));
        $user = User::query()->sole();
        $this->assertSame(['Neue Person', self::EMAIL, 'reader'], [$user->name, $user->email, $user->role]);
        $this->assertTrue($user->isIdentOnly());
        $this->assertFalse($user->hasTwoFactor());
        $this->assertTrue(IdentityLinks::isLinked($user->id));
        $this->assertDatabaseMissing('access_assignments', ['subject' => $user->id]);
        $this->assertAuthenticatedAs($user);
        $this->get(route('eduksx.federation.account.created'))->assertOk()->assertSee('Neue Person')->assertSee(self::EMAIL)->assertSee('Stimmt etwas nicht?');

        // Rechte nur aus der Sitzung
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertTrue(RoleModel::shows($user, 'transition_rounds.read'));
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_created' && $mail->hasTo(self::EMAIL));
        Mail::assertNotQueued(AccountInvitationMail::class);
        $this->assertSame([], PasswordLinks::open());

        $events = (string) json_encode(DB::table('security_events')->get());
        $this->assertStringContainsString('account.created', $events);
        foreach ([self::EMAIL, 'Neue Person', $this->ident->subject] as $value) {
            $this->assertStringNotContainsString($value, $events);
        }
    }

    /** N1: Welche Funktionen ein Konto begründen. */
    #[DataProvider('assignments')]
    public function test_nur_mit_funktion_der_verwaltung_sek(array $roles, bool $offered): void
    {
        $this->ready(...$roles);
        $this->viaIdent()->assertRedirect(route($offered ? 'eduksx.federation.account' : 'eduksx.federation.link'));
        $this->assertSame(0, User::query()->count());
    }

    /** @return array<string, array{list<string>, bool}> */
    public static function assignments(): array
    {
        return [
            'Bearbeiten' => [['editor'], true],
            'nur Halt' => [['audit_hold'], false],
            'nur Entwicklermodus' => [['developer'], false],
            'Entwicklermodus und Technik' => [['developer', 'technician'], true],
            'Halt und Schulleitung' => [['audit_hold', 'school_head'], true],
            'Primarschulgemeinde' => [['primary_office'], false],
            'Primar und Sek' => [['editor', 'primary_office'], false],
        ];
    }

    /** Eine neue Rolle im Manifest muss jemand bewusst einordnen. */
    public function test_jede_rolle_ist_eingeordnet(): void
    {
        $known = [...IdentNewAccounts::ROLES, ...IdentNewAccounts::EXCLUDED, 'audit_hold', IdentNewAccounts::DEVELOPER, 'emergency'];
        $roles = array_keys((require config_path('access/core.php'))['roles']);
        $this->assertEqualsCanonicalizing($roles, $known);
    }

    /** N3: ohne brauchbare Angaben kein Konto, ohne Grund auf der Seite. */
    #[DataProvider('profiles')]
    public function test_ohne_brauchbare_angaben_kein_konto(array $claims): void
    {
        $this->ready();
        $other = $this->account();
        DB::table('users')->where('id', $other->id)->update(['email' => 'vergeben@schule.example', 'name' => 'Andere Person']);
        $this->profile($claims);
        $this->viaIdent();
        $this->confirmNotice()->assertRedirect(route('eduksx.federation.link'));

        $this->assertSame(1, User::query()->count());
        $this->assertSame('Andere Person', $other->refresh()->name);
        $this->assertFalse(IdentityLinks::isLinked($other->id));
        $this->assertGuest();
        $this->get(route('eduksx.federation.link'))->assertOk()->assertSee('Hier ist keines entstanden')->assertDontSee('vergeben');
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function profiles(): array
    {
        return [
            'nicht bestätigt' => [['email_verified' => false]],
            'ohne Adresse' => [['email' => null]],
            'vergeben, andere Schreibweise' => [['email' => 'Vergeben@Schule.example']],
            'fremde Domain' => [['email' => 'neue.person@fremd.example']],
            'Subdomain' => [['email' => 'neue.person@eltern.schule.example']],
            'ohne Name' => [['name' => null]],
        ];
    }

    /** N2, N3: Einrichtung unvollständig. */
    public function test_ohne_domains_oder_datenschutzhinweis_kein_konto(): void
    {
        $this->ready();
        app(Settings::class)->set([RegistrySettings::PRIVACY_URL => '']);
        $this->viaIdent()->assertRedirect(route('eduksx.federation.link'));
        $this->assertStringContainsString('Datenschutzhinweis', $this->check('Neue Konten')['text']);

        app(Settings::class)->set([RegistrySettings::PRIVACY_URL => 'https://schule.example/datenschutz', RegistrySettings::ALLOWED_DOMAINS => '']);
        $this->viaIdent()->assertRedirect(route('eduksx.federation.link'));
        $this->assertStringContainsString('Domains', $this->check('Neue Konten')['text']);
        $this->assertSame(0, User::query()->count());
    }

    /** N2: andere Person, abgebrochen, abgelaufen. */
    public function test_zweite_anfrage_nur_fuer_dieselbe_person_und_kurze_zeit(): void
    {
        $this->ready();
        $this->viaIdent();
        $this->ident->subject = 'fake-sub-0002';
        $this->confirmNotice()->assertRedirect('/anmelden');
        $this->assertSame(0, User::query()->count());

        $this->ident->subject = 'fake-sub-0001';
        $this->viaIdent();
        $this->post(route('eduksx.federation.account.cancel'))->assertRedirect('/anmelden');
        $this->assertFalse(session()->has(AccountOffer::SESSION));

        $this->viaIdent();
        $this->travel(11)->minutes();
        $this->post(route('eduksx.federation.account.confirm'))->assertRedirect('/anmelden');
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
    }

    /** N4: Kein Weg setzt nebenbei ein Passwort oder einen zweiten Faktor. */
    public function test_kein_weg_setzt_passwort_oder_faktor(): void
    {
        $this->ready();
        $admin = $this->account('org_admin');
        $user = $this->createdAccount();
        $this->signOut();
        $before = $user->refresh()->password;

        foreach ([['password' => 'Ein-langes-Passwort-1-xyz'], ['two_factor_secret' => 'ABC'], ['two_factor_confirmed_at' => now()]] as $change) {
            $this->assertRefused(LogicException::class, fn () => User::query()->findOrFail($user->id)->forceFill($change)->save());
        }
        $this->assertRefused(LogicException::class, fn () => User::query()->findOrFail($admin->id)->forceFill(['ident_only_at' => now()])->save());
        $accounts = app(AccountAdministration::class);
        $this->assertRefused(ValidationException::class, fn () => $accounts->resendInvitation($this->requestOf($admin), $user));
        $this->assertRefused(ValidationException::class, fn () => $accounts->resetTwoFactor($this->requestOf($admin), $user, true));
        $this->assertRefused(ValidationException::class, fn () => $accounts->update($this->requestOf($admin), $user, $user->name, 'anders@schule.example'));
        $this->artisan('registry:konto-anlegen', ['email' => self::EMAIL, '--zuruecksetzen' => true, '--auftrag' => '2026-1', '--person' => $admin->email])
            ->expectsOutputToContain('kein eigenes Passwort')->assertFailed();
        $this->get(AccountAdministration::passwordLink($user))->assertForbidden();
        $this->assertSame($before, $user->refresh()->password);

        // der Name lässt sich berichtigen, ohne die Verknüpfung zu lösen
        $accounts->update($this->requestOf($admin), $user, 'Neuer Name', self::EMAIL);
        $this->assertSame('Neuer Name', $user->refresh()->name);
        $this->assertTrue(IdentityLinks::isLinked($user->id));
    }

    public function test_datenbank_verweigert_faktor_und_unbekannten_grund(): void
    {
        $this->ready();
        $user = $this->createdAccount();
        foreach (['two_factor_secret' => 'x', 'two_factor_last_step' => 1, 'lock_reason' => 'anderes'] as $column => $value) {
            $this->assertRefused(QueryException::class, fn () => DB::transaction(fn () => DB::table('users')->where('id', $user->id)->update([$column => $value])));
        }
        $this->assertTrue(Schema::hasColumn('users', 'lock_reason'));
    }

    /** N4: Selbst mit einem passenden Passwort keine lokale Anmeldung, mit derselben Antwort wie bei jedem falschen. */
    public function test_keine_anmeldung_mit_passwort(): void
    {
        $this->ready();
        $user = $this->createdAccount();
        $this->signOut();
        DB::table('users')->where('id', $user->id)->update(['password' => bcrypt('Ein-langes-Passwort-1-xyz')]);
        $this->post('/anmelden', ['email' => self::EMAIL, 'password' => 'Ein-langes-Passwort-1-xyz'])->assertSessionHasErrors(['email' => 'E-Mail oder Passwort stimmt nicht.']);
        $this->post('/anmelden', ['email' => 'niemand@schule.example', 'password' => 'Ein-langes-Passwort-1-xyz'])->assertSessionHasErrors(['email' => 'E-Mail oder Passwort stimmt nicht.']);
        $this->assertGuest();
    }

    /** N5: Fallen die Rollen aus Ident weg, endet die Sitzung. */
    public function test_sitzung_gilt_nur_mit_rollen_aus_ident(): void
    {
        $this->ready();
        $user = $this->createdAccount();
        $this->get('/konto/ident')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('identOnlySince', now()->toDateString()));
        config(['eduksx.access_state.ident_url' => null]);
        $this->assertFalse(IdentRoles::enabled());
        $this->assertFalse(IdentLogin::eligible($user));
        $this->get('/konto/ident')->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    /** N6: Niemand löst die einzige Anmeldung direkt. */
    public function test_verknuepfung_laesst_sich_nicht_loesen(): void
    {
        $this->ready();
        $user = $this->createdAccount();
        $this->assertFalse((new IdentAccounts)->hasOtherLogin($user, IdentLogin::PROVIDER));
        // nach dem Rückweg (AU4) zählt ein eigenes Passwort auch neben Ident; dieses Konto hat keines
        $own = User::factory()->role('reader')->create();
        DB::table(AuthMode::TABLE)->insert(['id' => (string) Str::uuid7(), 'mode' => 'mixed', 'provider' => IdentLogin::PROVIDER, 'reason' => 'command', 'changed_at' => now()]);
        foreach ([null, AuthMode::RETURN_OPEN, AuthMode::RETURN_DONE] as $standing) {
            AuthMode::returnedUsing(fn (): ?string => $standing);
            $this->assertSame($standing === AuthMode::RETURN_DONE, (new IdentAccounts)->hasOtherLogin($own, IdentLogin::PROVIDER));
            $this->assertFalse((new IdentAccounts)->hasOtherLogin($user, IdentLogin::PROVIDER));
        }
        AuthMode::returnedUsing(null);
        DB::table(AuthMode::TABLE)->delete();
        $this->withoutMiddleware(EnsureRecentTwoFactor::class)->delete('/konto/ident')->assertSessionHasErrors('ident');
        $this->assertTrue(IdentityLinks::isLinked($user->id));
        IdentTransitions::release(Organization::id());   // sonst braucht die Administration eine Anmeldung über Ident
        $this->signOut();
        $admin = $this->account('org_admin');
        $this->assertSame(IdentLinks::ONLY_LOGIN, IdentLinks::managementProblem($admin, $user));
    }

    public function test_umstellen_mit_neuer_adresse(): void
    {
        $this->ready();
        $person = $this->account('org_admin');
        $user = $this->createdAccount();
        $this->signOut();
        $run = fn (array $options) => $this->artisan('registry:ident-konto-umstellen', ['email' => self::EMAIL] + $options);

        $run(['--person' => $person->email])->expectsOutputToContain('--auftrag')->assertFailed();
        $run(['--auftrag' => '2026-7'])->expectsOutputToContain('--person')->assertFailed();
        $run(['--auftrag' => '2026-7', '--person' => self::EMAIL])->expectsOutputToContain('--person')->assertFailed();
        $run(['--auftrag' => '2026-7', '--person' => $person->email, '--neue-adresse' => 'x@fremd.example'])->expectsOutputToContain('neue Adresse geht nicht')->assertFailed();
        $this->assertTrue($user->refresh()->isIdentOnly());

        $run(['--auftrag' => '2026-7', '--person' => $person->email, '--neue-adresse' => 'Geheiratet@schule.example'])->expectsOutputToContain('keine Rechte')->assertSuccessful();
        $user->refresh();
        $this->assertFalse($user->isIdentOnly());
        $this->assertSame('geheiratet@schule.example', $user->email);
        $this->assertFalse(IdentityLinks::isLinked($user->id));
        $this->assertDatabaseHas(IdentityLinks::BLOCKED_IDENTITIES, ['account_id' => $user->id]);
        $this->assertSame([$user->id], PasswordLinks::open());
        Mail::assertQueued(AccountInvitationMail::class, fn (AccountInvitationMail $mail): bool => $mail->hasTo('geheiratet@schule.example'));
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'email_changed' && $mail->hasTo(self::EMAIL));
        $this->assertDatabaseHas('security_events', ['action' => 'account.ident_converted', 'actor_id' => $person->id]);
        // wer es beauftragt hat, gibt die neue Verknüpfung nicht frei
        $this->assertFalse(IdentLinks::releasers($user)->whereKey($person->id)->exists());

        // Einladung verfallen: derselbe Befehl sendet sie neu, nur an die aktuelle Adresse
        $this->artisan('registry:ident-konto-umstellen', ['email' => $user->email, '--auftrag' => '2026-7', '--person' => $person->email, '--neue-adresse' => 'andere@schule.example'])
            ->expectsOutputToContain('schon umgestellt')->assertFailed();
        $this->artisan('registry:ident-konto-umstellen', ['email' => $user->email, '--auftrag' => '2026-7', '--person' => $person->email])->assertSuccessful();
        Mail::assertQueued(AccountInvitationMail::class, 2);
        $this->assertSame(1, DB::table('security_events')->where('action', 'account.ident_converted')->count());
        $this->get(AccountAdministration::passwordLink($user->refresh()))->assertOk();
    }

    public function test_umstellen_nie_bei_gesperrtem_oder_gewoehnlichem_konto(): void
    {
        $this->ready();
        $person = $this->account('org_admin');
        $local = $this->account();
        $user = $this->createdAccount();
        $options = ['--auftrag' => '2026-7', '--person' => $person->email];
        $this->artisan('registry:ident-konto-umstellen', ['email' => $local->email] + $options)->expectsOutputToContain('eigenes Passwort')->assertFailed();
        IdentAccounts::block($user->id);
        $this->artisan('registry:ident-konto-umstellen', ['email' => self::EMAIL] + $options)->expectsOutputToContain('gesperrt')->assertFailed();
        $this->assertFalse($user->refresh()->isActive());
        $this->assertTrue($user->isIdentOnly());
    }

    /** N8: Gemeldete Löschung, behalten, entsperren, umstellen. */
    public function test_von_behalten_bis_zum_umstellen(): void
    {
        config(['eduksx.account_management.contact' => 'kontrolle@example.org']);
        $this->ready();
        $admin = $this->account('org_admin');
        $person = $this->account('administration.pupils');
        $user = $this->createdAccount();
        $this->signOut();
        IdentHeld::report($user->id, IdentHeld::DELETE);
        $options = ['email' => self::EMAIL, '--auftrag' => '2026-7', '--person' => $person->email];
        $this->artisan('registry:ident-konto-umstellen', $options)->assertFailed();

        app(AccountErasure::class)->keep($admin, $user->refresh(), '2026-8', 'proceeding');
        $this->assertTrue($user->refresh()->isIdentOnly());
        $this->artisan('registry:ident-konto-umstellen', $options)->expectsOutputToContain('gesperrt')->assertFailed();
        $this->unlockAccount($admin, $user);
        $this->artisan('registry:ident-konto-umstellen', $options)->assertSuccessful();
        // weder wer behalten noch wer das Umstellen beauftragt hat
        $this->assertSame([], IdentLinks::releasers($user->refresh())->whereKey([$admin->id, $person->id])->pluck('id')->all());
    }

    /** N13: Rolle entfallen, gesperrt; zurück nur mit Token und Funktion der Verwaltung Sek. */
    public function test_rueckkehr_nur_mit_gueltiger_funktion(): void
    {
        $this->ready();
        $admin = $this->account('org_admin');
        $user = $this->createdAccount();
        $this->signOut();
        (new IdentAccounts)->removeMembership($user->id, Organization::id());
        $user->refresh();
        $this->assertSame([false, IdentReturn::ROLE_ENDED], [$user->isActive(), $user->lock_reason]);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_role_ended');
        $this->assertRefused(ValidationException::class, fn () => $this->unlockAccount($admin, $user));

        foreach (['audit_hold', 'primary_office'] as $role) {
            $this->roles($role);
            $this->viaIdent()->assertRedirect('/anmelden');
            $this->assertFalse($user->refresh()->isActive());
        }
        $this->ident->mfa = false;
        $this->roles('editor');
        $this->viaIdent()->assertRedirect('/anmelden');
        $this->assertFalse($user->refresh()->isActive());

        $this->ident->mfa = true;
        $this->viaIdent()->assertRedirect(route('login.target'));
        $user->refresh();
        $this->assertSame([true, null], [$user->isActive(), $user->lock_reason]);
        $this->assertAuthenticatedAs($user);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_enabled');
    }

    /** 1469: Nur eine Funktion der Verwaltung Sek beendet die Frist nach dem Öffnen; danach öffnet sie auch das wieder gesperrte Konto. */
    public function test_frist_nach_dem_oeffnen_endet_nur_mit_passender_funktion(): void
    {
        $this->ready();
        $user = $this->createdAccount();
        $this->signOut();
        $user->forceFill(['ident_login_due_on' => today()->addDays(5)])->save();

        $this->roles('audit_hold');
        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->assertNotNull($user->refresh()->ident_login_due_on);
        $this->signOut();
        $this->ident->mfa = false;
        $this->roles('editor');
        $this->viaIdent()->assertRedirect('/anmelden');
        $this->assertNotNull($user->refresh()->ident_login_due_on);

        $this->ident->mfa = true;
        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->assertNull($user->refresh()->ident_login_due_on);

        $this->signOut();
        $user->forceFill(['ident_login_due_on' => today()->subDay()])->save();
        $this->assertSame(1, IdentReturn::expire());
        $this->roles('audit_hold');
        $this->viaIdent()->assertRedirect('/anmelden');
        $this->assertSame(IdentReturn::NOT_RETURNED, $user->refresh()->lock_reason);
        $this->roles('editor');
        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->assertSame([true, null, null], [$user->refresh()->isActive(), $user->lock_reason, $user->ident_login_due_on]);
    }

    /** N13: Sperre der Schule und gemeldete Löschung überdauern eine neue Anmeldung. */
    #[DataProvider('strongerLocks')]
    public function test_strengere_sperre_bleibt(Closure $lock): void
    {
        $this->ready();
        $admin = $this->account('org_admin');
        $user = $this->createdAccount();
        $this->signOut();
        (new IdentAccounts)->removeMembership($user->id, Organization::id());
        $lock($admin, $user->refresh(), $this);
        $this->assertNull($user->refresh()->lock_reason);
        $this->viaIdent()->assertRedirect('/anmelden');
        $this->assertFalse($user->refresh()->isActive());
        $this->assertGuest();
    }

    /** #532, ZF9: Eine Sperre aus Ident hebt die Schule nie von Hand auf; es öffnet nur eine Anmeldung über Ident mit gültiger Funktion. */
    public function test_sperre_aus_ident_oeffnet_nur_eine_anmeldung(): void
    {
        $this->ready();
        $admin = $this->account('org_admin');
        $user = $this->createdAccount();
        $this->signOut();
        (new IdentAccounts)->lock($user->id);
        $this->assertSame([false, true, null], [$user->refresh()->isActive(), $user->ident_locked_at !== null, $user->lock_reason]);
        $this->assertRefused(ValidationException::class, fn () => $this->unlockAccount($admin, $user));
        $this->artisan('registry:konto-anlegen', ['email' => $user->email, '--entsperren' => true, '--auftrag' => '2026-1', '--person' => $admin->email])->assertFailed();
        $this->assertFalse($user->refresh()->isActive());

        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->assertSame([true, null], [$user->refresh()->isActive(), $user->ident_locked_at]);
    }

    /** Auflage 2115: Kein Umweg über die Sperre der Schule, die Verknüpfung oder die Adresse; beide Sperren gelten nebeneinander. */
    #[DataProvider('lockOrder')]
    public function test_sperre_aus_ident_ohne_umweg(bool $schoolFirst): void
    {
        $this->ready();
        $admin = $this->account('org_admin');
        $user = $this->account();
        $user->forceFill(['email' => 'bisher@schule.example'])->save();
        $this->linkIdent($user);
        $this->signOut();
        $user = User::query()->findOrFail($user->id);
        $steps = [fn () => $this->lockAccount($admin, $user->refresh()), fn () => (new IdentAccounts)->lock($user->id)];
        foreach ($schoolFirst ? $steps : array_reverse($steps) as $step) {
            $step();
        }
        $this->assertSame(['left', true], [$user->refresh()->lock_cause, $user->ident_locked_at !== null]);
        $this->assertRefused(ValidationException::class, fn () => $this->unlockAccount($admin, $user));
        $this->artisan('registry:konto-anlegen', ['email' => $user->email, '--entsperren' => true, '--auftrag' => '2026-1', '--person' => $admin->email])->expectsOutputToContain('EduKSX-Ident hat dieses Konto gesperrt')->assertFailed();
        $this->assertRefused(ValidationException::class, fn () => app(AccountAdministration::class)->update($this->requestOf($admin), $user, $user->name, 'anders@schule.example'));
        $this->assertFalse($user->refresh()->isActive());
        $this->assertDatabaseCount(Federation::TABLE, 1);
        $this->assertSame($schoolFirst ? 1 : 0, DB::table('security_events')->where('action', 'account.ident_lock_added')->count());

        // die Anmeldung hebt nur die Sperre aus Ident auf, danach entscheidet die Schule
        $this->viaIdent();
        $this->assertGuest();
        $this->assertSame([false, 'left', null], [$user->refresh()->isActive(), $user->lock_cause, $user->ident_locked_at]);
        $this->unlockAccount($admin, $user);
        $this->assertTrue($user->refresh()->isActive());
    }

    /** Ohne Verknüpfung kommt keine Anmeldung über Ident mehr: Sonst bliebe das Konto für immer zu. */
    public function test_sperre_aus_ident_ohne_verknuepfung_hebt_die_schule_auf(): void
    {
        $this->ready();
        $admin = $this->account('org_admin');
        $user = $this->account();
        $this->linkIdent($user);
        (new IdentAccounts)->lock($user->id);
        $this->assertTrue(IdentReturn::lockedByIdent($user->refresh()));
        DB::table(Federation::TABLE)->where('account_id', $user->id)->delete();
        $this->assertFalse(IdentReturn::lockedByIdent($user));
        $this->unlockAccount($admin, $user);
        $this->assertTrue($user->refresh()->isActive());
        $this->assertNull($user->ident_locked_at);
    }

    /** @return array<string, array{bool}> */
    public static function lockOrder(): array
    {
        return ['zuerst die Schule' => [true], 'zuerst Ident' => [false]];
    }

    /** @return array<string, array{Closure(User, User, self): void}> */
    public static function strongerLocks(): array
    {
        return [
            'Schule' => [fn (User $admin, User $user, self $test) => $test->lockAccount($admin, $user)],
            'gelöscht in Ident' => [fn (User $admin, User $user) => IdentHeld::report($user->id, IdentHeld::DELETE)],
        ];
    }

    /** 1457, auch wenn das geladene Konto veraltet ist: Dazwischen gesperrt oder wieder geöffnet. */
    public function test_schule_sperrt_dauerhaft(): void
    {
        $this->ready();
        config([IdentRoles::SWITCH.'.new_accounts' => false]);   // gilt unabhängig vom Schalter
        $admin = $this->account('org_admin');
        $user = $this->account();
        $user->forceFill(['email' => 'bisher@schule.example'])->save();
        $this->linkIdent($user);
        $stale = User::query()->findOrFail($user->id);
        (new IdentAccounts)->removeMembership($user->id, Organization::id());
        $this->assertTrue(IdentReturn::onlyByLogin($user->refresh()));
        $this->artisan('registry:konto-anlegen', ['email' => $user->email, '--zuruecksetzen' => true, '--auftrag' => '2026-1', '--person' => $admin->email])
            ->expectsOutputToContain('Es öffnet sich nur')->assertFailed();
        $this->assertFalse($user->refresh()->isActive());

        $since = $user->disabled_at;
        $this->travel(1)->hours();
        $this->lockAccount($admin, $stale);
        $user->refresh();
        $this->assertSame([null, null], [$user->lock_reason, $user->ident_ended_at]);
        $this->assertTrue($user->disabled_at?->equalTo($since));
        $this->assertStringContainsString('previous_lock_reason', (string) DB::table('security_events')->where('action', 'account.disabled')->orderByDesc('id')->value('details'));

        $this->unlockAccount($admin, $user);
        $this->lockAccount($admin, $stale);
        $this->assertFalse($user->refresh()->isActive());
    }

    /** Ein gewöhnliches Konto stellt der Befehl auch nach dem Zurücksetzen des zweiten Faktors nicht um. */
    public function test_umstellen_nicht_nach_zurueckgesetztem_faktor(): void
    {
        $this->ready();
        $person = $this->account('org_admin');
        $user = $this->account();
        $this->linkIdent($user);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
        $this->assertNotSame([], IdentityLinks::blocks($user->id));
        $this->assertFalse(IdentityLinks::isLinked($user->id));
        $before = $user->refresh()->password;
        $this->artisan('registry:ident-konto-umstellen', ['email' => $user->email, '--auftrag' => '2026-7', '--person' => $person->email])
            ->expectsOutputToContain('eigenes Passwort')->assertFailed();
        $this->assertSame($before, $user->refresh()->password);
    }

    /** 1444, 1455: Bis zur Freigabe weder Verknüpfung noch neues Konto, danach wieder. */
    public function test_geloeste_identitaet_erhaelt_kein_neues_konto(): void
    {
        $this->ready();
        $user = $this->account();
        $this->linkIdent($user);
        $user->forceFill(['email' => 'andere@schule.example'])->save();   // löst die Verknüpfung (VK14)
        $row = DB::table(IdentityLinks::BLOCKED_IDENTITIES)->sole();
        $this->assertSame($user->id, $row->account_id);
        $this->assertStringNotContainsString($this->ident->subject, (string) json_encode($row));
        $this->assertSame(now()->addMonthsNoOverflow(12)->toDateString(), IdentLinks::identityBlockedUntil($user));

        $this->viaIdent()->assertRedirect('/anmelden');
        $this->assertSame(1, User::query()->count());
        $this->assertGuest();

        // eine andere Person ist nicht betroffen
        $this->ident->subject = 'fake-sub-0002';
        $this->viaIdent()->assertRedirect(route('eduksx.federation.account'));

        // die Person sieht die Frist
        $this->login($user);
        $this->get('/konto/ident')->assertInertia(fn (AssertableInertia $page) => $page->where('identityBlockedUntil', now()->addMonthsNoOverflow(12)->toDateString()));
        $this->signOut();

        $this->ident->subject = 'fake-sub-0001';
        $this->assertTrue(IdentLinks::releaseByCommand($user, null, 'Test'));
        // nach der Freigabe nur das bisherige Konto (VK4 a): keine Hinweisseite und kein anderes Konto
        $this->viaIdent()->assertRedirect(route('eduksx.federation.link'));
        $other = $this->account('administration.pupils');
        $this->post(route('eduksx.federation.link.confirm'), ['login' => $other->email, 'password' => UserFactory::PASSWORD, 'code' => $this->code($other)])->assertRedirect('/anmelden');
        $this->assertFalse(IdentityLinks::isLinked($other->id));
        $this->assertGuest();
        $this->assertSame(1, DB::table(IdentityLinks::BLOCKED_IDENTITIES)->count());

        // Freigabe abgelaufen: wieder zu, auch nach einem Schlüsselwechsel mit dem Vorgänger
        $this->travel(8)->days();
        $this->viaIdent()->assertRedirect('/anmelden');
        config(['app.previous_keys' => [config('app.key')], 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->assertSame('blocked', IdentityLinks::identityBlock(new Identity('ident', (string) $row->issuer, 'fake-sub-0001')));
        $this->assertSame(null, IdentityLinks::identityBlock(new Identity('ident', (string) $row->issuer, 'fake-sub-0002')));

        // mit dem Konto oder nach der Frist gelöscht
        $this->travel(13)->months();
        $this->assertSame(1, IdentityLinks::pruneIdentities());
        IdentityLinks::block((string) $row->issuer, $user->id, null, 'fake-sub-0001');
        $user->delete();
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKED_IDENTITIES);
    }

    /** 1444: Auch «Behalten» sperrt die Identität. */
    public function test_behalten_sperrt_die_identitaet(): void
    {
        $this->ready();
        $admin = $this->account('org_admin');
        $user = $this->account('administration.pupils');
        $this->linkIdent($user);
        IdentHeld::report($user->id, IdentHeld::DELETE);
        app(AccountErasure::class)->keep($admin, $user->refresh(), '2026-8', 'proceeding');
        $this->assertFalse(IdentityLinks::isLinked($user->id));
        $this->assertDatabaseHas(IdentityLinks::BLOCKED_IDENTITIES, ['account_id' => $user->id]);

        // festgehalten, wer behalten hat, bis zur Löschung des eigenen Kontos (1464)
        $involved = fn (): mixed => json_decode((string) DB::table(IdentityLinks::BLOCKS)->where('account_id', $user->id)->sole()->involved_ids, true);
        $this->assertSame([$admin->id], $involved());
        $admin->delete();
        $this->assertSame([], $involved());
    }

    /** 1458 */
    public function test_rueckkehr_mit_offenem_loeschantrag_wird_gemeldet(): void
    {
        $this->ready();
        config(['registry.accounts.school_head_email' => 'schulleitung@schule.example']);
        $user = $this->createdAccount();
        $this->signOut();
        (new IdentAccounts)->removeMembership($user->id, Organization::id());
        $user->refresh()->forceFill(['deletion_requested_at' => now(), 'deletion_requested_by_id' => ($requester = $this->account('org_admin'))->id, 'deletion_reference' => '2026-9'])->save();
        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->assertNull($user->refresh()->deletion_requested_at);
        Mail::assertQueued(AccountDeletionMail::class, fn (AccountDeletionMail $mail): bool => $mail->kind === 'returned' && $mail->reference === '2026-9' && $mail->hasTo('schulleitung@schule.example'));
        Mail::assertQueued(AccountDeletionMail::class, fn (AccountDeletionMail $mail): bool => $mail->kind === 'returned' && $mail->hasTo($requester->email));
    }

    public function test_rueckbau_nur_ohne_solche_konten(): void
    {
        $this->ready();
        $this->createdAccount();
        $migration = require database_path('migrations/2026_12_23_000800_add_ident_only_accounts.php');
        $this->assertRefused(RuntimeException::class, fn () => $migration->down());
        $this->assertTrue(Schema::hasColumn('users', 'ident_only_at'));
    }

    /** N12, N14: 12 Monate ungenutzt auch verknüpft, danach Meldung nach 90 Tagen, nur Zahlen. */
    public function test_ungenutzt_gesperrt_und_nach_90_tagen_gemeldet(): void
    {
        $this->ready();
        config(['registry.accounts.school_head_email' => 'schulleitung@schule.example']);
        $user = $this->createdAccount();
        $this->signOut();
        $at = now()->subMonths(13);
        DB::table('users')->where('id', $user->id)->update(['created_at' => $at, 'updated_at' => $at, 'last_login_on' => $at->toDateString()]);
        $this->assertSame(1, (new UnusedStaffAccountCategory)->process(CarbonImmutable::now(), true)->deleted);
        $this->assertSame(IdentReturn::UNUSED, $user->refresh()->lock_reason);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_unused_disabled');
        $this->assertNull($this->check('Gesperrte Konten aus EduKSX-Ident'));

        $this->travel(91)->days();
        $this->artisan('registry:faellige-konten-melden')->expectsOutputToContain('überfällig 1')->assertSuccessful();
        Mail::assertQueued(DueAccountsMail::class, fn (DueAccountsMail $mail): bool => $mail->overdue === 1 && ! str_contains($mail->render(), 'Neue Person'));
        $this->assertStringContainsString('Konten: 1.', $this->check('Gesperrte Konten aus EduKSX-Ident')['text']);
    }

    /** N9: Ohne Zuordnung haben diese Konten keinen Zugang; die Zahl steht vorher da. */
    public function test_zuordnung_zuruecknehmen_nennt_die_zahl(): void
    {
        $this->ready();
        $this->createdAccount();
        $this->assertSame('ok', $this->check('Konten ohne Passwort')['status']);
        config(['session.driver' => 'database']);
        $this->artisan('registry:ident-zuordnung', ['aktion' => 'aufheben', '--auftrag' => '2026-9', '--no-interaction' => true])->expectsOutputToContain('Konten ohne eigenes Passwort: 1');
        $this->assertSame('error', $this->check('Konten ohne Passwort')['status']);
    }

    /** @return array{name: string, status: string, text: string}|null */
    private function check(string $name): ?array
    {
        return array_values(array_filter(IdentStatus::checks(), fn (array $check): bool => $check['name'] === $name))[0] ?? null;
    }

    /** @param class-string<\Throwable> $class */
    private function assertRefused(string $class, Closure $step): void
    {
        try {
            $step();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e);

            return;
        }
        $this->fail('Nicht abgewiesen.');
    }
}
