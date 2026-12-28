<?php

namespace Tests\Feature;

use App\Access\AccountErasure;
use App\Access\Ident\IdentAccounts;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentReopening;
use App\Access\Ident\IdentReplacement;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Access\RoleRequests;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use App\Support\Organization;
use App\Support\RegistrySettings;
use Database\Factories\UserFactory;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationAudit;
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

    /** Tag, seit dem Ident die Funktion nennt */
    private ?string $since = null;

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
        $this->ident->roles = ['registry' => [['role' => $role, 'scopes' => ['organization' => Organization::id()], 'inherited' => false, 'assignment' => (string) Str::uuid7(), 'source_role' => $source] + ($this->since !== null ? ['valid_from' => $this->since] : [])]];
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
        $this->lockAccount($this->second, $previous);
        $this->assertSame(IdentReturn::REPLACED, $previous->refresh()->lock_reason);
        $message = '';
        try {
            $this->unlockAccount($this->second, $previous);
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
        $this->lockAccount($this->second, $right);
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

    /** #484, GR11 Nachtrag 401 Punkt 2: nach dem letzten Öffnen noch einmal, mit Grund und zweiter Person, danach nie mehr von Hand. */
    public function test_oeffnen_nach_pruefung_zu_zweit(): void
    {
        $this->ready();
        $locked = ['disabled_at' => now(), 'lock_reason' => IdentReturn::NOT_RETURNED, 'ident_login_due_on' => null, 'ident_reopened_count' => 1];
        DB::table('users')->where('id', $this->previous->id)->update($locked);
        DB::table('users')->whereIn('id', [$this->first->id, $this->second->id])->update(['role_changed_at' => null, 'created_by_id' => null]);
        $refused = function (string $step, array $data = []): void {
            $this->post("/admin/benutzer/{$this->previous->id}/{$step}", $data)->assertSessionHasErrors();
            $this->assertFalse($this->previous->refresh()->isActive());
        };
        $request = fn (): TestResponse => $this->post("/admin/benutzer/{$this->previous->id}/oeffnen-beantragen", ['grund' => 'link_missing'])->assertSessionHasNoErrors();

        $base = $this->as($this->first);
        $refused('oeffnen-beantragen', ['grund' => 'locked_by_school']);   // das letzte Öffnen ist noch nicht gebraucht
        DB::table('users')->where('id', $this->previous->id)->update(['ident_last_reopening' => true]);
        $refused('entsperren', ['letztes' => true]);
        $refused('oeffnen-beantragen', ['grund' => 'link_missing']);   // ist verknüpft
        $refused('oeffnen-beantragen', ['grund' => 'vergessen']);
        $refused('oeffnen-beantragen', ['grund' => 'locked_by_school']);   // keine Sperre im Protokoll
        DB::table(Federation::TABLE)->where('account_id', $this->previous->id)->delete();
        $request();
        $refused('oeffnen-beantragen', ['grund' => 'link_missing']);   // schon beantragt
        $refused('oeffnen-bestaetigen');   // nie dieselbe Person
        $this->get('/admin/benutzer')->assertInertia(fn (AssertableInertia $p) => $p->where('reopeningRequests.0.id', $this->previous->id));
        $this->get($base)->assertInertia(fn (AssertableInertia $p) => $p->where('account.reopening', 'review')->where('reopeningReview.request.is_own', true)->where('reopeningReview.request.requester_name', 'Erste Verwaltung'));
        $this->post("{$base}/oeffnen-ablehnen")->assertSessionHasNoErrors();
        $refused('oeffnen-bestaetigen');
        $request();
        DB::table('users')->where('id', $this->previous->id)->update(['reopening_requested_at' => now()->subDays(RoleRequests::validDays() + 1)]);
        $this->as($this->second);
        $refused('oeffnen-bestaetigen');   // verfallen
        $this->as($this->first);
        $request();
        $this->as($this->second);
        $refused('oeffnen-bestaetigen');   // verwaltet Konten erst seit heute
        DB::table(Federation::TABLE)->where('account_id', $this->second->id)->update(['linked_at' => now()->subDays(8)]);
        $this->since = now('UTC')->subDays(3)->toDateString();   // der Tag aus Ident (UTC) geht vor
        $this->as($this->second);
        $refused('oeffnen-bestaetigen');
        $this->since = now('UTC')->subDays(8)->toDateString();
        $this->as($this->second);
        $this->post("{$base}/oeffnen-bestaetigen")->assertSessionHasNoErrors();

        $due = today()->addDays(90);
        $user = $this->previous->refresh();
        $this->assertSame([true, true, true, 2, $due->toDateString(), null], [$user->isActive(), $user->ident_last_reopening, $user->ident_reviewed_reopening, $user->ident_reopened_count, $user->ident_login_due_on?->toDateString(), $user->reopening_reason]);
        $event = DB::table('security_events')->where('action', 'account.enabled')->orderByDesc('id')->first();
        $details = (array) json_decode((string) $event?->details, true);
        $this->assertSame([$this->second->id, 'review', 'link_missing'], [$event?->actor_id, $details['via'] ?? null, $details['cause'] ?? null]);
        $this->assertSame($this->first->id, DB::table('security_events')->where('action', 'account.reopening_requested')->orderByDesc('id')->value('actor_id'));
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_reopened_reviewed' && str_contains($mail->render(), $due->format('d.m.Y')));

        // eine irrtümliche Sperre bis zum Ende der Frist zurücknehmen: Die Mail verspricht kein weiteres Öffnen
        $this->post("{$base}/sperren", ['reason' => 'left'])->assertSessionHasNoErrors();
        $this->get($base)->assertInertia(fn (AssertableInertia $p) => $p->where('account.reopening', 'final'));
        $this->post("{$base}/entsperren", ['letztes' => true])->assertSessionHasNoErrors();
        Mail::assertNotQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_reopened_last');

        DB::table('users')->where('id', $user->id)->update($locked);
        $this->get($base)->assertInertia(fn (AssertableInertia $p) => $p->where('account.reopening', 'never')->where('reopeningReview', null));
        $refused('oeffnen-beantragen', ['grund' => 'link_missing']);
        $refused('entsperren', ['letztes' => true]);
    }

    /** #484: Nur eine Sperre in der Frist und eine vorher fehlende Verknüpfung begründen das Öffnen; verfallene Anträge bleiben nicht stehen. */
    public function test_gruende_werden_am_protokoll_geprueft(): void
    {
        $this->ready();
        $reason = fn (string $value): ?string => IdentReopening::blockReason($this->previous->refresh(), $value);
        $unlinked = fn () => FederationAudit::link('identity.unlinked', 'ident', $this->previous->id, new Actor('user', $this->first->id), 'management');
        $locked = fn () => $this->lockAccount($this->first, $this->previous->refresh());
        // eine Sperre der Schule vor dem letzten Öffnen zählt nicht
        $this->travelTo('2027-01-31 10:00:00');
        $locked();
        $this->travelTo('2027-02-01 10:00:00');   // letzte Frist bis 02.05.2027
        DB::table('users')->where('id', $this->previous->id)->update(['last_login_on' => '2025-01-10', 'ident_reopened_count' => 1]);
        $this->unlockAccount($this->first, $this->previous->refresh(), true);
        $this->travelTo('2027-05-03 05:40:00');
        IdentReturn::expire();
        $this->assertNotNull($reason('locked_by_school'));
        $this->travel(1)->hours();
        $locked();   // danach gesperrt oder gelöst, auch durch die Administration über den Core: kein Grund
        DB::table(Federation::TABLE)->where('account_id', $this->previous->id)->delete();
        $this->assertNull($reason('link_missing'));
        $unlinked();
        $this->assertStringContainsString('bis zum Ende der Frist', (string) $reason('link_missing'));
        DB::table('security_events')->where('action', 'identity.unlinked')->delete();
        $this->assertStringContainsString('keine Sperre', (string) $reason('locked_by_school'));

        // in der Frist gesperrt, auch wenn die Registry vorher schon gesperrt hatte, und in der Frist gelöst
        $this->travelTo('2027-02-21 10:00:00');
        DB::table('users')->where('id', $this->previous->id)->update(['lock_reason' => IdentReturn::ROLE_ENDED, 'disabled_at' => now()->subDays(2), 'ident_login_due_on' => '2027-05-02']);
        $locked();
        $unlinked();
        $this->travelTo('2027-05-03 05:40:00');
        IdentReturn::expire();
        $this->assertSame([null, null], [$reason('locked_by_school'), $reason('link_missing')]);

        // Ruhetage verlängern die Frist, auch wenn sie schon abgelaufen ist: gesperrt am Tag 100 von 120
        foreach ([null, IdentReturn::ROLE_ENDED] as $lock) {
            DB::table('security_events')->whereIn('action', ['account.disabled', 'identity.unlinked'])->delete();
            $this->travelTo('2027-05-12 10:00:00');
            DB::table('users')->where('id', $this->previous->id)->update(['disabled_at' => null, 'lock_reason' => null, 'lock_cause' => null, 'ident_login_due_on' => '2027-06-01', 'ident_login_paused_days' => 30, 'ident_last_reopening' => true]);
            $locked();
            DB::table('users')->where('id', $this->previous->id)->update(['lock_reason' => $lock]);
            $this->travelTo('2027-06-02 05:40:00');
            IdentReturn::expire();
            $this->assertSame([null, 30], [$this->previous->refresh()->ident_login_due_on, $this->previous->ident_login_paused_days]);
            $this->assertNull($reason('locked_by_school'));
        }

        // ohne Zuordnung selbst geöffnet und wieder gesperrt: zählt seit dem letzten Öffnen, auch nach dem Ende der Frist (#508)
        DB::table('security_events')->whereIn('action', ['account.disabled', 'identity.unlinked'])->delete();
        IdentTransitions::release(Organization::id());
        $this->unlockAccount($this->first, $this->previous->refresh());
        $this->travelTo('2027-09-01 10:00:00');
        $locked();
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        $this->assertSame([null, 'review'], [$reason('locked_by_school'), IdentReturn::lastUsed($this->previous->refresh())]);

        // war das Konto da schon wegen der Frist oder nach 12 Monaten gesperrt, ist das kein Grund
        foreach ([IdentReturn::NOT_RETURNED, IdentReturn::UNUSED] as $lock) {
            DB::table('security_events')->where('action', 'account.disabled')->delete();
            DB::table('users')->where('id', $this->previous->id)->update(['disabled_at' => now(), 'lock_reason' => $lock]);
            $locked();
            $this->assertStringContainsString('keine Sperre', (string) $reason('locked_by_school'));
        }

        // auch nicht, wenn danach Ident sperrte, bevor die Schule sperrt, oder wenn die Frist vorbei war und der Lauf noch fehlte (#727)
        foreach (['ident', 'ident_first', 'overdue', 'idle', 'running'] as $case) {
            DB::table('security_events')->where('action', 'account.disabled')->delete();
            DB::table('users')->where('id', $this->previous->id)->update(['disabled_at' => null, 'lock_reason' => null, 'lock_cause' => null, 'ident_locked_at' => null, 'last_login_on' => '2025-01-10',
                'ident_login_due_on' => match ($case) {
                    'ident', 'ident_first', 'overdue' => now()->subDay()->toDateString(), 'idle' => null, default => now()->addDay()->toDateString(),
                }]);
            if ($case === 'ident') {
                $this->linkIdent($this->previous, 'fake-sub-0727');
                IdentReturn::expire();
                IdentReturn::harden($this->previous->refresh());
                $this->assertSame([null, true], [$this->previous->lock_reason, $this->previous->ident_locked_at !== null]);
            }
            if ($case === 'ident_first') {   // Ident sperrt, bevor der Lauf die abgelaufene Frist bemerkt
                $this->linkIdent($this->previous, 'fake-sub-0728');
                IdentAccounts::block($this->previous->id);
            }
            $locked();
            $this->assertNotNull($this->previous->refresh()->lock_cause);
            DB::table(Federation::TABLE)->where('account_id', $this->previous->id)->delete();
            DB::table('users')->where('id', $this->previous->id)->update(['ident_login_due_on' => null]);
            $case === 'running' ? $this->assertNull($reason('locked_by_school')) : $this->assertStringContainsString('keine Sperre', (string) $reason('locked_by_school'));
        }

        // nach dem Öffnen nach Prüfung braucht es die Ruhetage nicht mehr
        DB::table('users')->where('id', $this->previous->id)->update(['disabled_at' => null, 'lock_reason' => null, 'lock_cause' => null, 'ident_login_due_on' => '2027-06-01', 'ident_login_paused_days' => 30, 'ident_reviewed_reopening' => true]);
        IdentReturn::expire();
        $this->assertSame(['never', 0], [IdentReturn::lastUsed($this->previous->refresh()), $this->previous->ident_login_paused_days]);
        DB::table('users')->where('id', $this->previous->id)->update(['ident_reviewed_reopening' => false]);

        // ein ersetztes Konto öffnet niemand mehr: kein Hinweis auf die Prüfung
        $this->previous->forceFill(['lock_reason' => IdentReturn::REPLACED]);
        $this->assertNull(IdentReturn::manualHint($this->previous));
        $this->previous->refresh();

        // verfallene Anträge bleiben nicht stehen
        DB::table('users')->where('id', $this->previous->id)->update(['reopening_requested_at' => now(), 'reopening_requested_by_id' => $this->first->id, 'reopening_reason' => 'locked_by_school']);
        $this->travel(RoleRequests::validDays())->days();
        IdentReturn::expire();
        $this->assertSame([null, null], [$this->previous->refresh()->reopening_reason, $this->previous->reopening_requested_by_id]);

        // als gelöscht gemeldet: zuerst entscheiden, sonst ginge es ohne Frist auf
        DB::table('users')->where('id', $this->previous->id)->update(['ident_reopened_count' => null, 'ident_last_reopening' => false, 'ident_held' => 'delete', 'ident_held_at' => now()]);
        $this->artisan('registry:konto-anlegen', ['email' => $this->previous->email, '--zuruecksetzen' => true])->expectsOutputToContain('als gelöscht gemeldet')->assertFailed();
        $this->expectExceptionMessage('als gelöscht gemeldet');
        $this->unlockAccount($this->first, $this->previous->refresh());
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
