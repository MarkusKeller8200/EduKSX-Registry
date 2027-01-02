<?php

namespace Tests\Feature;

use App\Mail\ExpiringAccessesMail;
use App\Models\AccessLink;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionTeacher;
use App\Support\RegistrySettings;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TransitionAccesses;
use App\Transition\Access\TransitionCodes;
use App\Transition\Access\TransitionDepartures;
use App\Transition\Access\TransitionProposals;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IdentTransitionFake;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Austritt einer Lehrperson und Erinnerung vor dem Ende eines Zugangs (#1045, KONZEPT-IDENT UT12, UT17, IA17). Die Meldung der Leitung selbst
 * prüft IdentRolesTest, weil es diese Rolle nur über EduKSX-Ident gibt.
 */
final class TransitionDeparturesTest extends TestCase
{
    use IdentTransitionFake, RefreshDatabase, TransitionFixtures;

    private function depart(): TransitionTeacher
    {
        $teacher = TransitionTeacher::query()->findOrFail($this->teacherKeys()['transition_teacher_id']);
        $teacher->forceFill(['departed_at' => now()])->save();
        TransitionAccesses::departed($this->scope(), $teacher->id);

        return $teacher;
    }

    private function proposal(string $state): TransitionAssignmentProposal
    {
        $proposal = new TransitionAssignmentProposal;
        $proposal->forceFill($this->teacherKeys() + ['transition_lead_binding_id' => $this->lead()->id, 'state' => $state, 'transition_claim_id' => $this->claim()->id, 'codes_sent' => 1,
            'expires_at' => now()->addDays(14)] + ($state === TransitionAssignmentProposal::HANDED_OVER ? ['handover_nonce' => (string) Str::uuid(), 'handover_ends_at' => now()->addMinutes(10)] : []))->save();

        return $proposal;
    }

    public function test_zugang_endet_hier_sofort_und_bei_ident_bis_es_gelingt(): void
    {
        $binding = $this->binding();
        $link = AccessLink::query()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $binding->transition_teacher_id, 'token_hash' => str_repeat('b', 64), 'expires_at' => now()->addMonth()]);
        $this->depart();
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
        $this->assertNotNull($link->refresh()->revoked_at);
        $this->assertSame([], $this->requests);   // nichts an Ident in der Anfrage

        $this->answer = 'down';
        TransitionCodes::cleanUp();
        $this->assertSame($binding->assignment_id, TransitionClaim::query()->sole()->assignment_id);
        $this->answer = null;
        $this->travel(5)->minutes();
        TransitionCodes::cleanUp();
        $this->assertDatabaseCount('transition_claims', 0);
        $this->assertSame([], $this->assignments);
        $ended = DB::table('security_events')->where('action', 'transition_access.teacher_ended')->sole();
        $this->assertStringContainsString('departed', (string) $ended->details);
    }

    /** Eine Übergabe lässt sich in Ident noch bestätigen, auch wenn sie hier schon zurückgesetzt ist (Auflage 2655). */
    #[DataProvider('states')]
    public function test_zuweisung_aus_einem_laufenden_code_endet_auch(string $state): void
    {
        $proposal = $this->proposal($state);
        $claim = (string) $proposal->claim?->claim_id;
        $this->depart();
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
        $other = $this->assignments;
        // gleichzeitig bestätigt: Der Code ist verbraucht, die Zuweisung besteht
        unset($this->claims[$claim]);
        $this->assignments[] = ['assignment_id' => (string) Str::uuid(), 'claim_id' => $claim, 'function_role' => 'transition.teacher',
            'scope' => ['transition_class' => $this->lastReference()], 'valid_until' => '2027-05-02'];
        TransitionCodes::reconcile();
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
        TransitionCodes::cleanUp();
        $this->assertSame($other, $this->assignments);
        $this->assertDatabaseCount('transition_claims', 0);
    }

    /** @return array<string, array{string}> */
    public static function states(): array
    {
        return ['weiterverfolgt' => [TransitionAssignmentProposal::PURSUED], 'übergeben' => [TransitionAssignmentProposal::HANDED_OVER]];
    }

    private function lastReference(): string
    {
        return (string) DB::table('transition_scope_classes')->where('transition_class_id', $this->class->id)->value('reference');
    }

    /** In Ident schon bestätigt, hier vor der Rückkehr zurückgezogen, danach Austritt: Auch diese Zuweisung endet. */
    public function test_zuweisung_endet_auch_nach_dem_zurueckziehen(): void
    {
        $proposal = $this->proposal(TransitionAssignmentProposal::HANDED_OVER);
        $claim = (string) $proposal->claim?->claim_id;
        $other = $this->assignments;
        $this->assignments[] = ['assignment_id' => (string) Str::uuid(), 'claim_id' => $claim, 'function_role' => 'transition.teacher', 'scope' => ['transition_class' => $this->lastReference()], 'valid_until' => '2027-05-02'];
        $this->answer = 'down';
        TransitionProposals::withdraw($proposal);
        $this->depart();
        $this->answer = null;
        $this->travel(5)->minutes();
        TransitionCodes::cleanUp();
        $this->assertSame($other, $this->assignments);
        $this->assertDatabaseCount('transition_claims', 0);
    }

    public function test_danach_kein_link_und_kein_vorschlag_bis_zum_aufheben(): void
    {
        $teacher = $this->depart();
        $this->assertSame(TransitionDepartures::BLOCKED, TransitionAccesses::linkProblem($this->class->id, $teacher->id));
        $this->assertSame([$this->class->id.'|'.$teacher->id => TransitionDepartures::BLOCKED], TransitionProposals::blocked([$this->class->id]));
        $this->assertSame(0, app(InvitationService::class)->pending($this->round)['skipped']['via_ident']);
        $this->signIn('admin');
        $this->post("/verwaltung/klassen/{$this->class->id}/einladungen", ['teacher_id' => $teacher->id]);
        $this->assertDatabaseCount('access_links', 0);

        $page = "/verwaltung/einschulungen/{$this->round->id}/vorschlaege";
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('departures.0.teacher', 'Klara Lehrperson')->where('departures.0.other_rounds', false));
        $this->signIn('reader');
        $this->delete("/verwaltung/austritte/{$teacher->id}")->assertForbidden();
        $this->signIn('admin');
        $this->delete("/verwaltung/austritte/{$teacher->id}")->assertSessionHasNoErrors();
        $this->assertNull($teacher->refresh()->departed_at);
        $this->assertNull(TransitionAccesses::linkProblem($this->class->id, $teacher->id));
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('departures', []));
        $this->assertDatabaseHas('security_events', ['action' => 'transition_access.departure_lifted']);
    }

    public function test_erinnerung_einmal_vierzehn_tage_vor_dem_ende(): void
    {
        app(Settings::class)->set([RegistrySettings::OFFICE_EMAIL => 'verwaltung@sek.example'], null);
        $binding = $this->binding();
        $lead = $this->lead();
        $binding->forceFill(['ends_on' => '2027-02-16'])->save();
        $lead->forceFill(['ends_on' => '2027-02-15', 'anchored' => true])->save();
        $this->artisan('registry:uebertritt-zugaenge-erinnern')->assertSuccessful();
        Mail::assertNothingQueued();   // 15 Tage; mit Organisation nie

        $this->travel(1)->days();
        $this->artisan('registry:uebertritt-zugaenge-erinnern')->assertSuccessful();
        $this->artisan('registry:uebertritt-zugaenge-erinnern')->assertSuccessful();
        Mail::assertQueuedCount(1);
        Mail::assertQueued(ExpiringAccessesMail::class, fn (ExpiringAccessesMail $mail): bool => $mail->hasTo('verwaltung@sek.example') && $mail->count === 1 && ! str_contains($mail->render(), 'Lehrperson Klara'));

        // endet der Übertritt am selben Tag, hilft keine Erneuerung
        $this->round->forceFill(['access_ends_on' => '2027-02-11'])->save();
        TransitionAssignmentBinding::query()->update(['ends_on' => '2027-02-10', 'renewal_reminded_at' => null]);
        $this->artisan('registry:uebertritt-zugaenge-erinnern')->assertSuccessful();
        Mail::assertQueuedCount(1);
    }

    public function test_erinnerung_ohne_adresse_meldet_den_fehler(): void
    {
        $this->binding()->forceFill(['ends_on' => '2027-02-10'])->save();
        $this->artisan('registry:uebertritt-zugaenge-erinnern')->assertFailed();
        $this->assertNull(TransitionAssignmentBinding::query()->sole()->renewal_reminded_at);
    }
}
