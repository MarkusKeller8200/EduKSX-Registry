<?php

namespace Tests\Feature;

use App\Access\AccountAdministration;
use App\Access\AccountErasure;
use App\Access\AccountRights;
use App\Access\Ident\IdentAbsence;
use App\Access\Ident\IdentAccounts;
use App\Access\Ident\IdentHeld;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentOutage;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Access\Ident\IdentStatus;
use App\Access\RoleRequests;
use App\Auth\TwoFactor;
use App\Http\Controllers\Admin\UserController;
use App\Mail\AccountNoticeMail;
use App\Mail\Templates\MailTemplates;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Retention\Categories\UnusedStaffAccountCategory;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use Closure;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\ModuleAssignment;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;
use Tests\WithIdent;

/** Bestandsabgleich mit EduKSX-Ident (#431). */
final class IdentReconciliationTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures;
    use WithIdent { setUp as setUpIdent; }

    private const STATE = '019a0000-0000-7000-8000-0000000000f1';

    /** @var array<string, string> Kennung bei Ident → Status, sonst active */
    private array $status = [];

    private bool $down = false;

    private User $user;

    protected function setUp(): void
    {
        $this->setUpIdent();
        Mail::fake();
        config(['session.driver' => 'database', 'eduksx.ident_reconciliation' => [
            'enabled' => true, 'ident_url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0002', 'hourly' => false, 'delete_unknown' => false,
        ]]);
        $this->user = User::factory()->role('editor')->withTwoFactor()->create(['password' => 'Ein-langes-Passwort-xyz']);
        $this->linkIdent($this->user, 'fake-sub-0001');
        $this->identAnswers();
        $this->led();
    }

    private function identAnswers(): void
    {
        Http::fake(['ident.eduksx.invalid/api/v1/accounts/status' => fn (Request $request) => $this->down ? Http::response('', 503) : Http::response([
            'issuer' => FakeIdent::ISSUER, 'state_id' => self::STATE, 'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'accounts' => array_map(fn (array $pair): array => $pair + ['status' => $this->status[$pair['subject']] ?? 'active'], $request->data()['accounts']),
        ])]);
    }

    /** Rollenmodell und Ident ein, die Schule ist zugeordnet. */
    private function led(): void
    {
        $this->switchOn();
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001']]);
        IdentRoles::apply();
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
    }

    private function reconcile(): void
    {
        $this->assertSame('ok', IdentReconciliation::run()['result']);
    }

    private function passwordLogin(): bool
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return ! $this->post('/anmelden', ['email' => $this->user->email, 'password' => 'Ein-langes-Passwort-xyz'])->baseResponse->getSession()?->has('errors');
    }

    public function test_verpasste_loeschung_sperrt_sofort_und_wird_nach_bestaetigung_der_schule_vorgelegt(): void
    {
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $this->status['fake-sub-0001'] = 'unknown';
        $this->reconcile();

        $this->assertDatabaseCount('sessions', 0);
        $this->assertFalse($this->user->refresh()->mayEnter());
        $this->assertTrue($this->user->isActive());   // noch keine Sperre des Kontos
        $this->assertSame([$this->user->id => IdentAbsence::UNKNOWN], IdentAbsence::open());
        $this->artisan('registry:ident-geloeschte-melden')->assertSuccessful();
        $this->assertNull($this->user->refresh()->ident_held);

        // 24 Stunden allein genügen nicht, es braucht einen weiteren Lauf
        $this->travel(25)->hours();
        $this->artisan('registry:ident-geloeschte-melden')->assertSuccessful();
        $this->assertNull($this->user->refresh()->ident_held);
        $this->reconcile();
        $this->artisan('registry:ident-geloeschte-melden')->expectsOutputToContain('Neu gemeldet: 1')->assertSuccessful();
        $this->assertSame(IdentHeld::DELETE, $this->user->refresh()->ident_held);
        $this->assertFalse($this->user->isActive());

        // jeder weitere Lauf bleibt ruhig, gelöscht ist nichts
        $this->travel(1)->days();
        $this->reconcile();
        $this->artisan('registry:ident-geloeschte-melden')->expectsOutputToContain('Neu gemeldet: 0')->assertSuccessful();
        $this->assertDatabaseHas('users', ['id' => $this->user->id]);
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $this->user->id]);
    }

    public function test_nennt_ident_die_person_wieder_endet_nur_die_ruhe(): void
    {
        $this->assertTrue($this->passwordLogin());
        $this->status['fake-sub-0001'] = 'unknown';
        $this->reconcile();
        $this->assertFalse($this->passwordLogin());
        $this->actingAs($this->login($this->user))->get('/admin/benutzer')->assertRedirect();

        $this->status = [];
        $this->travel(1)->days();
        $this->reconcile();
        $this->assertTrue($this->user->refresh()->mayEnter());
        $this->assertDatabaseCount(IdentReconciliation::MARKS, 0);
    }

    public function test_eigene_sperre_der_registry_bleibt(): void
    {
        $this->status['fake-sub-0001'] = 'unknown';
        $this->reconcile();
        $this->user->forceFill(['disabled_at' => now()])->save();
        $this->status = [];
        $this->travel(1)->days();
        $this->reconcile();
        $this->assertFalse($this->user->refresh()->isActive());
    }

    public function test_fragt_erst_wenn_ident_die_schule_fuehrt(): void
    {
        IdentTransitions::release(Organization::id());
        $this->status['fake-sub-0001'] = 'removed';
        $this->assertSame(0, IdentReconciliation::run()['pairs']);
        $this->assertDatabaseCount(IdentReconciliation::MARKS, 0);
        $this->assertDatabaseMissing('security_events', ['action' => 'membership.suspended_by_reconciliation']);
        $this->assertStringContainsString('sobald EduKSX-Ident die Schule führt', array_column(IdentStatus::checks(), 'text', 'name')['Bestandsabgleich']);
    }

    public function test_nach_wiederherstellung_ohne_gepruefte_konten_kein_erfolg(): void
    {
        IdentTransitions::release(Organization::id());
        $this->artisan('registry:ident-nach-wiederherstellung')->expectsOutputToContain('Kein Konto geprüft')->assertExitCode(2);
        Http::assertNothingSent();
    }

    public function test_befehl_setzt_ein_ruhendes_konto_nicht_zurueck(): void
    {
        $this->status['fake-sub-0001'] = 'unknown';
        $this->reconcile();
        $this->artisan('registry:konto-anlegen', ['email' => $this->user->email, '--zuruecksetzen' => true, '--auftrag' => '2026-431'])
            ->expectsOutputToContain('Der Zugang ruht')->assertFailed();
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $this->user->id]);
    }

    public function test_uebertraegt_nur_kennung_und_schule(): void
    {
        $this->reconcile();
        Http::assertSent(fn (Request $request): bool => $request->data()['accounts'] === [['subject' => 'fake-sub-0001', 'organization_id' => Organization::id()]]);
        $this->assertSame(0, DB::table('security_events')->where('details', 'like', '%fake-sub-0001%')->count());
    }

    public function test_von_hand_gesperrtes_konto_wird_ohne_bestaetigung_nicht_als_geloescht_gemeldet(): void
    {
        $this->status['fake-sub-0001'] = 'unknown';
        $this->reconcile();
        $this->user->forceFill(['disabled_at' => now()])->save();
        $this->status = [];
        $this->travel(25)->hours();
        $this->reconcile();
        $this->assertSame(0, IdentAbsence::reportDeleted());
        $this->assertDatabaseCount(IdentReconciliation::MARKS, 0);
        $this->assertNull($this->user->refresh()->ident_held);
    }

    public function test_loesen_der_verknuepfung_waehrend_der_ruhe_sperrt_das_konto(): void
    {
        $this->status['fake-sub-0001'] = 'unknown';
        $this->reconcile();
        IdentTransitions::release(Organization::id());   // sonst braucht die Administration eine Anmeldung über Ident
        $admin = $this->account('org_admin');
        $this->assertStringContainsString('ruht', (string) IdentLinks::managementProblem($admin, $this->user));

        $this->user->refresh()->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        $this->assertDatabaseMissing(Federation::TABLE, ['account_id' => $this->user->id]);
        $this->travel(1)->days();
        $this->reconcile();
        $this->assertFalse($this->user->refresh()->mayEnter());
        $this->assertFalse($this->user->isActive());
    }

    /** GR11, 1462: Nennt Ident die Person wieder, öffnet sich das Konto, und die Prüfung endet. */
    public function test_nennt_ident_die_person_wieder_oeffnet_sich_das_gesperrte_konto(): void
    {
        $this->travelTo(now()->startOfSecond());
        (new IdentAccounts)->removeMembership($this->user->id, Organization::id());
        $this->assertSame([false, IdentReturn::ROLE_ENDED], [$this->user->refresh()->isActive(), $this->user->lock_reason]);

        // Meldung nach Beginn des Laufs geht vor, auch wenn das Konto schon gesperrt war
        $this->travel(1)->hours();
        $run = CarbonImmutable::now('UTC');
        (new IdentAccounts)->removeMembership($this->user->id, Organization::id());
        $this->assertSame([], (new IdentAccounts)->wakeMemberships(Organization::id(), [$this->user->id], $run));
        $this->assertSame([], (new IdentAccounts)->wakeMemberships((string) Str::uuid7(), [$this->user->id], $run->addDay()));

        $this->travel(1)->hours();
        $this->reconcile();
        $this->user->refresh();
        $this->assertSame([true, null, null, null], [$this->user->isActive(), $this->user->lock_reason, $this->user->ident_ended_at, $this->user->ident_rested_at]);
        $this->assertFalse(AccountErasure::isOverdue($this->user));
        $this->assertSame('reconciliation', json_decode((string) DB::table('security_events')->where('action', 'account.enabled')->sole()->details, true)['via'] ?? null);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_role_returned');

        // offen heisst nicht berechtigt: ohne Anmeldung über Ident keine Rechte
        $this->assertFalse(AccountRights::has($this->user, 'users.manage'));
        $this->reconcile();
        Mail::assertQueued(AccountNoticeMail::class, 2);   // gesperrt und geöffnet, je einmal
    }

    /** Gesperrt, weil die Funktion wegfiel, und vom Abgleich wieder geöffnet. */
    private function woken(): void
    {
        (new IdentAccounts)->removeMembership($this->user->id, Organization::id());
        $this->travel(1)->hours();
        $this->reconcile();
        $this->assertTrue($this->user->refresh()->isActive());
    }

    /** 1469: Bis zur Anmeldung gilt das geöffnete Konto wie ein gesperrtes; Beginn protokolliert, Datum in der Mail. */
    public function test_nach_dem_oeffnen_gilt_eine_frist_zur_anmeldung(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $other = User::factory()->role('editor')->create();
        $offered = fn (): array => [
            AccountRights::schoolHeads()->whereKey($this->user->id)->exists(), IdentLinks::mandators($other)->whereKey($this->user->id)->exists(),
            AccountRights::stillHas($this->user->refresh(), false), $this->user->isInUse(),
        ];
        $this->assertSame([true, true, true, true], $offered());
        $this->woken();
        $this->assertSame('2027-03-23', $this->user->ident_login_due_on?->toDateString());
        $this->assertSame([false, false, false, false], $offered());
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_role_returned' && str_contains($mail->render(), 'bis 23.03.2027'));
        $this->assertSame('2027-03-23', json_decode((string) DB::table('security_events')->where('action', 'account.enabled')->sole()->details, true)['login_due_on'] ?? null);

        // mit dem Passwort angemeldet: keine Funktion belegt, die Frist läuft weiter und steht auf der eigenen Seite
        $this->assertTrue($this->passwordLogin());
        $this->actingAs($this->login($this->user))->get('/konto/ident')->assertInertia(fn (AssertableInertia $page) => $page->where('loginDueOn', '2027-03-23'));
        $this->assertNotNull($this->user->refresh()->ident_login_due_on);

        // führt Ident die Schule nicht mehr, gilt die Frist nicht
        $this->artisan('registry:ident-zuordnung', ['aktion' => 'aufheben', '--auftrag' => '2026-9', '--no-interaction' => true])->assertSuccessful();
        $this->assertNull($this->user->refresh()->ident_login_due_on);
    }

    /** 1469: Nach Ablauf gesperrt und vorgelegt; der Abgleich weckt nicht mehr, die Administration kann öffnen, mit neuer Frist. */
    public function test_frist_abgelaufen_sperrt_wieder(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $this->woken();
        $this->travelTo('2027-03-23 23:00:00');
        $this->assertSame(0, IdentReturn::expire());
        $this->travelTo('2027-03-24 05:40:00');
        $this->artisan('registry:ident-geloeschte-melden')->expectsOutputToContain('Frist zur Anmeldung abgelaufen: 1')->assertSuccessful();
        $this->user->refresh();
        $this->assertSame([false, IdentReturn::NOT_RETURNED, null], [$this->user->isActive(), $this->user->lock_reason, $this->user->ident_login_due_on]);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_not_returned');
        $details = (string) DB::table('security_events')->where('action', 'account.disabled')->orderByDesc('id')->value('details');
        $this->assertStringContainsString('login_due', $details);
        $this->assertStringNotContainsString('fake-sub-0001', $details);

        $this->travel(1)->days();
        $this->assertSame(0, IdentReconciliation::run()['pairs']);
        $this->assertFalse($this->user->refresh()->isActive());
        $this->assertSame(0, IdentReturn::expire());

        $admin = $this->account('org_admin');
        $this->assertTrue(IdentReturn::reopenable($this->user));
        app(AccountAdministration::class)->enable($admin, $this->user);
        $this->assertSame([true, '2027-06-23'], [$this->user->refresh()->isActive(), $this->user->ident_login_due_on?->toDateString()]);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_reopened' && str_contains($mail->render(), 'bis 23.06.2027'));

        // auch nach dem Lösen der Verknüpfung beginnt mit dem Öffnen von Hand eine Frist
        $this->travelTo('2027-06-24 05:40:00');
        $url = config('eduksx.access_state.ident_url');
        config(['eduksx.access_state.ident_url' => null]);
        $this->assertSame([false, 0], [IdentRoles::loginOpen(), IdentReturn::expire()]);   // niemand kann sich anmelden: Die Frist ruht (#484)
        config(['eduksx.access_state.ident_url' => $url]);
        $this->travelTo('2027-06-25 05:40:00');
        $this->assertSame(0, IdentReturn::expire());   // nach dem Ausfall bleibt mindestens dieser Tag
        $this->travelTo('2027-06-26 05:40:00');
        $this->assertSame(1, IdentReturn::expire());
        DB::table(Federation::TABLE)->where('account_id', $this->user->id)->delete();
        app(AccountAdministration::class)->enable($admin, $this->user->refresh());
        $this->assertSame('2027-09-24', $this->user->refresh()->ident_login_due_on?->toDateString());

        // eine Sperre der Schule hält die Frist nicht an
        app(AccountAdministration::class)->disable($admin, $this->user);
        $this->assertSame([null, '2027-09-24'], [$this->user->refresh()->lock_reason, $this->user->ident_login_due_on?->toDateString()]);
    }

    /** Vom Abgleich geöffnet, nicht angemeldet, wieder gesperrt. */
    private function lapsed(?string $lastLogin): User
    {
        $this->travelTo('2026-12-23 10:00:00');
        $this->woken();
        $this->travelTo('2027-03-24 05:40:00');
        $this->assertSame(1, IdentReturn::expire());
        DB::table('users')->where('id', $this->user->id)->update(['last_login_on' => $lastLogin, 'created_at' => '2025-01-10 08:00:00']);

        return $this->user->refresh();
    }

    /** @return array<string, mixed> */
    private function opened(): array
    {
        $event = DB::table('security_events')->where('action', 'account.enabled')->orderByDesc('id')->first();

        return ['actor' => $event?->actor_id] + (array) json_decode((string) $event?->details, true);
    }

    /** 1472: Jedes Öffnen von Hand zählt; eine angenommene Anmeldung beginnt von vorn. */
    public function test_oeffnen_von_hand_zaehlt_im_protokoll(): void
    {
        $admin = $this->account('org_admin');
        $this->lapsed('2027-02-01');
        $accounts = app(AccountAdministration::class);
        $this->assertSame(['due' => '2027-06-22', 'last' => false], ['due' => IdentReturn::reopening($this->user)['due']->toDateString(), 'last' => IdentReturn::reopening($this->user)['last']]);
        $accounts->enable($admin, $this->user);
        $this->assertSame([$admin->id, 1, '2027-06-22'], [$this->opened()['actor'], $this->opened()['reopening'], $this->opened()['login_due_on']]);
        $this->assertArrayNotHasKey('last_reopening', $this->opened());

        // die Sperre der Schule umgeht weder Frist noch Zählung
        $this->travel(20)->days();
        $accounts->disable($admin, $this->user->refresh());
        $accounts->enable($admin, $this->user->refresh());
        $this->assertSame([2, '2027-06-22'], [$this->user->refresh()->ident_reopened_count, $this->user->ident_login_due_on?->toDateString()]);
        $this->assertSame(2, $this->opened()['reopening']);

        IdentReturn::arrived($this->user, new ModuleAssignment(Organization::id(), ['editor']));
        $this->assertSame([null, false, null], [$this->user->refresh()->ident_reopened_count, $this->user->ident_last_reopening, $this->user->ident_login_due_on]);
    }

    /** 1472: 12 Monate ohne Anmeldung enden vor der neuen Frist: noch einmal 90 Tage, danach nur noch durch eine Anmeldung. */
    public function test_nach_12_monaten_nur_noch_einmal_von_hand(): void
    {
        $admin = $this->account('org_admin');
        $this->lapsed('2026-06-22');
        $accounts = app(AccountAdministration::class);
        $refused = function (Closure $try): void {
            try {
                $try();
                $this->fail('nicht abgelehnt');
            } catch (ValidationException) {
                $this->assertFalse($this->user->refresh()->isActive());
            }
        };
        $refused(fn () => $accounts->enable($admin, $this->user));   // zuerst bestätigen, dass es das letzte Öffnen ist
        $accounts->enable($admin, $this->user, true);
        $this->assertSame([true, '2027-06-22'], [$this->user->refresh()->ident_last_reopening, $this->user->ident_login_due_on?->toDateString()]);
        $this->assertTrue($this->opened()['last_reopening']);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_reopened_last' && str_contains($mail->render(), 'bis 22.06.2027') && str_contains($mail->render(), 'nicht mehr öffnen'));

        // eine irrtümliche Sperre lässt sich bis zum Ende der Frist zurücknehmen, ohne sie zu verlängern
        $this->travel(10)->days();
        $accounts->disable($admin, $this->user);
        $accounts->enable($admin, $this->user->refresh(), true);
        $this->assertSame('2027-06-22', $this->user->refresh()->ident_login_due_on?->toDateString());

        // die Sperre nach 12 Monaten ruht bis dahin
        DB::table('users')->where('id', $this->user->id)->update(['ident_only_at' => '2025-01-10 08:00:00', 'updated_at' => '2027-03-24 06:00:00', 'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null]);
        $unused = fn (): int => (new UnusedStaffAccountCategory)->process(CarbonImmutable::now(), false)->deleted;
        $this->travelTo('2027-06-22 12:00:00');
        $this->assertSame(0, $unused());
        $this->travelTo('2027-06-23 05:00:00');
        $this->assertSame(0, $unused());   // expire() sperrt mit der passenden Mitteilung (1479)

        $this->assertSame(1, IdentReturn::expire());
        $this->assertTrue(IdentReturn::exhausted($this->user->refresh()));
        $this->assertFalse(IdentReturn::reopenable($this->user));
        $refused(fn () => $accounts->enable($admin, $this->user, true));
        DB::table(Federation::TABLE)->where('account_id', $this->user->id)->delete();
        $refused(fn () => $accounts->enable($admin, $this->user, true));
        $accounts->disable($admin, $this->user);
        $refused(fn () => $accounts->enable($admin, $this->user, true));
    }

    /** 1472, #484: «Behalten» ändert Zahl und Merkmal nicht und führt wieder zu einer Frist; auch das Ende der Zuordnung lässt sie stehen (EduKSX-Architektur #422). */
    public function test_angaben_zum_oeffnen_ueberdauern_die_pruefung(): void
    {
        $admin = $this->account('org_admin');
        $values = ['ident_reopened_count' => 2, 'ident_last_reopening' => true];
        DB::table('users')->where('id', $this->user->id)->update($values + ['disabled_at' => now(), 'ident_held' => IdentHeld::DELETE, 'ident_held_at' => now()]);
        app(AccountErasure::class)->keep($admin, $this->user->refresh(), '2026-9', 'proceeding');
        $this->assertSame([2, true], [$this->user->refresh()->ident_reopened_count, $this->user->ident_last_reopening]);
        $this->assertNotNull($this->user->ident_kept_at);
        $this->assertTrue(IdentReturn::exhausted($this->user));
        $this->travel(91)->days();
        $this->assertFalse(AccountErasure::isOverdue($this->user));   // die Prüfung ist abgeschlossen

        DB::table('users')->where('id', $this->user->id)->update(['ident_reopened_count' => null, 'ident_last_reopening' => false, 'last_login_on' => today()->toDateString()]);
        app(AccountAdministration::class)->enable($admin, $this->user->refresh());
        $this->assertSame([1, today()->addDays(90)->toDateString(), null], [$this->user->refresh()->ident_reopened_count, $this->user->ident_login_due_on?->toDateString(), $this->user->ident_kept_at]);

        DB::table('users')->where('id', $this->user->id)->update($values + ['disabled_at' => now(), 'ident_login_due_on' => today()->addDay(), 'ident_login_paused_days' => 5, 'ident_kept_at' => now(), 'ident_kept_reason' => 'proceeding']);
        $this->artisan('registry:ident-zuordnung', ['aktion' => 'aufheben', '--auftrag' => '2026-9', '--no-interaction' => true])->assertSuccessful();
        // auch der Grund zum Behalten; die Frist gilt ohne Ident nicht
        $this->assertSame([2, true, 5, null, 'proceeding'], [$this->user->refresh()->ident_reopened_count, $this->user->ident_last_reopening, $this->user->ident_login_paused_days, $this->user->ident_login_due_on, $this->user->ident_kept_reason]);
        $this->assertFalse(IdentReturn::exhausted($this->user));
        app(AccountAdministration::class)->enable($admin, $this->user);   // ohne Ident entscheidet die Schule frei
        $this->assertSame([true, 2, true, 0, null], [$this->user->refresh()->isActive(), $this->user->ident_reopened_count, $this->user->ident_last_reopening, $this->user->ident_login_paused_days, $this->user->ident_login_due_on]);

        // die Person sieht die Angaben weiterhin, auch ohne Verknüpfung und Anbindung
        DB::table(Federation::TABLE)->where('account_id', $this->user->id)->delete();
        $federation = config('eduksx.federation');
        config(['eduksx.federation.routes' => false]);
        $this->assertTrue(IdentLinks::visible($this->user));
        $this->actingAs($this->user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()])->get('/konto/ident')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('enabled', false)->where('reopenings', ['count' => 2, 'last' => true, 'reviewed' => false, 'paused_days' => 0, 'led' => false]));
        config(['eduksx.federation' => $federation]);

        // erneut zugeordnet: «nur einmal» gilt weiter, bis zur angenommenen Anmeldung
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        app(AccountAdministration::class)->disable($admin, $this->user);
        $this->assertTrue(IdentReturn::exhausted($this->user->refresh()));
        IdentReturn::arrived($this->user, new ModuleAssignment(Organization::id(), ['secretariat']));
        $this->assertSame([null, false], [$this->user->refresh()->ident_reopened_count, $this->user->ident_last_reopening]);
    }

    /** #484, Punkte 3 und 4: In der Frist zählt nur eine passende Anmeldung; nach 12 Monaten geht es nur mit Frist auf, auch nach erneutem Sperren. */
    public function test_12_monate_nur_mit_passender_anmeldung_und_nie_ohne_frist(): void
    {
        $admin = $this->account('org_admin');
        $this->travelTo('2026-12-23 10:00:00');
        $this->user->forceFill(['last_login_on' => '2026-06-01'])->save();
        $this->woken();
        $this->assertTrue($this->passwordLogin());
        $this->assertSame('2026-06-01', $this->user->refresh()->last_login_on?->toDateString());

        DB::table('users')->where('id', $this->user->id)->update(['ident_login_due_on' => null, 'ident_reopened_count' => null, 'created_at' => '2025-01-10 08:00:00', 'updated_at' => '2027-01-10 08:00:00']);
        DB::table(Federation::TABLE)->where('account_id', $this->user->id)->delete();
        $this->travelTo('2027-07-01 03:00:00');
        $this->assertSame(1, (new UnusedStaffAccountCategory)->process(CarbonImmutable::now(), true)->deleted);
        $accounts = app(AccountAdministration::class);
        $accounts->disable($admin, $this->user->refresh());   // nimmt den Grund weg, nicht die Frist
        $this->assertSame([null, 'last'], [$this->user->refresh()->lock_reason, IdentReturn::manualHint($this->user)]);
        $accounts->enable($admin, $this->user, true);
        $this->assertSame([true, '2027-09-29'], [$this->user->refresh()->ident_last_reopening, $this->user->ident_login_due_on?->toDateString()]);
    }

    /** #508, GR11: Eine Anmeldung nur für den Halt beendet die Frist nicht und zählt nur für die 12 Monate. */
    public function test_anmeldung_nur_fuer_den_halt(): void
    {
        $hold = new ModuleAssignment(Organization::id(), ['audit_hold']);
        $this->travelTo('2026-12-23 10:00:00');
        $this->woken();
        DB::table('users')->where('id', $this->user->id)->update(['ident_reopened_count' => 1, 'ident_last_reopening' => true, 'last_login_on' => '2026-06-01']);
        $state = fn (): array => [$this->user->refresh()->isActive(), $this->user->ident_login_due_on?->toDateString(), $this->user->ident_reopened_count, $this->user->ident_last_reopening, $this->user->ident_hold_only_on?->toDateString()];

        $this->travelTo('2027-01-10 10:00:00');
        IdentReturn::arrived($this->user->refresh(), new ModuleAssignment((string) Str::uuid(), ['audit_hold']));   // andere Schule
        $this->assertNull($this->user->refresh()->ident_hold_only_on);
        IdentReturn::arrived($this->user, $hold);
        $this->travelTo('2027-02-10 10:00:00');
        IdentReturn::arrived($this->user->refresh(), $hold);
        $this->assertSame([true, '2027-03-23', 1, true, '2027-01-10'], $state());
        $this->assertSame('2027-02-10', $this->user->last_login_on?->toDateString());

        // Frist vorbei: Datum gelöscht und Ende protokolliert, nicht gesperrt, aber ausserhalb des Halts wie gesperrt
        $this->travelTo('2027-03-24 05:40:00');
        $this->assertSame([0, 0], [IdentReturn::expire(), IdentReturn::expire()]);
        $this->assertSame([true, null, 1, true, '2027-01-10'], $state());
        $this->assertSame(1, DB::table('security_events')->where('action', 'account.login_due_ended')->count());
        $this->assertFalse($this->user->isInUse());
        $this->assertFalse(User::query()->inUse()->whereKey($this->user->id)->exists());

        // 12 Monate ohne Anmeldung: gesperrt, auch mit Verknüpfung und eigenem Passwort; der Halt öffnet das Konto nicht
        DB::table('users')->where('id', $this->user->id)->update(['created_at' => '2025-01-10 08:00:00']);
        $lock = fn (): int => (new UnusedStaffAccountCategory)->process(CarbonImmutable::now(), true)->deleted;
        $this->travelTo('2028-02-09 03:00:00');
        $this->assertSame(0, $lock());
        $this->travelTo('2028-02-11 03:00:00');   // SQLite speichert das Datum mit Uhrzeit: ein Tag Abstand
        $this->assertSame(1, $lock());
        $this->assertSame([false, null, 1, true, null], $state());
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_unused_disabled' && str_contains($mail->render(), 'Funktion der Schulverwaltung'));
        $this->assertSame([IdentReturn::UNUSED, 'review'], [$this->user->lock_reason, IdentReturn::manualHint($this->user)]);
        IdentReturn::unlock(new Identity(IdentLogin::PROVIDER, FakeIdent::ISSUER, 'fake-sub-0001'), $hold);
        $this->assertFalse($this->user->refresh()->isActive());
    }

    /** #508: Sperrt und entsperrt die Schule ein Konto nur für den Halt, beginnt eine Frist; Ruhetage nach dem letzten Öffnen bleiben für die Prüfung. */
    public function test_halt_konto_von_hand_gesperrt(): void
    {
        $admin = $this->account('org_admin');
        IdentReturn::arrived($this->user, new ModuleAssignment(Organization::id(), ['audit_hold']));
        app(AccountAdministration::class)->disable($admin, $this->user->refresh());
        app(AccountAdministration::class)->enable($admin, $this->user->refresh());
        $this->assertSame([today()->addDays(90)->toDateString(), null, false], [$this->user->refresh()->ident_login_due_on?->toDateString(), $this->user->ident_hold_only_on, $this->user->isInUse()]);

        DB::table('users')->where('id', $this->user->id)->update(['ident_hold_only_on' => today()->toDateString(), 'ident_login_due_on' => today()->subDay()->toDateString(), 'ident_last_reopening' => true, 'ident_login_paused_days' => 7]);
        $this->assertSame(0, IdentReturn::expire());
        $this->assertSame([true, null, 7], [$this->user->refresh()->isActive(), $this->user->ident_login_due_on, $this->user->ident_login_paused_days]);
    }

    /** #508: Erst eine Anmeldung mit einer Funktion der Schulverwaltung öffnet das Konto wieder ganz, auch ohne Frist. */
    public function test_nach_dem_halt_wieder_mit_funktion(): void
    {
        IdentReturn::arrived($this->user, new ModuleAssignment(Organization::id(), ['audit_hold']));
        $this->assertFalse($this->user->refresh()->isInUse());
        IdentReturn::arrived($this->user, new ModuleAssignment(Organization::id(), ['audit_hold', 'editor']));
        $this->assertTrue($this->user->refresh()->isInUse());
        $this->assertNull($this->user->ident_hold_only_on);
    }

    /** #508, GR11: Zahl, Merkmal und Ruhetage enden 12 Monate nach dem Ende der Zuordnung, ausser es besteht eine neue. */
    public function test_angaben_enden_12_monate_nach_der_zuordnung(): void
    {
        $values = ['ident_reopened_count' => 2, 'ident_last_reopening' => true, 'ident_reviewed_reopening' => true, 'ident_login_paused_days' => 5];
        DB::table('users')->where('id', $this->user->id)->update($values + ['disabled_at' => '2027-01-05 08:00:00', 'updated_at' => '2027-01-05 08:00:00']);
        $state = fn (): array => array_map(fn (string $column): mixed => $this->user->refresh()->{$column}, array_keys($values));
        $this->travelTo('2027-01-10 10:00:00');
        IdentTransitions::release(Organization::id());

        $this->travelTo('2028-01-10 05:40:00');
        IdentReturn::expire();
        $this->assertSame(array_values($values), $state());
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        $this->travelTo('2028-01-11 05:40:00');
        IdentReturn::expire();
        $this->assertSame(array_values($values), $state());   // neue Zuordnung

        IdentTransitions::release(Organization::id());
        $this->travelTo('2029-01-11 05:41:00');
        $this->artisan('registry:ident-geloeschte-melden')->assertSuccessful();
        IdentReturn::expire();
        $this->assertSame([null, false, false, 0], $state());
        $this->assertSame('2027-01-05', $this->user->updated_at?->toDateString());
        $event = DB::table('security_events')->where('action', 'account.reopening_forgotten')->sole();   // nur einmal
        $this->assertStringNotContainsString($this->user->id, (string) json_encode($event));
        $this->assertSame(1, json_decode((string) $event->details, true)['accounts']);
    }

    /** #484, Punkt 6: Fällt die Anmeldung für alle aus, ruht die Frist, höchstens 30 Tage; danach nennt eine Mail das neue Ende. */
    public function test_frist_ruht_bei_einem_ausfall_hoechstens_30_tage(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $this->woken();
        $url = config('eduksx.access_state.ident_url');
        $switch = fn (bool $on) => config(['eduksx.access_state.ident_url' => $on ? $url : null]);
        $state = fn (): array => [$this->user->refresh()->ident_login_due_on?->toDateString(), $this->user->ident_login_paused_days];
        $this->travelTo('2027-03-24 05:40:00');   // am Tag nach dem Ende
        $switch(false);
        $this->assertTrue(IdentOutage::active());
        $this->assertSame(0, IdentReturn::expire());
        $this->assertSame(0, IdentReturn::expire());   // am selben Tag nur einmal
        $this->assertSame(['2027-03-24', 1], $state());
        $this->travelTo('2027-03-27 05:40:00');   // zwei Läufe fielen aus
        IdentOutage::count();
        $this->assertSame(['2027-03-27', 4], $state());

        $switch(true);
        $this->travelTo('2027-03-27 09:00:00');
        IdentOutage::count();
        IdentOutage::count();
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'ident_login_extended' && str_contains($mail->render(), '27.03.2027'));
        foreach (['account.login_due_paused', 'account.login_due_resumed'] as $action) {
            $event = DB::table('security_events')->where('action', $action)->sole();
            $this->assertStringNotContainsString($this->user->id, (string) json_encode($event));
        }

        $switch(false);
        $this->travelTo('2027-03-28 05:40:00');
        $updated = $this->user->refresh()->updated_at;
        IdentOutage::count();
        $this->assertEquals($updated, $this->user->refresh()->updated_at);
        $this->travelTo('2027-05-10 05:40:00');
        IdentOutage::count();
        $this->assertSame(30, $this->user->refresh()->ident_login_paused_days);
        $this->travelTo('2027-05-11 05:40:00');
        $this->assertSame(1, IdentReturn::expire());   // länger wartet die Sperre nicht
        $this->assertSame([null, 0], $state());
        $switch(true);
        IdentOutage::count();   // das Ende steht auch im Protokoll, wenn keine Frist mehr läuft
        $this->assertSame([2, 2], [DB::table('security_events')->where('action', 'account.login_due_paused')->count(), DB::table('security_events')->where('action', 'account.login_due_resumed')->count()]);
    }

    public function test_migration_zum_oeffnen_nach_pruefung(): void
    {
        $migration = require database_path('migrations/2026_12_23_001400_add_reviewed_reopening_to_users.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'reopening_reason'));
        $migration->up();
        $this->assertSame([null, false, 0], [$this->user->refresh()->ident_reopened_count, $this->user->ident_reviewed_reopening, $this->user->ident_login_paused_days]);
    }

    /** 1476: Sperren und Entsperren hebt schon die erste Frist nicht auf; abgelaufen während der Sperre, beginnt eine neue. */
    public function test_sperren_und_entsperren_hebt_die_frist_nicht_auf(): void
    {
        $admin = $this->account('org_admin');
        $this->travelTo('2026-12-23 10:00:00');
        $this->woken();
        $this->user->forceFill(['last_login_on' => '2026-12-20'])->save();
        $accounts = app(AccountAdministration::class);
        $this->travel(30)->days();
        $accounts->disable($admin, $this->user);
        $accounts->enable($admin, $this->user->refresh());
        $this->assertSame([false, 1, '2027-03-23'], [$this->user->refresh()->isInUse(), $this->user->ident_reopened_count, $this->user->ident_login_due_on?->toDateString()]);

        $accounts->disable($admin, $this->user);
        $this->travelTo('2027-03-24 05:40:00');
        $this->assertSame(0, IdentReturn::expire());
        $this->assertNull($this->user->refresh()->ident_login_due_on);   // 1480
        $accounts->enable($admin, $this->user);
        $this->assertSame('2027-06-22', $this->user->refresh()->ident_login_due_on?->toDateString());
    }

    /** «Behalten» hebt bei offenem Konto die laufende Frist nicht auf. */
    public function test_behalten_laesst_die_frist_eines_offenen_kontos(): void
    {
        $this->lapsed('2026-06-22');
        $admin = $this->account('org_admin');
        app(AccountAdministration::class)->enable($admin, $this->user, true);
        $this->user->refresh()->forceFill(['ident_held' => IdentHeld::DELETE, 'ident_held_at' => now()])->save();
        app(AccountErasure::class)->keep($admin, $this->user, '2026-9', 'proceeding');
        $this->assertSame([null, '2027-06-22', 1, true], [$this->user->refresh()->ident_held, $this->user->ident_login_due_on?->toDateString(), $this->user->ident_reopened_count, $this->user->ident_last_reopening]);
    }

    /** 1475: Der Befehl öffnet kein Konto an Frist und Zählung vorbei. */
    public function test_befehl_umgeht_die_frist_nicht(): void
    {
        $this->lapsed('2026-06-22');
        DB::table(Federation::TABLE)->where('account_id', $this->user->id)->delete();
        $reset = ['email' => $this->user->email, '--zuruecksetzen' => true, '--auftrag' => '2026-9'];
        $this->artisan('registry:konto-anlegen', $reset)->expectsOutputToContain('Administration › Benutzer entsperren')->assertFailed();
        app(AccountAdministration::class)->enable($this->account('org_admin'), $this->user, true);
        $this->travelTo('2027-06-23 05:40:00');
        $this->assertSame(1, IdentReturn::expire());
        $this->artisan('registry:konto-anlegen', $reset)->expectsOutputToContain('nicht mehr öffnen')->assertFailed();
        $this->assertFalse($this->user->refresh()->isActive());
    }

    public function test_hinweis_auf_das_letzte_oeffnen(): void
    {
        $this->lapsed('2026-06-22');
        $this->assertSame('last', IdentReturn::manualHint($this->user));
        // fiel die Funktion weg, öffnet nur Ident: kein Angebot zum Entsperren
        $this->assertNull(IdentReturn::manualHint($this->user->replicate()->forceFill(['id' => $this->user->id, 'lock_reason' => IdentReturn::ROLE_ENDED])));
        app(AccountAdministration::class)->enable($this->account('org_admin'), $this->user, true);
        $this->assertNull(IdentReturn::manualHint($this->user->refresh()));
        $this->travelTo('2027-06-23 05:40:00');
        IdentReturn::expire();
        $this->assertSame('review', IdentReturn::manualHint($this->user->refresh()));
        $this->assertFalse(AccountErasure::isOverdue($this->user));
        $this->travel(91)->days();
        $this->assertTrue(AccountErasure::isOverdue($this->user));
    }

    /** Die Kontoseite öffnet ein letztes Mal nur mit der Bestätigung. Direkt am Controller: lokale Konten haben bei geführter Schule keine Rechte. */
    public function test_letztes_oeffnen_verlangt_die_bestaetigung(): void
    {
        $this->lapsed('2026-06-22');
        $admin = $this->account('org_admin');
        $enable = function (array $input) use ($admin): void {
            $request = HttpRequest::create('/', 'POST', $input);
            $request->setUserResolver(fn (): User => $admin);
            app(UserController::class)->enable($request, $this->user->refresh());
        };
        try {
            $enable([]);
            $this->fail('Ohne Bestätigung geöffnet.');
        } catch (ValidationException) {
            $this->assertFalse($this->user->refresh()->isActive());
        }
        $enable(['letztes' => '1']);
        $this->assertSame([true, true], [$this->user->refresh()->isActive(), $this->user->ident_last_reopening]);
    }

    public function test_migration_zum_oeffnen_von_hand(): void
    {
        $this->woken();
        $migration = require database_path('migrations/2026_12_23_001200_add_ident_reopening_to_users.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'ident_reopened_count'));
        $migration->up();
        $this->assertSame([0, false], [$this->user->refresh()->ident_reopened_count, $this->user->ident_last_reopening]);
    }

    public function test_migration_der_frist_laesst_sich_zuruecknehmen(): void
    {
        $this->user->forceFill(['disabled_at' => now(), 'lock_reason' => IdentReturn::NOT_RETURNED])->save();
        $later = require database_path('migrations/2026_12_23_001300_allow_replaced_lock_reason_on_users.php');
        $later->down();   // in umgekehrter Reihenfolge: Beide ändern dieselbe Prüfung
        $migration = require database_path('migrations/2026_12_23_001100_add_ident_login_due_on_to_users.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'ident_login_due_on'));
        $this->assertSame(IdentReturn::UNUSED, DB::table('users')->where('id', $this->user->id)->value('lock_reason'));
        $migration->up();
        $later->up();
        $this->assertSame(1, DB::table('users')->where('id', $this->user->id)->update(['lock_reason' => IdentReturn::NOT_RETURNED]));
    }

    /** 1473: Ein geänderter Text ohne Platzhalter verschweigt das Datum nicht. */
    public function test_mitteilung_nennt_die_frist_auch_mit_eigenem_text(): void
    {
        app(Settings::class)->set([MailTemplates::keys('konto-mitteilung', 'ident_role_returned')[1] => "Guten Tag {name}\n\nIhr Konto ist offen.\n\n{signatur}"]);
        $this->assertStringContainsString('Melden Sie sich bis 23.03.2027', (new AccountNoticeMail('ident_role_returned', 'Petra Beispiel', dueOn: '23.03.2027'))->render());
        $this->assertStringNotContainsString('Melden Sie sich bis', (new AccountNoticeMail('enabled', 'Petra Beispiel'))->render());
    }

    /** 1469: Prüffrist von 90 Tagen ab der erneuten Sperre. */
    public function test_erneute_sperre_wird_nach_90_tagen_ueberfaellig(): void
    {
        $this->woken();
        $this->travel(91)->days();
        $this->assertSame(1, IdentReturn::expire());
        $this->assertFalse(AccountErasure::isOverdue($this->user->refresh()));
        $this->travel(91)->days();
        $this->assertTrue(AccountErasure::isOverdue($this->user));
    }

    /** 1469: Erneutes Ruhen und Wecken verlängert nicht; läuft die Frist während der Sperre ab, bleibt es bei einer Prüfung. */
    public function test_erneut_geweckt_laeuft_die_frist_weiter(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $this->woken();
        $this->travel(30)->days();
        $this->woken();
        $this->assertSame('2027-03-23', $this->user->ident_login_due_on?->toDateString());

        $this->travel(30)->days();
        (new IdentAccounts)->removeMembership($this->user->id, Organization::id());
        $since = $this->user->refresh()->disabled_at;
        $this->travelTo('2027-03-24 05:40:00');
        $this->assertSame([], (new IdentAccounts)->wakeMemberships(Organization::id(), [$this->user->id], CarbonImmutable::now('UTC')));
        $this->assertSame(1, IdentReturn::expire());
        $this->user->refresh();
        $this->assertSame(IdentReturn::NOT_RETURNED, $this->user->lock_reason);
        $this->assertTrue($this->user->disabled_at?->equalTo($since));
    }

    /** @param  array<string, mixed>  $values */
    #[DataProvider('closedReviews')]
    public function test_andere_sperren_weckt_der_abgleich_nicht(array $values): void
    {
        (new IdentAccounts)->removeMembership($this->user->id, Organization::id());
        DB::table('users')->where('id', $this->user->id)->update($values);
        $this->travel(1)->hours();
        $this->assertSame(0, IdentReconciliation::run()['pairs']);
        $this->assertSame([], (new IdentAccounts)->wakeMemberships(Organization::id(), [$this->user->id], CarbonImmutable::now('UTC')));
        $this->assertFalse($this->user->refresh()->isActive());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function closedReviews(): array
    {
        return [
            'dauerhaft oder von Hand gesperrt' => [['lock_reason' => null]],
            '12 Monate ohne Anmeldung' => [['lock_reason' => IdentReturn::UNUSED]],
            'nach dem Öffnen nicht angemeldet' => [['lock_reason' => IdentReturn::NOT_RETURNED]],
            'Frist zur Anmeldung abgelaufen' => [['ident_login_due_on' => now()->subDay()->toDateString()]],
            'Löschung gemeldet' => [['ident_held' => IdentHeld::DELETE, 'ident_held_at' => '2026-12-01 08:00:00']],
            'Löschung beantragt' => [['deletion_requested_at' => now()->toDateTimeString(), 'deletion_reference' => '2026-9']],
        ];
    }

    /** 1467: Ein verfallener Antrag auf Löschung beendet die Prüfung nicht; ohne Verknüpfung fragt und weckt niemand. */
    public function test_verfallener_loeschantrag_haelt_das_konto_nicht_zu(): void
    {
        (new IdentAccounts)->removeMembership($this->user->id, Organization::id());
        DB::table('users')->where('id', $this->user->id)->update(['deletion_requested_at' => now()->toDateTimeString(), 'deletion_reference' => '2026-9']);
        $this->travel(RoleRequests::validDays() + 1)->days();
        $link = (array) DB::table(Federation::TABLE)->sole();
        DB::table(Federation::TABLE)->delete();
        $this->assertSame([], (new IdentAccounts)->wakeMemberships(Organization::id(), [$this->user->id], CarbonImmutable::now('UTC')));
        DB::table(Federation::TABLE)->insert($link);
        $this->reconcile();
        $this->assertTrue($this->user->refresh()->isActive());
        $this->assertNull($this->user->deletion_requested_at);
    }

    public function test_geloescht_in_ident_gilt_auch_fuer_gesperrte_konten(): void
    {
        (new IdentAccounts)->removeMembership($this->user->id, Organization::id());
        $this->status['fake-sub-0001'] = 'unknown';
        $this->travel(1)->hours();
        $this->reconcile();
        $this->travel(25)->hours();
        $this->reconcile();
        $this->assertSame(1, IdentAbsence::reportDeleted());
        $this->assertSame([IdentHeld::DELETE, null], [$this->user->refresh()->ident_held, $this->user->lock_reason]);
        $this->status = [];
        $this->travel(1)->hours();
        $this->reconcile();
        $this->assertFalse($this->user->refresh()->isActive());
    }

    public function test_fehlende_zuweisung_ruht_und_sperrt_nach_bestaetigung(): void
    {
        $this->travelTo($rested = now()->startOfSecond());   // angehaltene Uhr: sonst wechselt die Sekunde zwischen Abgleich und Vergleich
        $this->status['fake-sub-0001'] = 'unassigned';
        $this->reconcile();
        $this->assertFalse($this->user->refresh()->mayEnter());
        $this->assertTrue($this->user->isActive());
        $this->assertSame([$this->user->id => IdentAbsence::UNASSIGNED], IdentAbsence::open());

        // GR11: Auch das Ruhen ohne Sperre zählt
        $this->travel(AccountErasure::REVIEW_DAYS - 1)->days();
        $this->assertSame(0, IdentAbsence::overdue());
        $this->travel(2)->days();
        $this->assertSame(1, IdentAbsence::overdue());
        $this->travelTo($rested);

        // hält die Notbremse oder beginnt die Bestätigung neu, bleibt der Beginn des Ruhens
        $this->travel(10)->days();
        DB::table(IdentReconciliation::MARKS)->update(['first_seen_at' => now('UTC')]);
        $this->travel(25)->hours();
        $this->reconcile();
        $this->assertFalse($this->user->refresh()->isActive());
        $this->assertDatabaseCount(IdentReconciliation::MARKS, 0);
        $this->assertTrue($rested->equalTo($this->user->ident_rested_at));
        $this->assertNull($this->user->ident_held);
        $this->assertDatabaseHas('security_events', ['action' => 'membership.removed_by_ident']);

        // «unassigned» ändert am gesperrten Konto nichts mehr
        $this->travel(1)->days();
        $this->reconcile();
        $this->assertDatabaseCount(IdentReconciliation::MARKS, 0);
        $this->travel(AccountErasure::days())->days();
        $this->assertTrue(AccountErasure::isDue($this->user));

        // GR11: 90 Tage ab dem Beginn des Ruhens, nicht ab der Sperre
        $this->travelTo($rested->copy()->addDays(AccountErasure::REVIEW_DAYS)->subHour());
        $this->assertFalse(AccountErasure::isOverdue($this->user));
        $this->travel(2)->hours();
        $this->assertTrue(AccountErasure::isOverdue($this->user));
        $this->user->forceFill(['disabled_at' => null])->save();
        $this->assertNull($this->user->refresh()->ident_rested_at);
    }

    public function test_primar_konten_fragt_der_abgleich_nicht_an(): void
    {
        $this->user->forceFill(['role' => User::PRIMARY_OFFICE, 'sending_municipality_id' => SendingMunicipality::factory()->create()->id])->save();
        $this->linkIdent($this->user, 'fake-sub-0001');   // der Wechsel der Rolle hat die Verknüpfung gelöst
        $this->status['fake-sub-0001'] = 'removed';
        $this->assertSame(0, IdentReconciliation::run()['pairs']);
        $this->assertTrue($this->user->refresh()->mayEnter());
    }

    public function test_notbremse_haelt_die_meldung_zurueck(): void
    {
        for ($i = 2; $i <= 5; $i++) {
            $this->linkIdent(User::factory()->role('editor')->create(), 'fake-sub-000'.$i);
            $this->status['fake-sub-000'.$i] = 'unknown';
        }
        $this->assertTrue(IdentReconciliation::run()['held']);
        $this->travel(25)->hours();
        IdentReconciliation::run();
        $this->assertSame(0, IdentAbsence::reportDeleted());
        $this->assertCount(4, IdentAbsence::open());   // der Zugang ruht trotzdem
    }

    public function test_behalten_beendet_die_ruhe(): void
    {
        $admin = User::factory()->role('admin')->withTwoFactor()->create();
        $this->status['fake-sub-0001'] = 'unknown';
        $this->reconcile();
        $this->travel(25)->hours();
        $this->reconcile();
        $this->assertSame(1, IdentAbsence::reportDeleted());

        app(AccountErasure::class)->keep($admin, $this->user->refresh(), '2026-431', 'proceeding');
        // wer «Behalten» entscheidet, gibt die neue Verknüpfung nicht selbst frei (VK14 c)
        $this->assertSame([$admin->id], json_decode((string) DB::table(IdentityLinks::BLOCKS)->where('account_id', $this->user->id)->value('triggered_by_ids'), true));
        $this->user->refresh()->forceFill(['disabled_at' => null])->save();
        $this->assertTrue($this->user->mayEnter());
        $this->assertSame(IdentLinks::RELEASE_BY_OTHER, IdentLinks::managed($admin, $this->user)['release_problem'] ?? null);
    }

    public function test_nach_dem_zurueckspielen_bleibt_ident_zu_bis_ein_lauf_gelingt(): void
    {
        $this->reconcile();
        $this->down = true;
        $this->artisan('registry:ident-nach-wiederherstellung')->assertFailed();
        $this->assertTrue(IdentReconciliation::restorePending());
        $this->viaIdent()->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertTrue($this->passwordLogin());   // die eigene Anmeldung bleibt

        $this->down = false;
        $this->reconcile();
        $this->assertFalse(IdentReconciliation::restorePending());
    }

    public function test_system_und_benutzerliste_zeigen_den_stand(): void
    {
        $text = fn (): string => array_column(IdentStatus::checks(), 'text', 'name')['Bestandsabgleich'];
        $this->assertStringContainsString('Noch kein erfolgreicher Lauf', $text());
        $this->status['fake-sub-0001'] = 'unknown';
        $this->reconcile();
        $this->assertStringContainsString('Ruhende Konten: 1.', $text());
        $this->assertStringNotContainsString($this->user->name, $text());

        IdentTransitions::release(Organization::id());   // sonst braucht die Administration eine Anmeldung über Ident
        $admin = $this->account('org_admin');
        $this->actingAs($this->login($admin))->get('/admin/benutzer/'.$this->user->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('account.ident_paused', 'unknown')->where('account.disabled', false));

        config(['eduksx.ident_reconciliation.enabled' => false]);
        $this->assertStringContainsString('Ausgeschaltet', $text());
        $this->assertFalse($this->user->refresh()->mayEnter());   // ausgeschaltet hebt nichts auf
    }
}
