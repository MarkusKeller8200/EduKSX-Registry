<?php

namespace Tests\Feature;

use App\Access\AccountDisclosure;
use App\Access\Ident\IdentAccounts;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Access\PrimaryAccessEnd;
use App\Access\RegistryAccounts;
use App\Access\RoleModel;
use App\Jobs\SendTransitionCode;
use App\Mail\AccountNoticeMail;
use App\Mail\LeadCodeMail;
use App\Mail\MailWaiting;
use App\Models\SendingMunicipality;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionClaim;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionScopeMunicipality;
use App\Models\User;
use App\Retention\Categories\PrimaryAccountCategory;
use App\Retention\RetentionDates;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Access\LeadAccounts;
use App\Transition\Access\LeadInvitations;
use App\Transition\Access\TeacherAccounts;
use App\Transition\Access\TransitionAccesses;
use App\Transition\Access\TransitionCodes;
use App\Transition\Access\TransitionProposals;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Testing\ReleasedState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\IdentTransitionFake;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;
use Tests\WithIdent;
use Throwable;

/** Leitung einer abgebenden Schulgemeinde (#510 Paket 6h): einladen, bestätigen, Konto mit der ersten Anmeldung. */
final class TransitionLeadAccessTest extends TestCase
{
    use IdentTransitionFake, RefreshDatabase, RoleModelFixtures, TransitionFixtures, WithIdent {
        WithIdent::setUp as private setUpIdent;
        WithIdent::setUp insteadof IdentTransitionFake;
    }

    private const EMAIL = 'leitung@gemeinde.example';

    private const PAGE = '/verwaltung/uebertritt-zugaenge';

    private const TRANSFER = '7c6b5a49-3827-4615-a504-f3e2d1c0b9a8';

    private int $security = 0;

    private SendingMunicipality $municipality;

    protected function setUp(): void
    {
        $this->setUpIdent();
        $this->fakeTransitions();
        $this->municipality = $this->class->school->municipality;
        $this->municipality->forceFill(['domain' => 'gemeinde.example'])->save();
    }

    // ---- Einladen

    private function invite(string $email = self::EMAIL, ?string $municipality = null): TestResponse
    {
        return $this->post("/verwaltung/einschulungen/{$this->round->id}/leitungen", ['municipality_id' => $municipality ?? $this->municipality->id, 'email' => $email]);
    }

    private function row(): TransitionScopeMunicipality
    {
        return TransitionScopeMunicipality::query()->where('sending_municipality_id', $this->municipality->id)->sole();
    }

    /** @param array<string, mixed> $change */
    private function invitation(string $state = 'redeemed', array $change = []): TransitionLeadInvitation
    {
        $claim = $this->claim();
        $this->claims[$claim->claim_id] = $state;
        $invitation = new TransitionLeadInvitation;
        $invitation->forceFill($change + ['transition_scope_municipality_id' => $this->row()->id, 'state' => TransitionLeadInvitation::PURSUED, 'transition_claim_id' => $claim->id,
            'codes_sent' => 1, 'mail_sent_at' => now(), 'email' => self::EMAIL, 'expires_at' => now()->addDays(14)])->save();

        return $invitation;
    }

    private function local(string $email, string $name = 'Petra Muster', ?SendingMunicipality $municipality = null): User
    {
        $user = User::factory()->withTwoFactor()->make(['email' => $email, 'name' => $name, 'role' => User::PRIMARY_OFFICE]);
        $user->forceFill(['sending_municipality_id' => ($municipality ?? $this->municipality)->id])->save();

        return $user;
    }

    /** #616: Führt Ident die Schule, enden die bisherigen Konten, sobald Leitungen über Ident eingeladen werden können; nie ausgesetzt. */
    public function test_bisherige_konten_enden_auch_wenn_ident_fuehrt(): void
    {
        $this->municipality->forceFill(['contact_email' => 'schulverwaltung@gemeinde.example'])->save();
        $user = $this->local('schulverwaltung@gemeinde.example');
        config([IdentRoles::SWITCH.'.enabled' => true]);
        IdentRoles::apply();
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        $this->assertTrue(IdentRoles::leads());
        $this->assertFalse(PrimaryAccessEnd::blockedByIdent());
        $this->assertSame('ok', PrimaryAccessEnd::check()['status'] ?? null);
        $day = CarbonImmutable::now(RetentionDates::TIMEZONE);
        PrimaryAccessEnd::announce($user, null, $day);
        $this->assertSame(PrimaryAccessEnd::DELETE, $user->refresh()->primary_access_end);
        $this->assertTrue(PrimaryAccessEnd::stillAnnounced($user));

        config(['registry.ident_transitions.access' => false]);
        $this->assertTrue(PrimaryAccessEnd::blockedByIdent());
        $this->assertSame('warning', PrimaryAccessEnd::check()['status'] ?? null);
    }

