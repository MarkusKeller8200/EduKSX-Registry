<?php

namespace Tests\Feature;

use App\Access\Ident\IdentRoles;
use App\Models\AccessLink;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Access\TransitionAccesses;
use App\Transition\Access\TransitionCodes;
use App\Transition\Access\TransitionProposals;
use App\Transition\TransitionScopes;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Testing\ReleasedState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IdentTransitionFake;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;
use Tests\WithIdent;

/**
 * «Zugänge im Übertritt» der Rechteverwaltung (#510 Paket 6f): übergeben, Rückkehr, übernehmen, beenden, nach einer Sicherung freigeben. Die
 * Rolle aus EduKSX-Ident selbst prüft IdentRolesTest.
 */
final class TransitionHandoversTest extends TestCase
{
    use IdentTransitionFake, RefreshDatabase, RoleModelFixtures, TransitionFixtures, WithIdent {
        WithIdent::setUp as private setUpIdent;
        WithIdent::setUp insteadof IdentTransitionFake;
    }

    private int $security = 0;

    private const PAGE = '/verwaltung/uebertritt-zugaenge';

    private const TRANSFER = '7c6b5a49-3827-4615-a504-f3e2d1c0b9a8';

    private ?User $grantor = null;

    protected function setUp(): void
    {
        $this->setUpIdent();
        $this->fakeTransitions();
    }

