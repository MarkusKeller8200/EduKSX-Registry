<?php

namespace Tests\Feature;

use App\Access\AccountDisclosure;
use App\Jobs\SendTransitionCode;
use App\Mail\InvitationMail;
use App\Mail\TeacherCodeMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionLeadBinding;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Access\TransitionAccesses;
use App\Transition\Access\TransitionCodes;
use App\Transition\Access\TransitionProposals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\IdentTransitionFake;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * «Vorgeschlagene Zugänge» der Schulverwaltung (#510 Paket 6e): prüfen, ablehnen, weiterverfolgen, neuer Code, zurückziehen. Die Seite der
 * Leitung prüft IdentRolesTest, weil es diese Rolle nur über EduKSX-Ident gibt.
 */
final class TransitionProposalsTest extends TestCase
{
    use IdentTransitionFake, RefreshDatabase, TransitionFixtures;

    private function propose(?TransitionLeadBinding $lead = null): TransitionAssignmentProposal
    {
        $proposal = new TransitionAssignmentProposal;
        $proposal->forceFill($this->teacherKeys() + ['transition_lead_binding_id' => ($lead ?? $this->lead())->id, 'state' => TransitionAssignmentProposal::NEW,
            'expires_at' => now()->addDays(14)])->save();

        return $proposal;
    }

    private function act(TransitionAssignmentProposal $proposal, string $action): TestResponse
    {
        $seen = $action === 'weiterverfolgen' ? ['codes_sent' => TransitionAssignmentProposal::query()->find($proposal->id)->codes_sent ?? 0] : [];

        return $this->post("/verwaltung/vorschlaege/{$proposal->id}/{$action}", $seen);
    }

    private function pageUrl(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/vorschlaege';
    }

    public function test_seite_mit_stand_und_protokoll_ohne_namen(): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/runden/vorschlaege')
            ->where('proposals.0.teacher', 'Klara Lehrperson')->where('proposals.0.new', true)->where('proposals.0.blocked', null)
            ->where('proposals.0.expires_on', '2027-02-15')->where('navCounts.vorschlaege', 1));
        $entry = DB::table('security_events')->where('action', 'transition_access.proposals_read')->sole();
        $this->assertStringNotContainsString('Lehrperson', (string) $entry->details);

        // verfallen: weg, auch vor dem täglichen Löschen
        $this->travel(15)->days();
        $this->flushSession();
        $this->signIn('admin');
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('proposals', []));
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasErrors('proposal');
    }

    public function test_ohne_schalter_und_ohne_recht_keine_seite(): void
    {
        $proposal = $this->propose();
        $this->signIn('reader');
        $this->get($this->pageUrl())->assertForbidden();
        $this->act($proposal, 'ablehnen')->assertForbidden();
        $this->signIn('admin');
        config(['registry.ident_transitions.access' => false]);
        // solange etwas offen ist, bleibt die Seite: sonst liesse es sich nicht zurückziehen
        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('active', false));
        $this->get('/verwaltung/einschulung/vorschlaege')->assertRedirect($this->pageUrl());
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasErrors('proposal');
        $this->act($proposal, 'ablehnen')->assertSessionHasNoErrors();
        $this->get($this->pageUrl())->assertNotFound();
        $this->get('/verwaltung/einschulung/vorschlaege')->assertNotFound();
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.can', fn (mixed $can): bool => collect($can)->get('transition_proposals.decide') === false));
    }

    /** Zuerst liegt der Code bei Ident, dann geht die Mail; der Code steht nirgends in der Registry. */
    public function test_weiterverfolgen(): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasNoErrors();
        $proposal->refresh();
        $this->assertSame([TransitionAssignmentProposal::PURSUED, 1], [$proposal->state, $proposal->codes_sent]);
        $this->assertNotNull($proposal->mail_sent_at);
        $this->assertSame([TransitionClaim::query()->sole()->claim_id => 'open'], $this->claims);
        $code = '';
        Mail::assertSent(TeacherCodeMail::class, function (TeacherCodeMail $mail) use (&$code): bool {
            $code = Str::after($mail->link, '#');
            $text = $mail->render();
            $this->assertStringContainsString($this->class->school->municipality->name, $text);
            $this->assertStringContainsString($mail->link, $text);
            $this->assertStringContainsString('15.02.2027', $text);
            $this->assertStringContainsString('was über Sie gespeichert ist', $text);
            $this->assertStringNotContainsString('Bärtschi', $text);

            return $mail->hasTo('klp.6a@example.org');
        });
        $this->assertSame(43, strlen($code));
        $stored = (string) json_encode([DB::table('transition_assignment_proposals')->get(), DB::table('security_events')->get(), DB::table('email_dispatches')->get(), DB::table('transition_claims')->get()]);
        $this->assertStringNotContainsString($code, $stored);
        $this->assertDatabaseHas('email_dispatches', ['message_type' => 'access_code', 'status' => 'sent']);
        $this->assertDatabaseHas('security_events', ['action' => 'transition_access.proposal_pursued']);
        $this->assertSame(0, TransitionCodes::orphans()->count());
        // nicht mehr offen für die Leitung
        $this->assertSame([], TransitionProposals::openFor(TransitionLeadBinding::query()->sole()));
    }

    /** @return array<string, array{\Closure(self, TransitionAssignmentProposal): mixed}> */
    public static function obstacles(): array
    {
        return [
            'Ident nicht erreichbar' => [fn (self $t): string => $t->answer = 'down'],
            'Stand nicht bestätigt' => [fn (self $t): mixed => $t->scope()->forceFill(['confirmed_sequence' => null, 'confirmed_at' => null])->save()],
            'Leitung bei Ident beendet' => [fn (self $t): array => $t->assignments = []],
            'Leitung gesperrt' => [fn (self $t): mixed => TransitionLeadBinding::query()->update(['held_at' => now()])],
            'Leitung abgelaufen' => [fn (self $t): mixed => TransitionLeadBinding::query()->update(['ends_on' => '2027-01-31'])],
            'Zugang besteht' => [fn (self $t): mixed => $t->binding()],
            'echte Daten' => [function (self $t): void {
                $t->app['env'] = 'production';
            }],
        ];
    }

    /** @param  \Closure(self, TransitionAssignmentProposal): mixed  $prepare */
    #[DataProvider('obstacles')]
    public function test_weiterverfolgen_scheitert_ohne_mail_und_ohne_code(\Closure $prepare): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        $this->travel(1)->minutes();
        $prepare($this, $proposal);
        try {
            TransitionProposals::pursue($proposal, 0);
            $this->fail('Nicht zulässig.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('proposal', $e->errors());
        }
        Mail::assertNothingSent();
        $this->assertSame([], $this->claims);
        $this->assertDatabaseMissing('transition_assignment_proposals', ['state' => TransitionAssignmentProposal::PURSUED]);
    }

    public function test_mit_gueltigem_link_nur_ablehnen(): void
    {
        $this->signIn('admin');
        $this->inviteTeacher();
        $proposal = $this->propose();
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('proposals.0.blocked', fn (string $text): bool => str_contains($text, 'persönlichen Link')));
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasErrors('proposal');
        $this->assertSame([], $this->requests);
        $this->act($proposal, 'ablehnen')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
        $this->assertStringContainsString('rejected', (string) DB::table('security_events')->where('action', 'transition_access.proposal_ended')->sole()->details);
    }

    /** Ein Link entscheidet den Vorschlag, für die Leitung ohne Unterschied. */
    public function test_link_statt_code(): void
    {
        $this->signIn('admin');
        $this->propose();
        $this->post('/verwaltung/klassen/'.$this->class->id.'/einladungen', ['teacher_id' => $this->teacher->id])->assertSessionHasNoErrors();
        Mail::assertSent(InvitationMail::class);
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
    }

    /** Auflage 1546: erst nach dem Löschen des alten, höchstens drei, Frist unverändert. */
    public function test_neuer_code(): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        $until = $proposal->expires_at->toIso8601String();
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasNoErrors();
        $old = array_key_first($this->claims);
        $proposal->refresh()->forceFill(['verified_at' => now(), 'verified_by_id' => User::query()->firstOrFail()->id])->save();

        // alter Code nicht gelöscht: kein neuer
        $this->answer = 'down';
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasErrors('proposal');
        $this->assertSame([$old], array_keys($this->claims));
        $this->assertNotNull($proposal->refresh()->transition_claim_id);
        $this->get($this->pageUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('proposals.0.without_code', true));
        $this->answer = null;

        $this->travel(1)->days();
        $this->flushSession();
        $this->signIn('admin');
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasNoErrors();
        $this->assertCount(1, $this->claims);
        $this->assertArrayNotHasKey($old, $this->claims);
        $proposal->refresh();
        $this->assertSame([2, null, $until], [$proposal->codes_sent, $proposal->verified_at, $proposal->expires_at->toIso8601String()]);
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasNoErrors();
        $third = $this->claims;
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasErrors('proposal');
        $this->assertSame($third, $this->claims);
        Mail::assertSent(TeacherCodeMail::class, 3);
    }

    /** Zwei Personen klicken gleichzeitig: Nur der erste Auftrag zählt, der Code bleibt gültig. */
    public function test_veralteter_stand_der_seite(): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasNoErrors();
        $claims = $this->claims;
        $this->post("/verwaltung/vorschlaege/{$proposal->id}/weiterverfolgen", ['codes_sent' => 0])->assertSessionHasErrors('proposal');
        $this->assertSame([$claims, 1], [$this->claims, $proposal->refresh()->codes_sent]);
        // Ablehnen beendet einen laufenden Code nicht und meldet das
        $this->act($proposal, 'ablehnen')->assertSessionHasErrors('proposal');
        $this->assertDatabaseCount('transition_assignment_proposals', 1);
    }

    public function test_vorschlag_einer_anderen_schule(): void
    {
        $proposal = $this->propose();
        $this->assertNotNull((new TransitionAssignmentProposal)->resolveRouteBinding($proposal->id));
        $this->assertNull(Organization::run((string) Str::uuid(), fn () => (new TransitionAssignmentProposal)->resolveRouteBinding($proposal->id)));
        $this->signIn('admin');
        $this->post('/verwaltung/vorschlaege/'.Str::uuid().'/ablehnen')->assertNotFound();
    }

    /** Während des Hinterlegens zieht jemand zurück oder sendet einen Link: keine Mail, der Code wird gelöscht. */
    public function test_rueckzug_waehrend_des_hinterlegens(): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        $this->onDeposit = fn () => TransitionAccesses::endProposal($proposal, TransitionAccesses::REJECTED);
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasErrors('proposal');
        Mail::assertNothingSent();
        $this->assertSame(['done' => 1, 'failed' => 0], TransitionCodes::cleanUp());
        $this->assertSame([], $this->claims);
    }

    /** Auflage 2125: Ein erneuter Vorschlag ist gleich lang offen wie jeder andere, auch wenn der Code vorher verfällt. */
    public function test_erneuter_vorschlag_ueberdauert_den_code(): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasNoErrors();
        $this->travel(10)->days();
        $proposal->refresh()->forceFill(['proposed_again_at' => now()])->save();
        $lead = TransitionLeadBinding::query()->sole();
        $this->travel(5)->days();
        $this->assertCount(1, TransitionProposals::openFor($lead));
        $this->assertSame(1, TransitionAccesses::prune());
        $new = TransitionAssignmentProposal::query()->sole();
        $this->assertSame([TransitionAssignmentProposal::NEW, 0, null, '2027-02-25'], [$new->state, $new->codes_sent, $new->transition_claim_id, $new->expires_at->toDateString()]);
        $this->assertCount(1, TransitionProposals::openFor($lead));
        $this->travel(9)->days();
        $this->travel(1)->minutes();
        $this->assertSame([], TransitionProposals::openFor($lead));
        TransitionAccesses::prune();
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
    }

    /** Mail erst bei der Ausführung: nicht nach dem Ausschalten, nicht mit gesperrter Leitung, nicht mit einem Code, der gerade gelöscht wird. */
    public function test_wartende_mail_prueft_nochmals(): void
    {
        $this->signIn('admin');
        foreach ([
            fn () => config(['registry.ident_transitions.access' => false]),
            fn () => TransitionLeadBinding::query()->update(['held_at' => now()]),
            fn () => TransitionCodes::release(TransitionClaim::query()->whereIn('id', TransitionAssignmentProposal::query()->select('transition_claim_id'))->sole()),
        ] as $change) {
            Queue::fake();
            TransitionAssignmentProposal::query()->delete();
            TransitionLeadBinding::query()->delete();
            config(['registry.ident_transitions.access' => true]);
            $this->act($this->propose(), 'weiterverfolgen')->assertSessionHasNoErrors();
            $change();
            Queue::pushed(SendTransitionCode::class)->sole()->handle();
            Mail::assertNothingSent();
        }
    }

    /** Aus dem alten Code ist bei Ident schon ein Zugang entstanden: kein neuer Code. */
    public function test_kein_neuer_code_neben_bestaetigter_zuweisung(): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        $this->act($proposal, 'weiterverfolgen');
        $binding = $this->binding();
        $binding->delete();
        $this->assignments[1]['claim_id'] = array_key_first($this->claims);
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasErrors('proposal');
        Mail::assertSent(TeacherCodeMail::class, 1);
    }

    public function test_zurueckziehen_loescht_den_code_und_die_wartende_mail(): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        $this->act($proposal, 'zurueckziehen')->assertSessionHasErrors('proposal');
        Queue::fake();
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasNoErrors();
        $job = Queue::pushed(SendTransitionCode::class)->sole();
        $this->assertNull($proposal->refresh()->mail_sent_at);
        $this->act($proposal, 'zurueckziehen')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('transition_assignment_proposals', 0);
        $job->handle();
        Mail::assertNothingSent();
        $this->assertDatabaseHas('email_dispatches', ['status' => 'failed', 'error_code' => 'proposal_ended']);
        // kein laufendes Hinterlegen stören: gelöscht wird nach einigen Minuten
        $this->travel(6)->minutes();
        $this->assertSame(['done' => 1, 'failed' => 0], TransitionCodes::cleanUp());
        $this->assertSame([], $this->claims);
    }

    /** Ein ersetzter Code geht nicht mehr hinaus; ein gescheiterter Auftrag bleibt nicht mit dem Code liegen. */
    public function test_mailauftrag(): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        Queue::fake();
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasNoErrors();
        $this->act($proposal, 'weiterverfolgen')->assertSessionHasNoErrors();
        [$old, $new] = Queue::pushed(SendTransitionCode::class)->all();
        $old->handle();
        Mail::assertNothingSent();
        Mail::shouldReceive('to->send')->once()->andThrow(new RuntimeException('Mailserver nicht erreichbar'));
        $new->handle();
        $this->assertEqualsCanonicalizing(['proposal_ended', 'RuntimeException'], EmailDispatch::query()->pluck('error_code')->all());
        $this->assertNull($proposal->refresh()->mail_sent_at);
        $this->assertDatabaseCount('failed_jobs', 0);
        // Abbruch des Prozesses: Laravel legt den Auftrag ab, der nächste Lauf löscht ihn
        foreach ([SendTransitionCode::class, 'App\\Jobs\\Other'] as $class) {
            DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => $class]), 'exception' => 'x', 'failed_at' => now()]);
        }
        TransitionCodes::cleanUp();
        $this->assertDatabaseCount('failed_jobs', 1);
    }

    /** Auflage 1542: Bindungen stehen in der Auskunft zum Konto. */
    public function test_auskunft_nennt_die_zugaenge(): void
    {
        $user = User::factory()->role('reader')->create();
        $this->assertNotContains('transition_access', array_column(AccountDisclosure::of($user), 'key'));
        $this->lead()->forceFill(['user_id' => $user->id])->save();
        $this->binding()->forceFill(['user_id' => $user->id, 'held_at' => now()])->save();
        $section = collect(AccountDisclosure::of($user))->firstWhere('key', 'transition_access');
        $this->assertIsArray($section);
        [$lead, $teacher] = array_map(fn (array $entry): array => array_column($entry, 'value', 'label'), $section['entries']);
        $this->assertSame([$this->class->school->municipality->name, '30.06.2027'], [$lead['Schulgemeinde'], $lead['Gilt bis']]);
        $this->assertSame($this->class->name.' ('.$this->class->school->name.')', $teacher['Klasse']);
        $this->assertArrayHasKey('Gesperrt nach dem Zurückspielen einer Sicherung seit', $teacher);
    }

    /** Zurück geht die Migration nur ohne Einträge dieser Art. */
    public function test_migration_versandart(): void
    {
        // Hinweis auf neue Elternadressen (#723) baut darauf auf: zuerst zurück
        // Einladung einer zweiten Person (#846) baut darauf auf: zuerst zurück
        (require base_path('database/migrations/2026_12_28_101200_add_person_invitations_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_28_100500_add_parent_new_address_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_28_100100_add_talk_date_mails.php'))->down();
        $migration = require base_path('database/migrations/2026_12_28_090200_add_access_code_to_email_dispatches.php');
        $migration->down();
        $migration->up();
        EmailDispatch::query()->create(['transition_round_id' => $this->round->id, 'message_type' => 'access_code', 'recipient_email' => 'klp.6a@example.org', 'status' => 'queued']);
        $this->expectException(RuntimeException::class);
        $migration->down();
    }

    /** Erneut vorgeschlagen nach dem Entscheid: Für die Leitung offen, bis die Schulverwaltung ihn ablehnt; Code und Stand bleiben. */
    public function test_erneuter_vorschlag_ablehnen(): void
    {
        $this->signIn('admin');
        $proposal = $this->propose();
        $this->act($proposal, 'weiterverfolgen');
        $proposal->refresh()->forceFill(['proposed_again_at' => now()])->save();
        $lead = TransitionLeadBinding::query()->sole();
        $this->assertCount(1, TransitionProposals::openFor($lead));
        $this->act($proposal, 'ablehnen')->assertSessionHasNoErrors();
        $this->assertSame([], TransitionProposals::openFor($lead));
        $this->assertSame(TransitionAssignmentProposal::PURSUED, $proposal->refresh()->state);
        $this->assertCount(1, $this->claims);
        $this->assertDatabaseHas('security_events', ['action' => 'transition_access.proposal_again_rejected']);
        $this->assertSame(0, AccessLink::query()->count());
    }
}