    /** #616: Der Lösch-Job lässt laufende Zugänge über Ident und Konten daraus stehen; gesperrte endet er auch ohne Weg über Ident. */
    public function test_loeschjob_verschont_zugaenge_ueber_ident(): void
    {
        config([IdentRoles::SWITCH.'.enabled' => true]);
        IdentRoles::apply();
        $names = ['bisher', 'gebunden', 'ident', 'gesperrt'];
        $users = array_combine($names, array_map(fn (string $name): User => $this->local("$name@gemeinde.example"), $names));
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        $old = now()->subMonths(14);
        DB::table('users')->whereIn('id', array_map(fn (User $user): string => $user->id, $users))->update(['created_at' => $old, 'last_login_on' => $old->toDateString()]);
        $binding = new TransitionLeadBinding;
        $binding->forceFill(['transition_scope_municipality_id' => $this->row()->id, 'assignment_id' => (string) Str::uuid(), 'user_id' => $users['gebunden']->id, 'ends_on' => now()->addMonths(5)->toDateString()])->save();
        DB::table('users')->where('id', $users['ident']->id)->update(['transition_linked_on' => $old->toDateString()]);
        DB::table('users')->where('id', $users['gesperrt']->id)->update(['disabled_at' => $old]);
        $left = function (): array {
            foreach (['primary_notice', 'primary_accounts'] as $key) {
                $count = (new PrimaryAccountCategory($key))->process(CarbonImmutable::now(RetentionDates::TIMEZONE), true);
                $this->assertSame(0, $count->failed);
            }

            return User::query()->where('email', 'like', '%@gemeinde.example')->orderBy('email')->pluck('email')->map(fn (string $email): string => Str::before($email, '@'))->all();
        };

        config(['registry.ident_transitions.access' => false]);
        $this->assertStringContainsString(': 2.', PrimaryAccessEnd::check()['text'] ?? '');
        $this->assertSame(['bisher', 'gebunden', 'gesperrt', 'ident'], $left());
        $this->travel(31)->days();
        $this->assertSame(['bisher', 'gebunden', 'ident'], $left());

        config(['registry.ident_transitions.access' => true]);
        $this->assertSame(['bisher', 'gebunden', 'ident'], $left());
        $this->travel(31)->days();
        $this->assertSame(['gebunden', 'ident'], $left());
    }