    /** Über EduKSX-Ident angemeldet, mit der Rechteverwaltung aus dem Token; erneut aufgerufen meldet sie dieselbe Person neu an. */
    private function grantor(): User
    {
        if ($this->grantor === null) {
            $this->switchOn();
            config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001']]);
            IdentRoles::apply();
            $this->ident->organization = Organization::id();
            $this->ident->mfa = true;
            IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
            $this->grantor = $this->account();
            $this->linkIdent($this->grantor);
        }
        $this->assertTrue(AccessState::applyState(['organization_id' => Organization::id(), 'module' => 'registry', 'security_version' => ++$this->security,
            'configuration_version' => $this->ident->version, 'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'complete' => true, 'released' => ReleasedState::of(), 'entries' => []]));
        $this->ident->authTime = null;
        $this->ident->roles = ['registry' => [['role' => 'account_manager', 'scopes' => ['organization' => Organization::id()], 'inherited' => false,
            'assignment' => (string) Str::uuid7(), 'source_role' => 'org_admin']]];
        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->withSession([StepUp::SESSION => now()->getTimestamp()]);

        return $this->grantor;
    }

    /** Weiterverfolgter Vorschlag, dessen Code eingelöst ist */
    private function proposal(string $state = 'redeemed'): TransitionAssignmentProposal
    {
        $claim = $this->claim();
        $this->claims[$claim->claim_id] = $state;
        $proposal = new TransitionAssignmentProposal;
        $proposal->forceFill($this->teacherKeys() + ['transition_lead_binding_id' => $this->lead()->id, 'state' => TransitionAssignmentProposal::PURSUED,
            'transition_claim_id' => $claim->id, 'codes_sent' => 1, 'mail_sent_at' => now(), 'expires_at' => now()->addDays(14)])->save();

        return $proposal;
    }

    private function mark(TransitionAssignmentProposal $proposal): string
    {
        return TransitionCodes::mark($this->scope()->reference, (string) $proposal->claim?->claim_id);
    }

    /** @param  array<string, mixed>  $data */
    private function handOver(TransitionAssignmentProposal $proposal, array $data = []): TestResponse
    {
        return $this->post(self::PAGE."/vorschlaege/{$proposal->id}/bestaetigen", $data + ['mark' => $this->mark($proposal), 'compared' => true]);
    }

    /** Die handelnde Person bestätigt in Ident. */
    private function confirmed(TransitionAssignmentProposal $proposal, string $until = '2027-06-30', ?string $class = null): string
    {
        $id = (string) Str::uuid();
        $this->assignments[] = ['assignment_id' => $id, 'claim_id' => (string) $proposal->claim?->claim_id, 'function_role' => 'transition.teacher',
            'scope' => ['transition_class' => $class ?? TransitionScopeClass::query()->findOrFail($proposal->transition_scope_class_id)->reference], 'valid_until' => $until];

        return $id;
    }

    private function back(string $transfer = self::TRANSFER): TestResponse
    {
        return $this->get(self::PAGE.'/rueckkehr?transfer_id='.$transfer);
    }

    public function test_vom_eingeloesten_code_zum_zugang(): void
    {
        $user = $this->grantor();
        $proposal = $this->proposal();
        $this->get(self::PAGE)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/uebertritt-zugaenge')->where('via_ident', true)
            ->where('rounds.0.proposals.0.teacher', 'Klara Lehrperson')->where('rounds.0.proposals.0.redeemed', true)->where('rounds.0.proposals.0.mark', $this->mark($proposal))
            ->where('rounds.0.accesses.0.what', 'Leitung der Schulverwaltung')->missing('rounds.0.proposals.0.email'));

        $this->handOver($proposal)->assertRedirect('https://ident.example/uebertritt/bestaetigen?transfer='.self::TRANSFER);
        $proposal->refresh();
        $this->assertSame([TransitionAssignmentProposal::HANDED_OVER, $user->id], [$proposal->state, $proposal->verified_by_id]);
        $sent = $this->requests[array_key_last($this->requests)]->data();
        $municipality = TransitionScopeMunicipality::query()->where('sending_municipality_id', $this->class->sending_municipality_id)->sole();
        $this->assertSame([['claim_id' => $proposal->claim?->claim_id, 'function_role' => 'transition.teacher',
            'scope' => ['transition_class' => TransitionScopeClass::query()->findOrFail($proposal->transition_scope_class_id)->reference],
            'sending_organization' => $municipality->reference, 'valid_until' => '2027-05-02']], $sent['assignments']);

        $assignment = $this->confirmed($proposal);
        $this->back()->assertRedirect(self::PAGE)->assertSessionHasNoErrors()->assertSessionHas('status', 'Der Zugang ist bestätigt.')->assertSessionMissing('transition_handover');
        $binding = TransitionAssignmentBinding::query()->sole();
        $this->assertSame([$assignment, '2027-05-02', null], [$binding->assignment_id, $binding->ends_on->toDateString(), $binding->user_id]);
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
        $this->assertSame(0, (int) $this->scope()->access_unknown);
        // nur IDs im Protokoll, nie das Kennzeichen oder die Kennung des Codes (1541)
        $log = (string) json_encode(DB::table('security_events')->where('action', 'like', 'transition_access.%')->get());
        foreach (['teacher_handed_over', 'teacher_started', 'accesses_read', $user->id, $assignment] as $expected) {
            $this->assertStringContainsString($expected, $log);
        }
        foreach ([$this->mark($proposal), (string) $proposal->claim?->claim_id, 'Lehrperson', self::TRANSFER] as $never) {
            $this->assertStringNotContainsString($never, $log);
        }
        // der verbrauchte Code verschwindet, der Zugang bleibt
        TransitionCodes::cleanUp();
        $this->assertDatabaseCount('transition_claims', 0);
        TransitionCodes::reconcile();
        $this->assertDatabaseCount('transition_assignment_bindings', 1);
    }

    /** #1045: Mit der Organisation der Gemeinde gilt das Ende des Übertritts, und Ident erhält die Kennung (UT17). */
    public function test_mit_organisation_ohne_kurze_frist(): void
    {
        $this->grantor();
        $this->class->school->municipality->forceFill(['ident_organization_id' => '3f2b8c1a-5d4e-4f60-8a7b-9c0d1e2f3a4b'])->save();
        $proposal = $this->proposal();
        $this->handOver($proposal)->assertSessionHasNoErrors();
        $entry = $this->requests[array_key_last($this->requests)]->data()['assignments'][0];
        $this->assertSame(['3f2b8c1a-5d4e-4f60-8a7b-9c0d1e2f3a4b', '2027-07-31'], [$entry['anchor_organization_id'], $entry['valid_until']]);
        // danach geändert: gilt nur für neue
        $this->class->school->municipality->forceFill(['ident_organization_id' => null])->save();
        $this->confirmed($proposal);
        $this->back()->assertSessionHas('status', 'Der Zugang ist bestätigt.');
        $binding = TransitionAssignmentBinding::query()->sole();
        $this->assertSame([true, '2027-06-30'], [$binding->anchored, $binding->ends_on->toDateString()]);
    }

    public function test_nur_ueber_ident_und_nur_mit_recht(): void
    {
        $proposal = $this->proposal();
        $this->signIn('secretariat');
        $this->get(self::PAGE)->assertForbidden();
        $this->handOver($proposal)->assertForbidden();
        $this->back()->assertForbidden();

        $this->signIn('admin');
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('via_ident', false));
        $this->handOver($proposal)->assertSessionHasErrors('access');
        $this->assertSame(TransitionAssignmentProposal::PURSUED, $proposal->refresh()->state);
        $this->post(self::PAGE.'/'.TransitionLeadBinding::query()->sole()->id.'/freigeben')->assertSessionHasErrors('access');
    }

    public function test_offener_code_ohne_kennzeichen(): void
    {
        $this->grantor();
        $proposal = $this->proposal('open');
        $shows = fn (?bool $redeemed) => $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rounds.0.proposals.0.redeemed', $redeemed)->where('rounds.0.proposals.0.mark', null));
        $shows(false);
        $this->handOver($proposal)->assertSessionHasErrors('access');
        // fehlt die Kennung bei Ident, gilt sie als offen
        $kept = $this->claims;
        $this->claims = [];
        $shows(false);
        $this->claims = $kept;
        $this->answer = 'down';
        $shows(null);
    }

    /** @return array<string, array{\Closure(self, TransitionAssignmentProposal, User): mixed, 2?: array<string, mixed>}> */
    public static function obstacles(): array
    {
        return [
            'nicht verglichen' => [fn (): null => null, ['compared' => false]],
            'anderes Kennzeichen' => [fn (): null => null, ['mark' => 'AAAA-AAAA']],
            'Ident nicht erreichbar' => [fn (self $t): string => $t->answer = 'down'],
            'Stand nicht bestätigt' => [fn (self $t): mixed => $t->scope()->forceFill(['confirmed_sequence' => null, 'confirmed_at' => null])->save()],
            'Leitung bei Ident beendet' => [function (self $t): void {
                TransitionLeadBinding::query()->update(['created_at' => now()->subMinute()]);
                $t->assignments = [];
            }],
            'Leitung gesperrt' => [fn (self $t): mixed => TransitionLeadBinding::query()->update(['held_at' => now()])],
            'verfällt gleich' => [fn (self $t, TransitionAssignmentProposal $p): mixed => $p->forceFill(['expires_at' => now()->addMinutes(5)])->save()],
            'gültiger Link' => [fn (self $t, TransitionAssignmentProposal $p): mixed => $t->link($p)],
            'eigener Zugang' => [fn (self $t, TransitionAssignmentProposal $p, User $u): mixed => $p->teacher->forceFill(['email_normalized' => $u->email])->saveQuietly()],
            'gesperrt nach Sicherung' => [fn (self $t): mixed => $t->round->forceFill(['restored_at' => now()])->saveQuietly()],
            'ausgeschaltet' => [fn (): mixed => config(['registry.ident_transitions.access' => false])],
        ];
    }

    private function link(TransitionAssignmentProposal $proposal): AccessLink
    {
        return AccessLink::query()->create(['transition_class_id' => $proposal->transition_class_id, 'transition_teacher_id' => $proposal->transition_teacher_id,
            'token_hash' => str_repeat('b', 64), 'expires_at' => now()->addMonth()]);
    }

    /**
     * @param  \Closure(self, TransitionAssignmentProposal, User): mixed  $prepare
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('obstacles')]
    public function test_keine_uebergabe(\Closure $prepare, array $data = []): void
    {
        $user = $this->grantor();
        $proposal = $this->proposal();
        $prepare($this, $proposal, $user);
        $this->handOver($proposal, $data)->assertSessionHasErrors();
        $this->assertNotSame(TransitionAssignmentProposal::HANDED_OVER, $proposal->fresh()?->state);
        $this->assertSame([], array_filter($this->requests, fn ($r): bool => $r->method() === 'POST'));
        $this->assertNull(session('transition_handover'));
    }

    /** Antwort verloren oder Adresse fremd: zurück zu «weiterverfolgt», der Vergleich ist neu zu machen. */
    public function test_abgewiesene_uebergabe(): void
    {
        $this->grantor();
        $proposal = $this->proposal();
        $this->onTransfer = function (): void {
            $this->answer = 'lost';
        };
        $this->handOver($proposal)->assertSessionHasErrors('access');
        $proposal->refresh();
        $this->assertSame([TransitionAssignmentProposal::PURSUED, null, null], [$proposal->state, $proposal->handover_nonce, $proposal->verified_by_id]);
        // zweites Mal gelingt es, mit neuem Einmalwert
        $this->answer = $this->onTransfer = null;
        $this->handOver($proposal)->assertRedirectContains(self::TRANSFER);
        $nonces = array_map(fn ($r): string => $r->data()['nonce'], array_values(array_filter($this->requests, fn ($r): bool => $r->method() === 'POST')));
        $this->assertCount(2, array_unique($nonces));
    }

    public function test_zurueckgezogen_waehrend_der_uebergabe(): void
    {
        $this->grantor();
        $proposal = $this->proposal();
        $this->onTransfer = fn () => TransitionProposals::withdraw($proposal);
        $this->handOver($proposal)->assertSessionHasErrors('access');
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
        $this->assertNull(session('transition_handover'));
        // eine trotzdem bestätigte Zuweisung gibt hier nie Zugang
        $this->confirmed($proposal);
        TransitionCodes::reconcile();
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
        $this->assertSame(1, (int) $this->scope()->access_unknown);
    }

    /** Fremde, alte oder fehlende Kennung: nichts angenommen; das Ergebnis liest die Registry selbst (UT16). */
    public function test_rueckkehr_nur_mit_eigener_kennung(): void
    {
        $this->grantor();
        $proposal = $this->proposal();
        $this->handOver($proposal)->assertRedirectContains(self::TRANSFER);
        $this->back((string) Str::uuid())->assertSessionHasErrors('access');
        $this->get(self::PAGE.'/rueckkehr')->assertSessionHasErrors('access');
        $this->get(self::PAGE.'/rueckkehr?transfer_id[]=x')->assertSessionHasErrors('access');
        $this->assertSame(TransitionAssignmentProposal::HANDED_OVER, $proposal->refresh()->state);
        $this->withSession(['transition_handover' => ['until' => now()->subSecond()->getTimestamp()] + (array) session('transition_handover')]);
        $this->back()->assertSessionHasErrors('access')->assertSessionMissing('transition_handover');
        $this->back()->assertSessionHasErrors('access');
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
    }

    /** Abgebrochen in Ident: kein Zugang, erneut möglich. */
    public function test_rueckkehr_ohne_bestaetigung(): void
    {
        $this->grantor();
        $proposal = $this->proposal();
        $this->handOver($proposal);
        $this->back()->assertSessionHasErrors('access');
        $this->assertSame([TransitionAssignmentProposal::PURSUED, null], [$proposal->refresh()->state, $proposal->verified_by_id]);
        $this->handOver($proposal)->assertRedirectContains(self::TRANSFER);
        // Ident nicht erreichbar: Der Stand bleibt offen und kommt beim nächsten Öffnen
        $this->answer = 'down';
        $this->back()->assertSessionHasErrors('access');
        $this->assertSame(TransitionAssignmentProposal::HANDED_OVER, $proposal->refresh()->state);
        $this->answer = null;
        $this->confirmed($proposal);
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('rounds.0.proposals', [])->where('rounds.0.accesses.1.what', 'Klasse '.$this->class->name));
    }

