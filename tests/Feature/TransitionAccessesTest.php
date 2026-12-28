<?php

namespace Tests\Feature;

use App\Models\AccessLink;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Models\User;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TransitionAccesses;
use App\Transition\RestoreHold;
use App\Transition\RoundClosing;
use App\Transition\TransitionDelivery;
use App\Transition\TransitionReporting;
use App\Transition\TransitionScopes;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Zugänge abgebender Schulgemeinden über EduKSX-Ident (#510 Paket 6b): Tabellen, Ende auf jedem Weg, nie Link und Zuweisung zugleich. */
final class TransitionAccessesTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private TransitionLeadBinding $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 10:00:00');
        Mail::fake();
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027, 'links_valid_until_on' => '2027-06-30', 'status' => 'open'])->save();
        AccessLink::query()->toBase()->delete();
        $scope = TransitionScopes::open($this->round->refresh());
        $scope->forceFill(['reported_at' => now()])->save();
        $this->lead = new TransitionLeadBinding;
        $this->lead->forceFill(['transition_scope_municipality_id' => $this->municipality()->id, 'assignment_id' => (string) Str::uuid(), 'ends_on' => '2027-06-30'])->save();
    }

    private function scope(): TransitionScope
    {
        return TransitionScope::query()->sole();
    }

    private function municipality(): TransitionScopeMunicipality
    {
        return TransitionScopeMunicipality::query()->where('sending_municipality_id', $this->class->sending_municipality_id)->sole();
    }

    private function claim(): TransitionClaim
    {
        $claim = new TransitionClaim;
        $claim->forceFill(['transition_scope_id' => $this->scope()->id, 'claim_id' => (string) Str::uuid()])->save();

        return $claim;
    }

    /** @return array<string, string> */
    private function teacherKeys(): array
    {
        return ['transition_scope_class_id' => TransitionScopeClass::query()->where('transition_class_id', $this->class->id)->sole()->id,
            'transition_class_id' => $this->class->id, 'transition_teacher_id' => $this->teacher->id];
    }

    /** @param  array<string, mixed>  $more */
    private function propose(string $state = TransitionAssignmentProposal::NEW, array $more = []): TransitionAssignmentProposal
    {
        $proposal = new TransitionAssignmentProposal;
        $proposal->forceFill($more + $this->teacherKeys() + ['transition_lead_binding_id' => $this->lead->id, 'state' => $state, 'expires_at' => now()->addDays(14)]
            + ($state === TransitionAssignmentProposal::NEW ? [] : ['transition_claim_id' => $this->claim()->id, 'codes_sent' => 1]))->save();

        return $proposal;
    }

    private function bind(): TransitionAssignmentBinding
    {
        $binding = new TransitionAssignmentBinding;
        $binding->forceFill($this->teacherKeys() + ['assignment_id' => (string) Str::uuid(), 'ends_on' => '2027-06-30'])->save();

        return $binding;
    }

    private function inviteLead(): TransitionLeadInvitation
    {
        $invitation = new TransitionLeadInvitation;
        $invitation->forceFill(['transition_scope_municipality_id' => $this->municipality()->id, 'state' => TransitionLeadInvitation::PURSUED, 'email' => 'leitung@beispielhausen.example',
            'transition_claim_id' => $this->claim()->id, 'codes_sent' => 1, 'expires_at' => now()->addDays(14)])->save();

        return $invitation;
    }

    /** @return list<array{string, string|null}> Ereignis und Ursache */
    private function log(): array
    {
        return DB::table('security_events')->where('action', 'like', 'transition_access.%')->orderBy('id')->get()
            ->map(fn (object $e): array => [Str::after($e->action, '.'), json_decode((string) $e->details, true)['cause'] ?? null])->values()->all();
    }

    private function issue(): AccessLink
    {
        return app(InvitationService::class)->issue($this->class->refresh(), $this->teacher->refresh());
    }

    public function test_link_beendet_neuen_vorschlag_und_wird_sonst_abgelehnt(): void
    {
        $this->propose();
        $this->issue();
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
        $this->assertSame([['proposal_ended', 'link_sent']], $this->log());

        AccessLink::query()->toBase()->delete();
        $this->propose(TransitionAssignmentProposal::PURSUED);
        try {
            $this->issue();
            $this->fail('Link neben einem weiterverfolgten Vorschlag.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Vorschlag zurückziehen', $e->getMessage());
        }
        TransitionAssignmentProposal::query()->delete();
        $this->bind();
        try {
            $this->issue();
            $this->fail('Link neben einem Zugang über Ident.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Zugang beenden', $e->getMessage());
        }
        $this->assertDatabaseCount('access_links', 0);
    }

    public function test_sammelversand_nennt_nur_die_zahl(): void
    {
        $this->signIn('admin');
        $this->propose();
        $pending = app(InvitationService::class)->pending($this->round->refresh());
        $reviewed = $pending['skipped']['not_reviewed'] === 0;
        $this->assertSame([], $pending['send']);
        $this->assertSame($reviewed ? 1 : 0, $pending['skipped']['via_ident']);
        $this->assertSame([], array_filter($pending['excluded'], fn (array $e): bool => $e['teacher'] !== null));
    }

    public function test_neue_adresse_beendet_vorschlag_und_sendet_bei_bindung_keinen_link(): void
    {
        $link = $this->issue();
        $this->propose(TransitionAssignmentProposal::PURSUED);
        $sent = app(InvitationService::class)->changeEmail($this->teacher->refresh(), 'neu@beispielhausen.example');
        $this->assertSame(1, $sent, 'der Vorschlag ist beendet, der neue Link geht hinaus');
        $this->assertNotNull($link->refresh()->revoked_at);
        $this->assertSame([['proposal_ended', 'email_changed']], $this->log());
        $this->assertDatabaseCount('transition_claims', 1);   // der Code ist bei Ident noch zu löschen

        $this->bind();
        $this->assertSame(0, app(InvitationService::class)->changeEmail($this->teacher->refresh(), 'neuer@beispielhausen.example'));
        $this->assertDatabaseCount('transition_assignment_bindings', 1);
        $this->assertSame(0, AccessLink::query()->whereNull('revoked_at')->count());
    }

    /** @return array<string, array{Closure(self): mixed, string, bool}> Auslöser, Ursache, endet auch die Leitung */
    public static function endings(): array
    {
        return [
            'Abschluss' => [fn (self $t) => app(RoundClosing::class)->close($t->round->refresh()), 'closed', true],
            'Abschluss durch Ident' => [fn (self $t) => TransitionScopes::closeScope($t->scope()), 'closed', true],
            'Lehrperson gelöst' => [fn (self $t) => TransitionClassTeacher::query()->where('transition_class_id', $t->class->id)->where('transition_teacher_id', $t->teacher->id)->sole()->delete(), 'detached', false],
            'letzte Klasse der Gemeinde gelöscht' => [fn (self $t) => $t->class->refresh()->delete(), 'removed', true],
        ];
    }

    /** @param  Closure(self): mixed  $trigger */
    #[DataProvider('endings')]
    public function test_ende_loescht_und_protokolliert(Closure $trigger, string $cause, bool $lead): void
    {
        $this->propose(TransitionAssignmentProposal::PURSUED);
        $this->bind();
        $this->inviteLead();
        $trigger($this);
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
        $this->assertDatabaseCount('transition_lead_bindings', $lead ? 0 : 1);
        $this->assertDatabaseCount('transition_lead_invitations', $lead ? 0 : 1);
        $this->assertDatabaseCount('transition_claims', 2);
        $this->assertEqualsCanonicalizing([['proposal_ended', $cause], ['teacher_ended', $cause], ...($lead ? [['invitation_ended', $cause], ['lead_ended', $cause]] : [])], $this->log());
        $this->assertStringNotContainsString('example', (string) DB::table('security_events')->where('action', 'like', 'transition_access.%')->pluck('details')->implode(' '));
        $this->assertSame(0, DB::table('data_changes')->where('subject_type', 'like', 'transition_%binding%')->orWhere('subject_type', 'like', '%proposal%')->count());
    }

    public function test_ende_der_leitung_loescht_nur_ihre_vorschlaege(): void
    {
        $this->propose();
        $this->bind();
        TransitionAccesses::endLead($this->lead, TransitionAccesses::REMOVED);
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
        $this->assertDatabaseCount('transition_assignment_bindings', 1);
        $this->assertSame([['proposal_ended', 'removed'], ['lead_ended', 'removed']], $this->log());
    }

    public function test_verfall_und_sicherung(): void
    {
        $this->propose();
        $this->inviteLead();
        $this->travel(13)->days();
        $this->assertSame(0, TransitionAccesses::prune());
        $this->travel(1)->days();
        $this->artisan('registry:uebertritte-aufraeumen')->expectsOutputToContain('Verfallene Einladungen, Vorschläge und abgelaufene Zugänge beendet: 2.')->assertSuccessful();

        $this->propose();
        $this->inviteLead();
        $this->bind();
        RestoreHold::hold(now()->subDay());
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
        $this->assertDatabaseCount('transition_lead_invitations', 0);
        $this->assertNotNull(TransitionAssignmentBinding::query()->sole()->held_at);
        $this->assertNotNull($this->lead->refresh()->held_at);
        RestoreHold::confirm($this->round->refresh());
        $this->assertNotNull(TransitionAssignmentBinding::query()->sole()->held_at, 'jede Bindung wird einzeln bestätigt');
    }

    public function test_bestaetigter_abschluss_loescht_die_codes(): void
    {
        $this->claim();
        app(RoundClosing::class)->close($this->round->refresh());
        $this->assertDatabaseCount('transition_claims', 1);
        TransitionReporting::confirm($this->scope(), $this->scope()->sequence);
        $this->assertDatabaseCount('transition_claims', 0);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalid(): array
    {
        return [
            'neu mit versendetem Code' => [['state' => 'new', 'codes_sent' => 1]],
            'vierter Code' => [['state' => 'pursued', 'codes_sent' => 4]],
            'übergeben ohne Einmalwert' => [['state' => 'handed_over']],
            'Einmalwert ohne Übergabe' => [['state' => 'pursued', 'handover_nonce' => '0b9f0a52-3f5e-4b39-9f0e-0d6f1c1f7a11', 'handover_ends_at' => '2027-02-01 10:10:00']],
            'unbekannter Zustand' => [['state' => 'accepted']],
        ];
    }

    /** @param  array<string, mixed>  $values */
    #[DataProvider('invalid')]
    public function test_datenbank_weist_widersprueche_ab(array $values): void
    {
        $this->expectException(QueryException::class);
        $this->propose('new', $values);
    }

    public function test_je_klasse_und_lehrperson_nur_ein_vorschlag(): void
    {
        $this->propose();
        $this->expectException(QueryException::class);
        $this->propose();
    }

    public function test_adresse_bleibt_gespeichert_wenn_die_einschulung_gerade_abgeschlossen_wird(): void
    {
        $link = $this->issue();
        $teacher = $this->teacher->refresh()->load('round');
        app(RoundClosing::class)->close(TransitionRound::query()->findOrFail($this->round->id));
        $this->assertSame(0, app(InvitationService::class)->changeEmail($teacher, 'neu@beispielhausen.example'));
        $this->assertSame('neu@beispielhausen.example', $teacher->refresh()->email);
        $this->assertNotNull($link->refresh()->revoked_at);
    }

    public function test_zugang_endet_nach_dem_enddatum_auch_bei_offener_einschulung(): void
    {
        $this->bind();
        $this->travelTo('2027-06-30 23:00:00');
        $this->assertSame(0, TransitionAccesses::prune());
        $this->travelTo('2027-07-01 02:00:00');
        $this->assertSame(2, TransitionAccesses::prune());
        $this->assertSame([['lead_ended', 'expired'], ['teacher_ended', 'expired']], $this->log());
    }

    public function test_verfallener_vorschlag_haelt_keinen_link_auf(): void
    {
        $this->propose(TransitionAssignmentProposal::PURSUED);
        $this->travel(15)->days();
        $this->issue();
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
    }

    public function test_abschluss_von_hand_oder_durch_ident_loescht_die_codes(): void
    {
        $this->claim();
        app(RoundClosing::class)->close($this->round->refresh());
        $this->travel(13)->months();
        $this->assertTrue(TransitionDelivery::settle($this->round->id));
        $this->assertDatabaseCount('transition_claims', 0);
    }

    public function test_protokoll_nennt_die_bleibende_kennung_der_gemeinde(): void
    {
        $this->inviteLead();
        app(RoundClosing::class)->close($this->round->refresh());
        foreach (['invitation_ended', 'lead_ended'] as $event) {
            $this->assertSame($this->class->sending_municipality_id, json_decode((string) DB::table('security_events')->where('action', 'transition_access.'.$event)->value('details'), true)['municipality_id']);
        }
    }

    public function test_geloeschte_lehrperson_steht_im_protokoll(): void
    {
        $this->bind();
        $this->teacher->refresh()->delete();
        $this->assertSame([['teacher_ended', 'removed']], $this->log());
    }

    public function test_geloeschtes_konto_beendet_die_bindung(): void
    {
        $lead = User::factory()->role('reader')->create();
        $this->lead->forceFill(['user_id' => $lead->id])->save();
        $this->propose();
        $lead->delete();
        $this->assertSame([['proposal_ended', 'account_deleted'], ['lead_ended', 'account_deleted']], $this->log());
        $this->assertStringNotContainsString($lead->id, (string) DB::table('security_events')->where('action', 'like', 'transition_access.%')->pluck('details')->implode(' '));

        $user = User::factory()->role('reader')->create();
        $this->bind()->forceFill(['user_id' => $user->id])->save();
        DB::table('users')->where('id', $user->id)->delete();
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
    }

    public function test_migration_geht_nur_ohne_codes_zurueck(): void
    {
        $migration = require database_path('migrations/2026_12_28_090100_create_transition_proposals.php');
        $this->claim();
        try {
            $migration->down();
            $this->fail('Codes gingen vergessen.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('transition_claims', 1);
        }
        DB::table('transition_claims')->delete();
        try {
            $migration->down();
            $this->fail('Zuweisungen gingen vergessen.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('transition_lead_bindings', 1);
        }
        DB::table('transition_lead_bindings')->delete();
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');   // ausstehende Prüfungen aus der Transaktion des Tests
            DB::statement('SET CONSTRAINTS ALL DEFERRED');
        }
        $migration->down();
        $migration->up();
        $this->assertDatabaseCount('transition_lead_bindings', 0);
    }
}