    public function test_einladen_mit_code_ohne_adresse_in_protokoll_und_versand(): void
    {
        $this->signIn('secretariat');
        $page = "/verwaltung/einschulungen/{$this->round->id}/vorschlaege";
        $this->get($page)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('leads.max', 3)->where('leads.open', [])
            ->where('leads.choices', fn (mixed $rows): bool => collect($rows)->firstWhere('id', $this->municipality->id)['free'] === 3));
        $this->invite(' Leitung@Gemeinde.example ')->assertSessionHasNoErrors();
        $invitation = TransitionLeadInvitation::query()->sole();
        $this->assertSame([self::EMAIL, 1, TransitionLeadInvitation::PURSUED, '2027-02-15'], [$invitation->email, $invitation->codes_sent, $invitation->state, $invitation->expires_at->toDateString()]);
        $this->assertNotNull($invitation->mail_sent_at);
        $this->assertSame([TransitionClaim::query()->sole()->claim_id => 'open'], $this->claims);
        $code = '';
        Mail::assertSent(LeadCodeMail::class, function (LeadCodeMail $mail) use (&$code): bool {
            $code = Str::after($mail->link, '#');
            foreach ([$this->municipality->name, $mail->link, '15.02.2027', 'lässt es sich vorlesen', 'sperrt es die Schule'] as $text) {
                $this->assertStringContainsString($text, $mail->render());
            }

            return $mail->hasTo(self::EMAIL);
        });
        $this->assertSame(43, strlen($code));
        $stored = (string) json_encode([DB::table('transition_lead_invitations')->get(), DB::table('security_events')->get(), DB::table('email_dispatches')->get(), DB::table('data_changes')->get(), DB::table('transition_claims')->get()]);
        $this->assertStringNotContainsString($code, $stored);
        $this->assertStringNotContainsString(self::EMAIL, $stored);
        $this->assertDatabaseHas('email_dispatches', ['message_type' => 'access_code', 'status' => 'sent', 'recipient_email' => 'l…@gemeinde.example']);
        $this->assertDatabaseHas('security_events', ['action' => 'transition_access.lead_invited']);
        $this->assertSame(0, TransitionCodes::orphans()->count());
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('leads.open.0.email', self::EMAIL)->where('leads.open.0.without_code', false)->missing('leads.open.0.redeemed'));
        $this->invite()->assertSessionHasErrors('email');
        $this->assertCount(1, $this->claims);
    }

    /** @return array<string, array{\Closure(self): mixed, string, 2?: string}> */
    public static function refused(): array
    {
        return [
            'fremde Domain' => [fn (): null => null, 'email', 'leitung@anderswo.example'],
            'Gemeinde ohne Domain' => [fn (self $t): mixed => $t->municipality->forceFill(['domain' => null, 'contact_email' => null])->save(), 'municipality_id'],
            'Gemeinde nicht gemeldet' => [fn (self $t): mixed => $t->municipality = SendingMunicipality::factory()->create(['domain' => 'gemeinde.example']), 'municipality_id'],
            'Konto einer anderen Gemeinde' => [fn (self $t): mixed => $t->local(self::EMAIL, municipality: SendingMunicipality::factory()->create()), 'email'],
            'Konto gesperrt' => [fn (self $t): mixed => $t->local(self::EMAIL)->forceFill(['disabled_at' => now()])->save(), 'email'],
            'Ident nicht erreichbar' => [fn (self $t): string => $t->answer = 'down', 'proposal'],
            'Stand nicht bestätigt' => [fn (self $t): mixed => $t->scope()->forceFill(['confirmed_sequence' => null, 'confirmed_at' => null])->save(), 'proposal'],
            'ausgeschaltet' => [function (self $t): void {
                $t->invitation(change: ['email' => 'andere@gemeinde.example']);
                config(['registry.ident_transitions.access' => false]);
            }, 'proposal'],
        ];
    }

    /** @param \Closure(self): mixed $prepare */
    #[DataProvider('refused')]
    public function test_keine_einladung(\Closure $prepare, string $field, string $email = self::EMAIL): void
    {
        $this->signIn('admin');
        $prepare($this);
        $before = TransitionLeadInvitation::query()->count();
        $this->invite($email)->assertSessionHasErrors($field);
        $this->assertSame($before, TransitionLeadInvitation::query()->count());
        Mail::assertNothingSent();
    }

    public function test_recht_und_schalter(): void
    {
        $this->signIn('editor');
        $this->invite()->assertForbidden();
        config(['registry.ident_transitions.access' => false]);
        $this->signIn('admin');
        $this->invite()->assertNotFound();
    }

    /** Höchstens drei je Gemeinde; offene Einladungen zählen mit, in Ident beendete nicht. */
    public function test_hoechstens_drei_leitungen(): void
    {
        $this->signIn('admin');
        $this->lead();
        $this->invitation(change: ['email' => 'zwei@gemeinde.example']);
        $this->invitation(change: ['email' => 'drei@gemeinde.example']);
        $this->invite()->assertSessionHasErrors('municipality_id');
        TransitionLeadBinding::query()->update(['created_at' => now()->subHour()]);
        $this->assignments = [];
        $this->invite()->assertSessionHasNoErrors();
        $this->assertSame(3, LeadInvitations::taken($this->row()->id));
    }

    public function test_neuer_code_und_zurueckziehen(): void
    {
        $this->signIn('admin');
        $this->invite();
        $invitation = TransitionLeadInvitation::query()->sole();
        $old = array_key_first($this->claims);
        $invitation->forceFill(['verified_at' => now(), 'verified_by_id' => User::query()->firstOrFail()->id])->save();
        $renew = fn (int $seen): TestResponse => $this->post("/verwaltung/leitungen/{$invitation->id}/neuer-code", ['codes_sent' => $seen]);
        $renew(0)->assertSessionHasErrors('proposal');
        $this->answer = 'down';
        $renew(1)->assertSessionHasErrors('proposal');
        $this->assertSame([$old], array_keys($this->claims));
        $this->answer = null;
        $renew(1)->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey($old, $this->claims);
        $this->assertSame([2, null, '2027-02-15'], [$invitation->refresh()->codes_sent, $invitation->verified_at, $invitation->expires_at->toDateString()]);
        $renew(2)->assertSessionHasNoErrors();
        $renew(3)->assertSessionHasErrors('proposal');
        Mail::assertSent(LeadCodeMail::class, 3);

        $this->post("/verwaltung/leitungen/{$invitation->id}/zurueckziehen")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('transition_lead_invitations', 0);
        TransitionCodes::cleanUp();
        $this->assertSame([], $this->claims);
        $this->assertStringContainsString('withdrawn', (string) DB::table('security_events')->where('action', 'transition_access.invitation_ended')->sole()->details);
    }

    public function test_wartende_mail_geht_nach_dem_rueckzug_nicht_hinaus(): void
    {
        Queue::fake();
        $this->signIn('admin');
        $this->invite()->assertSessionHasNoErrors();
        $job = Queue::pushed(SendTransitionCode::class)->sole();
        $this->assertNull(TransitionLeadInvitation::query()->sole()->mail_sent_at);
        LeadInvitations::withdraw(TransitionLeadInvitation::query()->sole());
        $job->handle();
        Mail::assertNothingSent();
        $this->assertDatabaseHas('email_dispatches', ['status' => 'failed', 'error_code' => 'proposal_ended']);
    }

    /** #1071: Der Auftrag gilt nicht als gescheitert, solange das Versandkonto auf eine neue Anmeldung wartet. */
    public function test_warten_auf_das_versandkonto_verwirft_den_code_nicht(): void
    {
        Queue::fake();
        $this->signIn('admin');
        $this->invite()->assertSessionHasNoErrors();
        $job = Queue::pushed(SendTransitionCode::class)->sole();
        Mail::shouldReceive('to->send')->andThrow(new MailWaiting);
        $this->assertThrows(fn () => $job->handle(), MailWaiting::class);
        $this->assertDatabaseHas('email_dispatches', ['id' => $job->dispatchId, 'status' => 'queued']);
    }

    public function test_seite_bleibt_nach_dem_ausschalten_bis_zum_verfall(): void
    {
        $this->invitation();
        config(['registry.ident_transitions.access' => false]);
        $this->assertTrue(TransitionProposals::visible());
        $this->travel(15)->days();
        $this->assertFalse(TransitionProposals::visible());
        TransitionAccesses::prune();
        $this->assertDatabaseCount('transition_lead_invitations', 0);
    }

    // ---- Bestätigen

    private function identOn(): void
    {
        $this->switchOn();
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001']]);
        app(Settings::class)->set([RegistrySettings::PRIVACY_URL => 'https://schule.example/datenschutz']);
        IdentRoles::apply();
        $this->ident->organization = Organization::id();
        $this->ident->mfa = true;
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        $this->fresh();
    }

    private function fresh(): void
    {
        $this->assertTrue(AccessState::applyState(['organization_id' => Organization::id(), 'module' => 'registry', 'security_version' => ++$this->security,
            'configuration_version' => $this->ident->version, 'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'complete' => true, 'released' => ReleasedState::of(), 'entries' => []]));
    }

    private function grantor(): User
    {
        $this->identOn();
        $user = $this->account();
        $this->linkIdent($user);
        $this->ident->roles = ['registry' => [['role' => 'account_manager', 'scopes' => ['organization' => Organization::id()], 'inherited' => false,
            'assignment' => (string) Str::uuid7(), 'source_role' => 'org_admin']]];
        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->withSession([StepUp::SESSION => now()->getTimestamp()]);

        return $user;
    }

    /** @param array<string, mixed> $data */
    private function handOver(TransitionLeadInvitation $invitation, array $data = []): TestResponse
    {
        return $this->post(self::PAGE."/leitungen/{$invitation->id}/bestaetigen", $data + ['mark' => TransitionCodes::mark($this->scope()->reference, (string) $invitation->claim?->claim_id), 'compared' => true]);
    }

    /** @param array<string, mixed> $change */
    private function confirmed(TransitionLeadInvitation $invitation, array $change = []): string
    {
        $id = (string) Str::uuid();
        $this->assignments[] = $change + ['assignment_id' => $id, 'claim_id' => (string) $invitation->claim?->claim_id, 'function_role' => 'transition.administration_head',
            'scope' => ['sending_organization' => $this->row()->reference], 'valid_until' => '2027-06-30'];

        return $id;
    }

    private function back(): TestResponse
    {
        return $this->get(self::PAGE.'/rueckkehr?transfer_id='.self::TRANSFER);
    }

    public function test_vom_eingeloesten_code_zur_bindung(): void
    {
        $user = $this->grantor();
        $old = $this->local('p.muster@gemeinde.example');
        $other = $this->local('a.beispiel@gemeinde.example', 'Anna Beispiel');
        $invitation = $this->invitation();
        $this->get(self::PAGE)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('rounds.0.invitations.0.redeemed', true)->where('rounds.0.invitations.0.email', self::EMAIL)
            ->where('rounds.0.invitations.0.accounts', [['id' => $other->id, 'name' => 'Anna Beispiel, a.beispiel@gemeinde.example'], ['id' => $old->id, 'name' => 'Petra Muster, p.muster@gemeinde.example']])->where('rounds.0.invitations.0.same', null));
        // zuerst angeben, ob es ein bisheriges Konto gibt
        $this->handOver($invitation)->assertSessionHasErrors('replaces');
        $this->handOver($invitation, ['replaces' => (string) Str::uuid7()])->assertSessionHasErrors('replaces');
        $this->handOver($invitation, ['replaces' => $old->id])->assertRedirect('https://ident.example/uebertritt/bestaetigen?transfer='.self::TRANSFER);
        $this->assertSame([TransitionLeadInvitation::HANDED_OVER, $user->id, $old->id], [$invitation->refresh()->state, $invitation->verified_by_id, $invitation->replaces_user_id]);
        $this->assertTrue($old->refresh()->isActive());
        $this->assertSame([['claim_id' => $invitation->claim?->claim_id, 'function_role' => 'transition.administration_head', 'scope' => ['sending_organization' => $this->row()->reference],
            'sending_organization' => $this->row()->reference, 'valid_until' => '2027-05-02']], $this->requests[array_key_last($this->requests)]->data()['assignments']);

        $assignment = $this->confirmed($invitation);
        $this->back()->assertRedirect(self::PAGE)->assertSessionHas('status', 'Der Zugang ist bestätigt.');
        $binding = TransitionLeadBinding::query()->sole();
        $this->assertSame([$assignment, '2027-05-02', null], [$binding->assignment_id, $binding->ends_on->toDateString(), $binding->user_id]);
        $this->assertDatabaseCount('transition_lead_invitations', 0);
        // nie beide zugleich (Auflage 1545)
        $this->assertSame([false, IdentReturn::REPLACED, true], [$old->refresh()->isActive(), $old->lock_reason, $other->refresh()->isActive()]);
        // die Person erfährt es, und der Nachweis nennt, wer es angegeben hat
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'primary_replaced' && $mail->hasTo('p.muster@gemeinde.example') && $mail->dueOn !== null);
        Mail::assertQueued(AccountNoticeMail::class, 1);
        $locked = (array) DB::table('security_events')->where('action', 'account.disabled')->sole();
        $this->assertStringContainsString($user->id, (string) json_encode($locked));
        // verwechselt: Die Kontoverwaltung kann es wieder öffnen, solange es seine Adresse hat
        $this->assertTrue(LeadAccounts::correctable($old) && RegistryAccounts::unlockable($old));
        $log = (string) json_encode(DB::table('security_events')->where('action', 'like', 'transition_access.%')->get());
        foreach (['lead_handed_over', 'lead_started', $assignment] as $expected) {
            $this->assertStringContainsString($expected, $log);
        }
        foreach ([self::EMAIL, 'Muster', (string) $invitation->claim?->claim_id] as $never) {
            $this->assertStringNotContainsString($never, $log);
        }
        TransitionCodes::reconcile();
        $this->assertDatabaseCount('transition_lead_bindings', 1);
    }

    public function test_konto_mit_gleicher_adresse_muss_gewaehlt_sein(): void
    {
        $this->grantor();
        $same = $this->local('Leitung@gemeinde.example');
        $invitation = $this->invitation();
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $p) => $p->where('rounds.0.invitations.0.same', $same->id));
        $this->handOver($invitation, ['replaces' => 'none'])->assertSessionHasErrors('replaces');
        $this->handOver($invitation, ['replaces' => $same->id])->assertSessionHasNoErrors();
        // abgebrochen: Das bisherige Konto gilt weiter, die Angabe ist weg
        $this->back()->assertSessionHasErrors('access');
        $this->assertSame([TransitionLeadInvitation::PURSUED, null, null], [$invitation->refresh()->state, $invitation->replaces_user_id, $invitation->verified_by_id]);
        $this->assertTrue($same->refresh()->isActive());
    }

    /** Ohne Rückkehr übernimmt es der tägliche Abgleich; andere Rolle oder andere Gemeinde gilt nie. */
    public function test_uebernahme_nur_bei_genauer_uebereinstimmung(): void
    {
        $this->grantor();
        foreach ([['function_role' => 'transition.administration'], ['scope' => ['sending_organization' => (string) Str::uuid()]]] as $change) {
            $invitation = $this->invitation();
            $this->handOver($invitation)->assertSessionHasNoErrors();
            $this->confirmed($invitation, $change);
            TransitionCodes::reconcile();
            $this->assertDatabaseCount('transition_lead_bindings', 0);
            $this->assertSame(1, (int) $this->scope()->access_unknown);
            $invitation->refresh()->delete();
            $this->assignments = [];
        }
        $invitation = $this->invitation();
        $this->handOver($invitation);
        $this->confirmed($invitation);
        TransitionCodes::reconcile();
        $this->assertDatabaseCount('transition_lead_bindings', 1);
    }

    /** @return array<string, array{\Closure(self, TransitionLeadInvitation, User): mixed, 1?: array<string, mixed>}> */
    public static function obstacles(): array
    {
        return [
            'nicht verglichen' => [fn (): null => null, ['compared' => false]],
            'anderes Kennzeichen' => [fn (): null => null, ['mark' => 'AAAA-AAAA']],
            'noch nicht eingelöst' => [fn (self $t): array => $t->claims = array_map(fn (): string => 'open', $t->claims)],
            'verfällt gleich' => [fn (self $t, TransitionLeadInvitation $i): mixed => $i->forceFill(['expires_at' => now()->addMinutes(5)])->save()],
            'eigener Zugang' => [fn (self $t, TransitionLeadInvitation $i, User $u): mixed => $i->forceFill(['email' => mb_strtolower($u->email)])->save()],
            'Ident nicht erreichbar' => [fn (self $t): string => $t->answer = 'down'],
            'ausgeschaltet' => [fn (): mixed => config(['registry.ident_transitions.access' => false])],
        ];
    }

    /**
     * @param  \Closure(self, TransitionLeadInvitation, User): mixed  $prepare
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('obstacles')]
    public function test_keine_uebergabe(\Closure $prepare, array $data = []): void
    {
        $user = $this->grantor();
        $invitation = $this->invitation();
        $prepare($this, $invitation, $user);
        $this->handOver($invitation, $data)->assertSessionHasErrors();
        $this->assertSame(TransitionLeadInvitation::PURSUED, $invitation->refresh()->state);
        $this->assertSame([], array_filter($this->requests, fn ($r): bool => $r->method() === 'POST'));
    }

    // ---- Konto

    /**
     * @param  array<string, mixed>  $change
     * @return list<array<string, mixed>>
     */
    private function entries(TransitionLeadBinding $lead, array $change = []): array
    {
        $scopes = ['organization' => Organization::id(), 'transition' => $this->scope()->reference, 'sending_organization' => $this->row()->reference];

        return array_map(fn (string $role): array => $change + ['role' => $role, 'scopes' => $scopes, 'inherited' => false, 'assignment' => $lead->assignment_id,
            'source_role' => 'transition.administration_head', 'valid_until' => '2027-06-30T22:00:00Z'], ['primary_office', 'primary_staff_manager', 'primary_proposer']);
    }

    /** @param list<array<string, mixed>> $entries */
    private function comes(array $entries, string $email = self::EMAIL): TestResponse
    {
        $this->ident->authTime = null;
        $this->ident->extraClaims = ['email' => $email, 'email_verified' => true, 'name' => 'Lea Leitung'];
        $this->ident->roles = ['registry' => $entries];

        return $this->viaIdent();
    }

    private function confirmNotice(): void
    {
        $response = $this->post(route('eduksx.federation.account.confirm'));
        $this->get($this->ident->authorize((string) $response->headers->get('Location')));
    }

    private function signOut(): void
    {
        Auth::guard('web')->logout();
        $this->flushSession();
        Auth::forgetGuards();
    }

    public function test_erste_anmeldung_macht_das_konto_der_gemeinde(): void
    {
        $this->identOn();
        $old = $this->local(self::EMAIL);
        $old->forceFill(['disabled_at' => now(), 'lock_reason' => IdentReturn::REPLACED])->save();
        $lead = $this->lead();
        $this->comes($this->entries($lead))->assertRedirect(route('eduksx.federation.account'));
        $this->get(route('eduksx.federation.account'))->assertOk()->assertSee('Kinder, Klassen und Klassenlehrpersonen Ihrer Schulgemeinde');
        $this->assertSame(1, User::query()->whereRaw('lower(email) = ?', [self::EMAIL])->count());
        $this->confirmNotice();
        $user = User::query()->where('email', self::EMAIL)->sole();
        $this->assertNotSame($old->id, $user->id);
        $this->assertStringEndsWith('@konto.invalid', $old->refresh()->email);
        $this->get(route('login.target'))->assertRedirect(route('login.target'));
        $user->refresh();
        $this->assertSame([User::PRIMARY_OFFICE, $this->municipality->id, true, $user->id], [$user->role, $user->sending_municipality_id, $user->isIdentOnly(), $lead->refresh()->user_id]);
        $this->get(route('login.target'))->assertRedirect(route('primar.index'));
        $this->get(route('primar.index'))->assertOk();
        // nie Personen der Gemeinde verwalten (1544)
        $this->get('/primar/gemeinde')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('auth.can', fn (mixed $can): bool => ! collect($can)->get('primary_staff.manage')));
        $log = DB::table('security_events')->where('action', 'transition_access.lead_linked')->sole();
        $this->assertStringNotContainsString('Leitung', (string) json_encode($log));
        $sections = collect(AccountDisclosure::of($user))->firstWhere('key', 'transition_access');
        $this->assertStringContainsString($lead->assignment_id, (string) json_encode($sections));

        // die Verknüpfung bleibt: Auch die zweite Anmeldung geht
        $this->signOut();
        $this->comes($this->entries($lead))->assertRedirect(route('login.target'));
        $this->get(route('login.target'))->assertRedirect(route('primar.index'));
        $this->get(route('primar.index'))->assertOk();

        // nach dem Zurückspielen gesperrt und nach dem Ende: sofort nichts mehr, auch nicht die Liste der Gemeinde, obwohl das Token noch gilt
        $lead->forceFill(['held_at' => now()])->save();
        RoleModel::forgetView($user);
        $this->get(route('primar.index'))->assertRedirect(route('ident.required'));
        $lead->forceFill(['held_at' => null])->save();
        RoleModel::forgetView($user);
        $this->get(route('primar.index'))->assertOk();
        $lead->delete();
        RoleModel::forgetView($user);
        $this->get(route('primar.index'))->assertRedirect(route('ident.required'));
        // auch nach dem Ausschalten lebt nichts auf
        config(['registry.ident_transitions.access' => false]);
        RoleModel::forgetView($user);
        $this->get(route('primar.index'))->assertRedirect(route('ident.required'));
        $this->assertNull(TransitionAccesses::lead($user, $this->round->id, $this->municipality->id));
    }

    /** Wer schon ein verknüpftes Konto der Gemeinde hat, behält es; es bekommt nur die Bindung. */
    public function test_verknuepftes_konto_bleibt(): void
    {
        $this->identOn();
        $user = $this->local('frueher@gemeinde.example');
        $this->linkIdent($user);
        $lead = $this->lead();
        $count = User::query()->count();
        $this->comes($this->entries($lead))->assertRedirect(route('login.target'));
        $this->get(route('login.target'))->assertRedirect(route('primar.index'));
        $this->assertSame([$user->id, $count], [$lead->refresh()->user_id, User::query()->count()]);
        $this->assertNotNull($user->refresh()->transition_linked_on);
        // erscheint auch nicht als bisheriges Konto mit eigenem Passwort
        $this->assertSame([], LeadAccounts::candidates($this->municipality->id)->all());
    }

    public function test_verknuepftes_konto_einer_anderen_gemeinde_erhaelt_nichts(): void
    {
        $this->identOn();
        $this->linkIdent($this->local('fremd@gemeinde.example', municipality: SendingMunicipality::factory()->create()));
        $lead = $this->lead();
        $this->comes($this->entries($lead));
        $this->get(route('login.target'));
        $this->assertNull($lead->refresh()->user_id);
    }

    /** @return array<string, array{\Closure(self, TransitionLeadBinding): array<string, mixed>}> */
    public static function foreignTokens(): array
    {
        return [
            'andere Zuweisung' => [fn (): array => ['assignment' => (string) Str::uuid7()]],
            'andere Gemeinde' => [fn (self $t): array => ['scopes' => ['organization' => Organization::id(), 'transition' => $t->scope()->reference, 'sending_organization' => (string) Str::uuid()]]],
            'anderer Übertritt' => [fn (self $t): array => ['scopes' => ['organization' => Organization::id(), 'transition' => (string) Str::uuid(), 'sending_organization' => $t->row()->reference]]],
            'über das Ende hinaus' => [fn (): array => ['valid_until' => '2027-12-31T23:00:00Z']],
        ];
    }

    /** @param \Closure(self, TransitionLeadBinding): array<string, mixed> $change */
    #[DataProvider('foreignTokens')]
    public function test_unpassendes_token_hinterlaesst_kein_konto(\Closure $change): void
    {
        $this->identOn();
        $lead = $this->lead();
        $this->comes($this->entries($lead, $change($this, $lead)))->assertRedirect(route('eduksx.federation.account'));
        $this->confirmNotice();
        $this->get(route('login.target'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame([0, null], [User::query()->where('email', self::EMAIL)->count(), $lead->refresh()->user_id]);
    }

    public function test_ohne_wartende_bindung_oder_mit_rolle_der_schule_kein_konto(): void
    {
        $this->identOn();
        $lead = $this->lead();
        $reader = ['role' => 'reader', 'scopes' => ['organization' => Organization::id()], 'inherited' => false, 'assignment' => (string) Str::uuid7(), 'source_role' => 'administration.pupils'];
        $this->comes([...$this->entries($lead), $reader])->assertRedirect(route('eduksx.federation.link'));
        $this->signOut();
        $lead->forceFill(['held_at' => now()])->save();
        $this->comes($this->entries($lead))->assertRedirect(route('eduksx.federation.link'));
    }

    /** Ein Konto hat genau eine Funktion im Übertritt: Mit Zugang zu einer Klasse bleibt es das der Lehrperson. */
    public function test_konto_der_lehrperson(): void
    {
        $this->identOn();
        $user = User::factory()->make(['email' => self::EMAIL]);
        $user->forceFill(['role' => User::TRANSITION_TEACHER, 'ident_only_at' => now(), 'two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        User::query()->whereKey($user->id)->toBase()->update(['transition_linked_on' => '2027-01-20']);
        $this->linkIdent($user);
        $binding = $this->binding();
        $binding->forceFill(['user_id' => $user->id])->save();
        $lead = $this->lead();
        $this->comes($this->entries($lead));
        $this->get(route('login.target'));
        $this->assertSame([User::TRANSITION_TEACHER, null], [$user->refresh()->role, $lead->refresh()->user_id]);
        // ohne Klasse wird es bei der nächsten Anmeldung zum Konto der Gemeinde
        TransitionAssignmentBinding::query()->delete();
        $this->signOut();
        $this->comes($this->entries($lead));
        $this->get(route('login.target'));
        $this->assertSame([User::PRIMARY_OFFICE, $user->id], [$user->refresh()->role, $lead->refresh()->user_id]);
    }

    /** 30 Tage nach der letzten Anmeldung und nur ohne Zugang; Konten mit eigenem Passwort nie (UT12). */
    public function test_loeschen_nach_dem_ende(): void
    {
        $this->identOn();
        $lead = $this->lead();
        $local = $this->local('p.muster@gemeinde.example');
        $local->forceFill(['last_login_on' => today()])->save();
        $this->comes($this->entries($lead));
        $this->confirmNotice();
        $this->get(route('login.target'));
        $this->signOut();
        $this->travel(TeacherAccounts::DAYS + 1)->days();
        $this->assertSame(0, LeadAccounts::prune());
        $lead->refresh()->delete();
        $this->travel(-2)->days();
        $this->assertSame(0, LeadAccounts::prune());
        $this->travel(2)->days();
        $this->assertSame(1, LeadAccounts::prune());
        $this->assertNotNull($local->fresh());
    }

    /** Das ersetzte Konto: gleiche Adresse gibt sie frei und bleibt zu, gelöscht 30 Tage nach der Sperre, auch wenn Ident die Schule führt. */
    public function test_ersetztes_konto_wird_geloescht(): void
    {
        $this->grantor();
        $same = $this->local(self::EMAIL);
        $same->forceFill(['disabled_at' => now()->subYear(), 'primary_access_paused_at' => now()->subYear()])->save();
        $invitation = $this->invitation();
        $this->handOver($invitation, ['replaces' => $same->id])->assertSessionHasNoErrors();
        $this->confirmed($invitation);
        $this->back()->assertSessionHas('status');
        $same->refresh();
        $this->assertStringEndsWith('@konto.invalid', $same->email);
        $this->assertSame([IdentReturn::REPLACED, false, null], [$same->lock_reason, LeadAccounts::correctable($same), $same->primary_access_paused_at]);
        Mail::assertNotQueued(AccountNoticeMail::class);
        $this->travel(TeacherAccounts::DAYS)->days();
        $this->assertSame(0, LeadAccounts::prune());
        $this->travel(1)->days();
        $this->assertSame(1, LeadAccounts::prune());
        $this->assertNull($same->fresh());
    }

    /** Verwechselt: Entsperren von Hand ohne Frist für eine Anmeldung über Ident; ein ausgesetzter Zugang bleibt ausgesetzt. */
    public function test_verwechseltes_konto(): void
    {
        $this->grantor();
        $wrong = $this->local('p.muster@gemeinde.example');
        $paused = $this->local('schulverwaltung@gemeinde.example');
        $paused->forceFill(['disabled_at' => now()->subMonth(), 'primary_access_paused_at' => now()->subMonth()])->save();
        foreach ([$wrong, $paused] as $named) {
            $invitation = $this->invitation(change: ['email' => 'leitung'.substr($named->id, -4).'@gemeinde.example']);
            $this->handOver($invitation, ['replaces' => $named->id])->assertSessionHasNoErrors();
            $this->confirmed($invitation);
            $this->back()->assertSessionHas('status');
            Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail): bool => $mail->kind === 'primary_replaced' && $mail->hasTo($named->email));
        }
        $this->assertNotNull($paused->refresh()->primary_access_paused_at);
        $this->assertFalse(RegistryAccounts::unlockable($paused));
        $this->assertTrue(RegistryAccounts::unlockable($wrong->refresh()));
        app(RegistryAccounts::class)->unlock($wrong->id);
        $wrong->refresh();
        $this->assertSame([true, null, null, null], [$wrong->isActive(), $wrong->lock_reason, $wrong->ident_login_due_on, $wrong->ident_reopened_count]);
        $this->travel(TeacherAccounts::DAYS + 1)->days();
        $this->assertSame(1, LeadAccounts::prune());
        $this->assertSame([true, false], [$wrong->fresh() !== null, $paused->fresh() !== null]);
    }

    /** Löschung in EduKSX-Ident gilt für das Konto der Leitung sofort, für andere Konten der Gemeinde entscheidet die Schule. */
    public function test_loeschung_in_ident(): void
    {
        $this->identOn();
        $local = $this->local('p.muster@gemeinde.example');
        $this->comes($this->entries($this->lead()));
        $this->confirmNotice();
        $this->get(route('login.target'));
        $user = User::query()->where('email', self::EMAIL)->sole();
        app(IdentAccounts::class)->delete($user->id);
        $this->assertNull($user->fresh());
        try {
            app(IdentAccounts::class)->delete($local->id);
        } catch (Throwable) {
            // zurückgehalten
        }
        $this->assertNotNull($local->fresh());
    }

    public function test_migration_hin_und_zurueck(): void
    {
        $path = 'database/migrations/2026_12_28_090400_add_replaced_account_to_lead_invitations.php';
        $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('transition_lead_invitations', 'replaces_user_id'));
        $this->artisan('migrate', ['--path' => $path])->assertSuccessful();
        $user = $this->local('neu@gemeinde.example');
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null, 'ident_only_at' => now()])->saveQuietly();
        $this->expectException(RuntimeException::class);
        (require base_path($path))->down();
    }

    /** Auflage 1542: Die eingeladene Person sieht Einladung und Adresse in ihrer Auskunft. */
    public function test_auskunft_nennt_die_einladung(): void
    {
        $user = $this->local(self::EMAIL);
        $this->invitation();
        $section = (string) json_encode(collect(AccountDisclosure::of($user))->firstWhere('key', 'transition_access'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString(self::EMAIL, $section);
        $this->assertStringContainsString($this->municipality->name, $section);
        // als bisheriges Konto genannt: ohne die Adresse, sie könnte einer anderen Person gehören
        $named = $this->local('genannt@gemeinde.example');
        TransitionLeadInvitation::query()->sole()->forceFill(['state' => TransitionLeadInvitation::HANDED_OVER, 'handover_nonce' => (string) Str::uuid(), 'handover_ends_at' => now()->addMinutes(10), 'replaces_user_id' => $named->id])->save();
        $section = (string) json_encode(collect(AccountDisclosure::of($named))->firstWhere('key', 'transition_access'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('als bisheriges Konto', $section);
        $this->assertStringNotContainsString(self::EMAIL, $section);
        $this->assertNull(collect(AccountDisclosure::of($this->local('andere@gemeinde.example')))->firstWhere('key', 'transition_access'));
    }
}