    /** Ohne Rückkehr: täglich übernommen; ohne Bestätigung nach dem Ablauf zurückgesetzt. */
    public function test_ohne_rueckkehr(): void
    {
        $this->grantor();
        $proposal = $this->proposal();
        $this->handOver($proposal);
        TransitionCodes::reconcile();
        $this->assertSame(TransitionAssignmentProposal::HANDED_OVER, $proposal->refresh()->state);
        $this->travel(12)->minutes();   // Spielraum für ungleiche Uhren
        TransitionCodes::reconcile();
        $this->assertSame(TransitionAssignmentProposal::HANDED_OVER, $proposal->refresh()->state);
        $this->travel(4)->minutes();
        TransitionCodes::reconcile();
        $this->assertSame(TransitionAssignmentProposal::PURSUED, $proposal->refresh()->state);
        $this->flushSession();
        $this->app->make('auth')->forgetGuards();
        $this->grantor();
        $this->handOver($proposal);
        $this->confirmed($proposal);
        TransitionCodes::reconcile();
        $this->assertDatabaseCount('transition_assignment_bindings', 1);
    }

    /** Eine zweite Übergabe, die Ident nicht erreicht, lässt die laufende bestehen: Bestätigt die Person jene, gilt der Zugang. */
    public function test_gescheiterte_zweite_uebergabe(): void
    {
        $this->grantor();
        $proposal = $this->proposal();
        $this->handOver($proposal);
        $first = $proposal->refresh()->only(['state', 'handover_nonce', 'handover_ends_at', 'verified_by_id']);
        $this->onTransfer = function (): void {
            $this->answer = 'lost';
        };
        $this->handOver($proposal)->assertSessionHasErrors('access');
        $this->answer = $this->onTransfer = null;
        $this->assertEquals($first, $proposal->refresh()->only(array_keys($first)));
        $this->confirmed($proposal);
        $this->back()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('transition_assignment_bindings', 1);
    }

