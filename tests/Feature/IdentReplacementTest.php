<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Access\AccountErasure;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentReplacement;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use App\Support\Organization;
use App\Support\RegistrySettings;
use Database\Factories\UserFactory;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\LinkRequests;
use EduKSX\Core\Http\Controllers\FederationLinkController;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Testing\ReleasedState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;
use Tests\WithIdent;

/** Nach dem Lösen zu zweit ein neues Konto freigeben oder die Anmeldung einem anderen Konto zuordnen (#477, KONZEPT-ANMELDUNG §4a VK4). */
final class IdentReplacementTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures, WithIdent;

    private const SUBJECT = 'fake-sub-0001';

    private User $previous;

    private User $first;

    private User $second;

    /** Schule von Ident geführt, neue Konten eingeschaltet, zwei Personen der Administration, ein verknüpftes Konto. */
    private function ready(): void
    {
        Mail::fake();
        $this->switchOn();
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001', 'new_accounts' => true]]);
        app(Settings::class)->set([RegistrySettings::ALLOWED_DOMAINS => 'schule.example', RegistrySettings::PRIVACY_URL => 'https://schule.example/datenschutz']);
        IdentRoles::apply();
        $this->ident->organization = Organization::id();
        $this->ident->mfa = true;
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        AccessState::applyState([
            'organization_id' => Organization::id(), 'module' => 'registry', 'security_version' => 1, 'configuration_version' => $this->ident->version,
            'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'complete' => true, 'released' => ReleasedState::of(), 'entries' => [],
        ]);
        $this->previous = $this->local('lea@schule.example', 'Lea Beispiel');
        $this->linkIdent($this->previous, self::SUBJECT);
        $this->first = $this->local('erste@schule.example', 'Erste Verwaltung');
        $this->linkIdent($this->first, 'fake-admin-1');
        $this->second = $this->local('zweite@schule.example', 'Zweite Verwaltung');
        $this->linkIdent($this->second, 'fake-admin-2');
    }

    private function local(string $email, string $name): User
    {
        return User::factory()->role('reader')->withTwoFactor()->create(['email' => $email, 'name' => $name]);
    }

    private function as(User $admin): string
    {
        $this->signOut();
        $this->ident->subject = $admin->is($this->first) ? 'fake-admin-1' : 'fake-admin-2';
        $this->role('account_manager', 'org_admin');
        $this->viaIdent();
        $this->assertAuthenticatedAs($admin);
        $this->withSession([StepUp::SESSION => now()->getTimestamp()]);   // frisch bei Ident bestätigt

        return "/admin/benutzer/{$this->previous->id}";
    }

    private function role(string $role, string $source): void
    {
        $this->ident->roles = ['registry' => [['role' => $role, 'scopes' => ['organization' => Organization::id()], 'inherited' => false, 'assignment' => (string) Str::uuid7(), 'source_role' => $source]]];
    }

    private function signOut(): void
    {
        Auth::guard('web')->logout();
        $this->flushSession();
    }

    /** Die Person meldet sich mit der gelösten Anmeldung an. */
    private function person(string $email = 'lea@schule.example', string $subject = self::SUBJECT): TestResponse
    {
        $this->signOut();
        $this->ident->subject = $subject;
        $this->ident->extraClaims = ['email' => $email, 'email_verified' => true, 'name' => 'Lea Beispiel'];
        $this->role('secretariat', 'administration.pupils');

        return $this->viaIdent();
    }

    private function requestCode(): string
    {
        $this->person()->assertRedirect(route('eduksx.federation.link'));
        $this->get(route('eduksx.federation.link'))->assertOk()->assertSee('Code anfordern');
        $this->post(route('eduksx.federation.link.request'))->assertRedirect(route('eduksx.federation.link'));
        $code = (string) session(FederationLinkController::REQUEST_CODE);
        $this->get(route('eduksx.federation.link'))->assertOk()->assertSee($code)->assertDontSee('Code anfordern');
        $this->get(route('eduksx.federation.link'))->assertDontSee($code);   // nur einmal

        return $code;
    }

    private function events(string $action): int
    {
        return DB::table('security_events')->where('action', $action)->count();
    }

    private function mailed(string $kind, User $user): void
    {
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === $kind && $mail->hasTo($user->email));
    }

    public function test_neues_konto_zu_zweit(): void
    {
        $this->ready();
        $base = $this->as($this->first);
        $this->post("{$base}/ident-loesen")->assertSessionHasNoErrors();
        $this->person()->assertRedirect('/anmelden');   // vor der Freigabe weist der Core ab
        $base = $this->as($this->first);
        $this->post("{$base}/ident-freigeben")->assertSessionHasNoErrors();
        $code = $this->requestCode();

        // wer gelöst und freigegeben hat, entscheidet nicht
        $base = $this->as($this->first);
        $this->get($base)->assertInertia(fn (AssertableInertia $p) => $p->where('ident.decision_problem', IdentReplacement::BY_OTHER));
        $this->post("{$base}/ident-anfrage", ['code' => $code])->assertSessionHasErrors(['ident' => IdentReplacement::BY_OTHER]);
        $this->post("{$base}/ident-entscheid", ['code' => $code])->assertSessionHasErrors(['ident' => IdentReplacement::BY_OTHER]);

        // der Code einer anderen Identität gibt nichts frei
        config([IdentRoles::SWITCH.'.new_accounts' => false]);   // sonst entstünde für sie gleich ein Konto
        $this->person(subject: 'fake-sub-0042')->assertRedirect(route('eduksx.federation.link'));
        config([IdentRoles::SWITCH.'.new_accounts' => true]);
        $this->post(route('eduksx.federation.link.request'));
        $foreign = (string) session(FederationLinkController::REQUEST_CODE);
        $base = $this->as($this->second);
        $this->post("{$base}/ident-anfrage", ['code' => $foreign])->assertSessionHasNoErrors();
        $this->get($base)->assertInertia(fn (AssertableInertia $p) => $p->where('identRequest.previous', false));
        $this->post("{$base}/ident-entscheid", ['code' => $foreign])->assertSessionHasErrors('ident');

        $this->post("{$base}/ident-anfrage", ['code' => 'AAAAA-BBBBB'])->assertSessionHasErrors('ident');
        $this->post("{$base}/ident-anfrage", ['code' => $code])->assertSessionHasNoErrors();
        $this->get($base)->assertInertia(fn (AssertableInertia $p) => $p->where('ident.decision_problem', null)->where('identRequest.previous', true)->where('identRequest.target', null));
        $this->get($base)->assertInertia(fn (AssertableInertia $p) => $p->where('identRequest', null));
        $this->post("{$base}/ident-entscheid", ['code' => $code])->assertSessionHasNoErrors();
        $this->mailed('ident_new_account', $this->previous);
        $decision = IdentReplacement::decision($this->previous);
        $this->assertSame('new_account', $decision['decision'] ?? null);
        $until = Carbon::createFromFormat('d.m.Y, H:i', (string) ($decision['until'] ?? ''));   // Ortszeit, wie gespeichert
        $this->assertLessThan(3, abs((int) $until?->diffInMinutes(now()->addDays(7))));
        $this->assertTrue($this->previous->refresh()->isActive());   // gesperrt wird erst mit dem neuen

        $this->person()->assertRedirect(route('eduksx.federation.account'));
        $response = $this->post(route('eduksx.federation.account.confirm'));
        $this->get($this->ident->authorize((string) $response->headers->get('Location')))->assertRedirect(route('eduksx.federation.account.created'));

        $new = User::query()->where('email', 'lea@schule.example')->sole();
        $this->assertFalse($new->is($this->previous));
        $this->assertSame([true, true, true], [$new->isIdentOnly(), IdentityLinks::isLinked($new->id), $new->isActive()]);
        $previous = $this->previous->refresh();
        $this->assertSame([false, IdentReturn::REPLACED, "ersetzt-{$previous->id}@konto.invalid"], [$previous->isActive(), $previous->lock_reason, $previous->email]);
        $this->assertSame(1, DB::table(LinkRequests::TABLE)->whereNull('decision')->count());   // nur noch die fremde Anfrage
        $this->assertDatabaseCount(LinkRequests::TABLE, 1);
        $this->assertSame([1, 1], [$this->events('identity.new_account_allowed'), $this->events('identity.account_replaced')]);

        $this->assertTrue(DB::table('data_changes')->where('subject_id', $previous->id)->where('changes', 'like', '%email%')->exists());

        // niemand öffnet das bisherige wieder, auch nicht über ein erneutes Sperren; es steht zur Prüfung an
        app(AccountAdministration::class)->disable($this->second, $previous);
        $this->assertSame(IdentReturn::REPLACED, $previous->refresh()->lock_reason);
        $message = '';
        try {
            app(AccountAdministration::class)->enable($this->second, $previous);
        } catch (ValidationException $e) {
            $message = $e->getMessage();
        }
        $this->assertStringContainsString('neues Konto', $message);
        app(Settings::class)->set([RegistrySettings::ALLOWED_DOMAINS => '']);   // sonst scheitert schon die Domain
        $this->artisan('registry:konto-anlegen', ['email' => $previous->email, '--zuruecksetzen' => true, '--auftrag' => '2026-1', '--person' => $this->second->email])->expectsOutputToContain('neues Konto')->assertFailed();
        IdentReturn::harden($previous);
        $this->assertSame(IdentReturn::REPLACED, $previous->refresh()->lock_reason);
        $this->travel(31)->days();
        $this->assertTrue(AccountErasure::isDue($previous));
        $this->travel(60)->days();
        $this->assertTrue(AccountErasure::isOverdue($previous));
    }

    public function test_falsch_verknuepfte_anmeldung_zu_zweit_dem_richtigen_konto(): void
    {
        $this->ready();
        $right = $this->local('richtig@schule.example', 'Richtiges Konto');
        $linked = $this->local('verknuepft@schule.example', 'Schon verknüpft');
        $this->linkIdent($linked, 'fake-sub-0009');
        $base = $this->as($this->first);
        $this->post("{$base}/ident-loesen")->assertSessionHasNoErrors();
        $this->get($base)->assertInertia(fn (AssertableInertia $p) => $p->where('ident.targets', [['id' => $right->id, 'name' => 'Richtiges Konto', 'email' => 'richtig@schule.example']]));
        foreach ([$linked, $this->first, $this->previous] as $wrong) {
            $this->post("{$base}/ident-anderes-konto", ['konto' => $wrong->id])->assertSessionHasErrors('ident');
        }
        $this->post("{$base}/ident-anderes-konto", ['konto' => $right->id])->assertSessionHasNoErrors();
        $this->assertTrue(IdentLinks::state($this->previous)['released_elsewhere']);
        Mail::assertNotQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_target');
        $code = $this->requestCode();

        $base = $this->as($this->second);
        $this->post("{$base}/ident-anfrage", ['code' => $code])->assertSessionHasNoErrors();
        $this->get($base)->assertInertia(fn (AssertableInertia $p) => $p->where('ident.target', 'Richtiges Konto')->where('identRequest.target.id', $right->id));
        $this->post("{$base}/ident-entscheid", ['code' => $code])->assertSessionHasErrors('ident');   // neues Konto: dafür nicht freigegeben
        $this->post("{$base}/ident-entscheid", ['code' => $code, 'konto' => $this->previous->id])->assertSessionHasErrors('ident');
        $this->post("{$base}/ident-entscheid", ['code' => $code, 'konto' => $right->id])->assertSessionHasNoErrors();
        $this->mailed('ident_corrected', $this->previous);
        $this->mailed('ident_target', $right);
        $this->assertNotNull(IdentReplacement::awaitedUntil($right));
        $this->assertNull(IdentReplacement::awaitedUntil($this->previous));

        // das falsche Konto geht nicht mehr, das richtige bestätigt die Person selbst
        $this->person()->assertRedirect(route('eduksx.federation.link'));
        $confirm = fn (User $user) => $this->post(route('eduksx.federation.link.confirm'), ['login' => $user->email, 'password' => UserFactory::PASSWORD, 'code' => $this->code($user)]);
        $confirm($this->previous);
        $this->assertFalse(IdentityLinks::isLinked($this->previous->id));
        $this->person()->assertRedirect(route('eduksx.federation.link'));
        $confirm($right);
        $this->assertTrue(IdentityLinks::isLinked($right->id));
        $this->assertTrue($this->previous->refresh()->isActive());
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $this->previous->id]);   // für seine Person erst nach einer Freigabe
        $this->assertDatabaseEmpty(LinkRequests::TABLE);
    }

    /** Jede Änderung am bisherigen oder am genannten Konto nimmt Freigabe und Entscheid zurück. */
    public function test_freigabe_und_entscheid_verfallen_zusammen(): void
    {
        $this->ready();
        $right = $this->local('richtig@schule.example', 'Richtiges Konto');
        $base = $this->as($this->first);
        $this->post("{$base}/ident-loesen");
        $this->post("{$base}/ident-anderes-konto", ['konto' => $right->id])->assertSessionHasNoErrors();
        $code = $this->requestCode();
        $base = $this->as($this->second);
        $this->post("{$base}/ident-entscheid", ['code' => $code, 'konto' => $right->id])->assertSessionHasNoErrors();
        app(AccountAdministration::class)->disable($this->second, $right);
        $this->assertDatabaseEmpty(LinkRequests::TABLE);
        $this->assertSame([null, null], array_values((array) DB::table(IdentityLinks::BLOCKS)->where('account_id', $this->previous->id)->first(['released_until', 'released_to_id'])));

        $base = $this->as($this->first);
        $this->post("{$base}/ident-freigeben")->assertSessionHasNoErrors();
        $code = $this->requestCode();
        $base = $this->as($this->second);
        $this->post("{$base}/ident-entscheid", ['code' => $code])->assertSessionHasNoErrors();
        $this->assertGreaterThan(0, IdentLinks::withdrawRelease($this->previous));
        $this->assertNull(IdentReplacement::decision($this->previous));
        $this->person()->assertRedirect('/anmelden');
        $this->assertSame(1, User::query()->where('email', 'lea@schule.example')->count());
    }

    /** Auf dem Server gelöst: Wer beteiligt war, ist nicht festgehalten, also entscheidet niemand aus der Administration. */
    public function test_nach_dem_server_entscheidet_niemand(): void
    {
        $this->ready();
        IdentLinks::dissolve($this->previous);
        $base = $this->as($this->first);
        $this->post("{$base}/ident-freigeben")->assertSessionHasNoErrors();
        $code = $this->requestCode();
        $base = $this->as($this->second);
        $this->get($base)->assertInertia(fn (AssertableInertia $p) => $p->where('ident.decision_problem', IdentReplacement::UNKNOWN));
        $this->post("{$base}/ident-entscheid", ['code' => $code])->assertSessionHasErrors('ident');
        $this->assertNull(IdentReplacement::decision($this->previous));
    }

    public function test_nur_mit_recht_frischer_bestaetigung_und_neuen_konten(): void
    {
        $this->ready();
        $base = $this->as($this->first);
        $this->post("{$base}/ident-loesen");
        $this->post("{$base}/ident-freigeben");
        $code = $this->requestCode();
        config([IdentRoles::SWITCH.'.new_accounts' => false]);
        $base = $this->as($this->second);
        $this->post("{$base}/ident-entscheid", ['code' => $code])->assertSessionHasErrors('ident');
        config([IdentRoles::SWITCH.'.new_accounts' => true]);
        $this->withSession([StepUp::SESSION => now()->subMinutes(11)->getTimestamp()]);
        foreach (['ident-anfrage', 'ident-entscheid', 'ident-anderes-konto'] as $step) {
            $this->post("{$base}/{$step}", ['code' => $code, 'konto' => $this->second->id])->assertRedirect(route('eduksx.federation.step-up', ['provider' => 'ident']));
        }
        $this->assertNull(IdentReplacement::decision($this->previous));

        // angemeldet fordert niemand einen Code an
        $before = DB::table(LinkRequests::TABLE)->count();
        $this->post(route('eduksx.federation.link.request'))->assertRedirect();
        $this->assertSame($before, DB::table(LinkRequests::TABLE)->count());
    }

    public function test_migration_des_sperrgrunds(): void
    {
        $user = $this->local('lea@schule.example', 'Lea Beispiel');
        $user->forceFill(['disabled_at' => now(), 'lock_reason' => IdentReturn::REPLACED])->save();
        $migration = require database_path('migrations/2026_12_23_001300_allow_replaced_lock_reason_on_users.php');
        $migration->down();
        $this->assertSame([false, null], [$user->refresh()->isActive(), $user->lock_reason]);
        $migration->up();
        $user->forceFill(['lock_reason' => IdentReturn::REPLACED])->save();
        $this->assertSame(IdentReturn::REPLACED, $user->refresh()->lock_reason);
    }
}