    /** Zurückgezogen, während die Bestätigung offen ist: Der Code ist bei Ident sofort weg. */
    public function test_rueckzug_loescht_die_offene_uebergabe(): void
    {
        $this->grantor();
        $proposal = $this->proposal();
        $this->handOver($proposal);
        TransitionProposals::withdraw($proposal);
        $this->assertSame([], $this->claims);
    }

    /** Abschluss vor der Übernahme: kein Zugang, der Vorschlag ist weg. */
    public function test_abschluss_vor_der_uebernahme(): void
    {
        $this->grantor();
        $proposal = $this->proposal();
        $this->handOver($proposal);
        $this->confirmed($proposal);
        TransitionScopes::close($this->round);
        $this->back()->assertSessionHasErrors('access');
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
    }

    /** @return array<string, array{\Closure(self, TransitionAssignmentProposal): mixed, bool}> */
    public static function mismatches(): array
    {
        return [
            'andere Klasse' => [fn (self $t, TransitionAssignmentProposal $p): string => $t->confirmed($p, class: (string) Str::uuid()), true],
            'Link inzwischen gesendet' => [function (self $t, TransitionAssignmentProposal $p): void {
                $t->link($p);
                $t->confirmed($p);
            }, false],
            'gesperrt nach Sicherung' => [function (self $t, TransitionAssignmentProposal $p): void {
                $t->confirmed($p);
                $t->round->forceFill(['restored_at' => now()])->saveQuietly();
            }, true],
        ];
    }

    /** @param  \Closure(self, TransitionAssignmentProposal): mixed  $prepare */
    #[DataProvider('mismatches')]
    public function test_keine_uebernahme(\Closure $prepare, bool $kept): void
    {
        $this->grantor();
        $proposal = $this->proposal();
        $this->handOver($proposal);
        $prepare($this, $proposal);
        // sagt, dass in Ident etwas entstand, und nicht «kein Zugang»
        $this->back()->assertSessionHasErrors('access');
        $this->assertStringContainsString('In EduKSX-Ident ist ein Zugang entstanden', session('errors')->first('access'));
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
        $this->assertDatabaseCount('transition_assignment_proposals', $kept ? 1 : 0);
        $this->assertSame(1, (int) $this->scope()->access_unknown);
    }

    /** Enddatum: nie später, als die Registry es selbst zulässt. */
    public function test_enddatum_hoechstens_das_eigene(): void
    {
        $this->round->forceFill(['access_ends_on' => '2027-04-16'])->saveQuietly();
        $this->grantor();
        $proposal = $this->proposal();
        $this->handOver($proposal);
        $this->assertSame('2027-04-15', $this->requests[array_key_last($this->requests)]->data()['assignments'][0]['valid_until']);
        $this->confirmed($proposal, '2027-07-31');
        $this->back();
        $this->assertSame('2027-04-15', TransitionAssignmentBinding::query()->sole()->ends_on->toDateString());
    }

    /** In EduKSX-Ident erneuert (UT17): Das spätere Ende gilt, höchstens 90 Tage ab heute und nie nach dem Übertritt; Gesperrtes und Beendetes lebt nicht auf. */
    public function test_erneuert_in_ident(): void
    {
        $this->grantor();
        $proposal = $this->proposal();
        $mark = $this->mark($proposal);
        $this->handOver($proposal);
        $this->confirmed($proposal, '2027-05-02');
        $this->back();
        $ends = fn (): string => TransitionAssignmentBinding::query()->sole()->ends_on->toDateString();
        $this->assertSame('2027-05-02', $ends());

        // dasselbe Kennzeichen wie im Portal, ohne Angaben zur Person in der Adresse; mit Organisation keines
        $page = fn () => $this->get('/verwaltung/uebertritt-zugaenge')->assertOk();
        $page()->assertInertia(fn (AssertableInertia $p) => $p->where('rounds.0.accesses.1.mark', $mark)->where('portal_url', 'https://ident.example'));
        TransitionAssignmentBinding::query()->update(['anchored' => true]);
        $page()->assertInertia(fn (AssertableInertia $p) => $p->where('rounds.0.accesses.1.mark', null));
        TransitionAssignmentBinding::query()->update(['anchored' => false]);

        $this->travelTo('2027-04-20 09:00:00');
        TransitionAssignmentBinding::query()->update(['renewal_reminded_at' => now(), 'held_at' => now()]);
        $this->assignments[array_key_last($this->assignments)]['valid_until'] = '2027-07-20';   // mehr als 90 Tage: gilt nicht
        TransitionCodes::reconcile();
        $this->assertSame('2027-05-02', $ends());

        $this->assignments[array_key_last($this->assignments)]['valid_until'] = '2027-07-19';
        TransitionCodes::reconcile();
        $this->assertSame('2027-07-19', $ends());
        $binding = TransitionAssignmentBinding::query()->sole();
        $this->assertNull($binding->renewal_reminded_at);
        $this->assertNotNull($binding->held_at);
        $this->assertDatabaseHas('security_events', ['action' => 'transition_access.teacher_renewed']);

        // mit Organisation, nach dem Ende oder über das Ende des Übertritts hinaus nie
        $binding->forceFill(['ends_on' => '2027-05-02', 'anchored' => true])->save();
        TransitionCodes::reconcile();
        $this->assertSame('2027-05-02', $ends());
        $binding->forceFill(['ends_on' => '2027-04-19', 'anchored' => false])->save();
        TransitionCodes::reconcile();
        $this->assertSame('2027-04-19', $ends());
        $binding->forceFill(['ends_on' => '2027-05-02'])->save();
        $this->round->forceFill(['access_ends_on' => '2027-06-11'])->saveQuietly();
        TransitionCodes::reconcile();
        $this->assertSame('2027-06-10', $ends());
    }

    /** Hier sofort, bei Ident bis es gelingt; auch ohne Sitzung über Ident und nach dem Ausschalten (2123). */
    public function test_beenden(): void
    {
        $this->signIn('admin');
        $binding = $this->binding();
        $lead = $this->lead();
        config(['registry.ident_transitions.access' => false]);
        $this->assertStringContainsString('noch Zugänge: 2.', TransitionCodes::check()['text'] ?? '');
        $this->answer = 'down';
        $this->post(self::PAGE."/{$binding->id}/beenden")->assertSessionHasNoErrors();
        $this->post(self::PAGE."/{$lead->id}/beenden")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
        $this->assertDatabaseCount('transition_lead_bindings', 0);
        $this->assertDatabaseHas('security_events', ['action' => 'transition_access.teacher_ended']);
        $this->assertDatabaseHas('security_events', ['action' => 'transition_access.lead_ended']);
        $this->assertStringContainsString('zu löschen sind: 2', TransitionCodes::check()['text'] ?? '');
        TransitionCodes::cleanUp();
        $this->assertCount(2, $this->assignments);
        $this->answer = null;
        $this->travel(5)->minutes();
        TransitionCodes::cleanUp();
        $this->assertSame([], $this->assignments);
        $this->assertDatabaseCount('transition_claims', 0);
        $this->assertNull(TransitionCodes::check());
        // Seite weg, sobald nichts mehr besteht
        $this->get(self::PAGE)->assertNotFound();
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.can', fn (mixed $can): bool => collect($can)->get('transition_assignments.grant') === false));
        $this->post(self::PAGE."/{$binding->id}/beenden")->assertNotFound();
    }

    /** Nach dem Zurückspielen einer Sicherung gilt jeder Zugang erst nach einzelner Freigabe, und nur wenn Ident ihn noch führt (1516, 1539). */
    public function test_freigeben_nach_dem_zurueckspielen(): void
    {
        $user = $this->grantor();
        $binding = $this->binding();
        $lead = $this->lead();
        TransitionAccesses::hold();
        $this->round->forceFill(['restored_at' => now()])->saveQuietly();
        $release = fn (TransitionAssignmentBinding|TransitionLeadBinding $b): TestResponse => $this->post(self::PAGE."/{$b->id}/freigeben");
        $release($binding)->assertSessionHasErrors('access');
        $this->round->forceFill(['restored_at' => null])->saveQuietly();
        $this->travel(1)->minutes();

        $link = $this->link((new TransitionAssignmentProposal)->forceFill($this->teacherKeys()));
        $release($binding)->assertSessionHasErrors('access');
        $link->forceFill(['revoked_at' => now()])->save();
        $lead->forceFill(['user_id' => $user->id])->save();
        $release($lead)->assertSessionHasErrors('access');
        $lead->forceFill(['user_id' => null])->save();
        $release($lead)->assertSessionHasErrors('access');   // noch nie angemeldet: neu einladen
        $this->assertNotNull($lead->refresh()->held_at);
        // eigener Zugang, vor der ersten Anmeldung an der Adresse erkannt (2131)
        $teacher = TransitionTeacher::query()->findOrFail($binding->transition_teacher_id);
        $own = $teacher->email_normalized;
        $teacher->forceFill(['email_normalized' => TransitionTeacher::normalizeEmail((string) $user->email)])->saveQuietly();
        $release($binding)->assertSessionHasErrors('access');
        $teacher->forceFill(['email_normalized' => $own])->saveQuietly();
        $release($binding)->assertSessionHasNoErrors();
        $this->assertNull($binding->refresh()->held_at);
        $this->assertDatabaseHas('security_events', ['action' => 'transition_access.teacher_released']);
        // in Ident inzwischen beendet: endet auch hier
        $this->assignments = array_values(array_filter($this->assignments, fn (array $a): bool => $a['assignment_id'] !== $lead->assignment_id));
        $release($lead)->assertSessionHasErrors('access');
        $this->assertDatabaseCount('transition_lead_bindings', 0);
    }

    /** Kein Übertritt gemeldet: Seite leer, kein Aufruf. */
    public function test_ohne_gemeldeten_uebertritt(): void
    {
        $this->grantor();
        TransitionScope::query()->toBase()->update(['reported_at' => null]);
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('rounds', []));
        $this->assertSame([], $this->requests);
        $this->assertSame(0, TransitionClaim::query()->count());
    }
}
