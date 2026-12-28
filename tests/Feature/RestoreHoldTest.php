<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Escola\EscolaTransfers;
use App\Jobs\SendSecondTalkNotice;
use App\Jobs\SendTransitionMail;
use App\Mail\OneTimeCodeMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\MunicipalityDelivery;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Access\InvitationService;
use App\Transition\ParentConsent;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Process\BoardHearings;
use App\Transition\Process\ParentDecisionMail;
use App\Transition\Process\SecondTalkInvitation;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\RestoreHold;
use App\Transition\RoundLock;
use App\Transition\TransitionScopes;
use EduKSX\Core\Backup\BackupRestore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use ReflectionProperty;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Sperre nach dem Zurückspielen einer Sicherung (#510, Auflage 1516). Alle Angaben sind erfunden. */
final class RestoreHoldTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const OTHER_ORGANIZATION = '0199a000-0000-7000-8000-00000000b001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 10:00:00');
        Mail::fake();
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027, 'links_valid_until_on' => '2027-06-30'])->save();
    }

    private function url(string $action = ''): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.$action;
    }

    /** @return array<string, mixed> */
    private function confirmed(): array
    {
        return ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version];
    }

    public function test_alle_zugaenge_ruhen_bis_zur_bestaetigung(): void
    {
        $office = User::factory()->withTwoFactor()->make(['email' => 'amt@beispielhausen.example', 'role' => 'primary_office']);
        $office->forceFill(['sending_municipality_id' => $this->class->sending_municipality_id, 'last_login_on' => today()])->save();
        $delivery = new MunicipalityDelivery(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $this->class->sending_municipality_id]);
        $delivery->forceFill(['due_on' => '2027-05-25', 'invited_at' => now(), 'invited_user_id' => $office->id])->save();
        $this->signInTeacher();
        $this->get('/uebertritt/uebersicht')->assertOk();
        $this->assertTrue($delivery->refresh()->grants($office));

        $this->artisan('registry:einschulungen-nach-wiederherstellung')->expectsOutputToContain('Gesperrte Einschulungen: 1.')->assertSuccessful();

        $this->round->refresh();
        $this->assertFalse($this->round->isAccessible());
        $this->assertSame(0, TransitionRound::query()->accessible()->count());
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
        $this->assertFalse($delivery->refresh()->grants($office));
        $this->assertFalse(ParentAccessService::studentOpen($this->student->refresh()));
        try {
            RoundLock::assertAccessible($this->round->id);
            $this->fail('Schreiben von aussen trotz Sperre');
        } catch (ValidationException) {
        }

        $this->signIn('secretariat');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('round.held_since', '2027-02-01')
            ->where('round.status_label', 'Gesperrt, Stand bestätigen'));
        $this->post($this->url('/stand-bestaetigen'), $this->confirmed())->assertSessionHasNoErrors()->assertRedirect($this->url());
        $this->assertTrue($this->round->refresh()->isAccessible());
        $this->assertSame(1, TransitionRound::query()->accessible()->count());
        $this->assertTrue($delivery->refresh()->grants($office));
        $this->assertTrue(ParentAccessService::studentOpen($this->student->refresh()));

        $events = (string) json_encode(DB::table('security_events')->whereIn('action', ['round.restore_held', 'round.restore_confirmed'])->orderBy('occurred_at')->get(), JSON_UNESCAPED_UNICODE);
        $this->assertSame(2, DB::table('security_events')->whereIn('action', ['round.restore_held', 'round.restore_confirmed'])->count());
        $this->assertStringContainsString($this->round->id, $events);
        $this->assertStringNotContainsString($this->round->name, $events);
    }

    public function test_bestaetigen_nur_mit_recht_und_nur_bei_sperre(): void
    {
        $this->signIn('secretariat');
        $this->post($this->url('/stand-bestaetigen'), $this->confirmed())->assertSessionHasErrors('restored');
        $stale = $this->confirmed();
        $this->assertSame(1, RestoreHold::hold());
        // Seite von vor der Sperre
        $this->post($this->url('/stand-bestaetigen'), $stale)->assertSessionHasErrors('restored');
        $this->post($this->url('/stand-bestaetigen'), ['confirm' => false] + $this->confirmed())->assertSessionHasErrors('confirm');
        foreach (['reader', 'editor', 'school_head'] as $role) {
            $this->signIn($role);
            $this->post($this->url('/stand-bestaetigen'), $this->confirmed())->assertForbidden();
        }
        $this->assertTrue($this->round->refresh()->isHeld());
    }

    public function test_abschliessen_statt_bestaetigen(): void
    {
        RestoreHold::hold();
        $this->signIn('secretariat');
        $this->post($this->url('/abschliessen'), $this->confirmed())->assertSessionHasNoErrors();
        $this->assertTrue($this->round->refresh()->isClosed());
        $this->assertNull($this->round->restored_at);
        // Wiederöffnen beginnt ohne alte Sperre
        $this->post($this->url('/wieder-oeffnen'), ['reason' => 'correction'] + $this->confirmed())->assertSessionHasNoErrors();
        $this->assertFalse($this->round->refresh()->isHeld());
    }

    /** Ein zweites Zurückspielen gilt neu, auch wenn der Stand des ersten noch nicht bestätigt war. */
    public function test_nur_offene_und_das_letzte_zurueckspielen_zaehlt(): void
    {
        $draft = TransitionRound::factory()->create(['school_year_start' => 2028]);
        $this->artisan('registry:einschulungen-nach-wiederherstellung', ['--sicherung' => '2027-01-31 03:00'])
            ->expectsOutputToContain('Gesperrte Einschulungen: 1.')->assertSuccessful();
        $this->assertSame('2027-01-31 03:00', $this->round->refresh()->restored_backup_at?->format('Y-m-d H:i'));
        $this->signIn('secretariat');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('round.held_backup_at', '31.01.2027, 03:00 Uhr'));

        $this->travel(1)->days();
        $this->assertSame(1, RestoreHold::hold());
        $this->assertSame('2027-02-02', $this->round->refresh()->restored_at?->toDateString());
        $this->assertNull($this->round->restored_backup_at);
        $this->assertNull($draft->refresh()->restored_at);
        $this->assertSame(2, DB::table('security_events')->where('action', 'round.restore_held')->count());
    }

    public function test_falscher_zeitpunkt_sperrt_nichts(): void
    {
        foreach (['gestern', '2027-02-30 03:00', '2027-02-02 03:00'] as $given) {
            $this->artisan('registry:einschulungen-nach-wiederherstellung', ['--sicherung' => $given])->assertFailed();
        }
        $this->assertFalse($this->round->refresh()->isHeld());
    }

    /** Ohne Angabe alle Schulen, mit --organization= nur diese. */
    public function test_mehrere_schulen(): void
    {
        config(['registry.tenants' => ['a.example' => Organization::instanceId(), 'b.example' => self::OTHER_ORGANIZATION]]);
        $other = Organization::run(self::OTHER_ORGANIZATION, fn () => TransitionRound::factory()->create(['school_year_start' => 2027, 'status' => 'open']));
        $held = fn (): array => [
            DB::table('transition_rounds')->where('id', $this->round->id)->value('restored_at') !== null,
            DB::table('transition_rounds')->where('id', $other->id)->value('restored_at') !== null,
        ];
        $this->artisan('registry:einschulungen-nach-wiederherstellung', ['--organization' => self::OTHER_ORGANIZATION])->assertSuccessful();
        $this->assertSame([false, true], $held());
        $this->artisan('registry:einschulungen-nach-wiederherstellung')->assertSuccessful();
        $this->assertSame([true, true], $held());
    }

    /** Aufträge aus der Sicherung (Tabelle jobs) werden während der Sperre verworfen (Auflage 1534). */
    public function test_alte_auftraege_senden_nichts(): void
    {
        $teacher = $this->class->teachers()->firstOrFail();
        $dispatch = new EmailDispatch;
        $dispatch->forceFill(['transition_round_id' => $this->round->id, 'message_type' => 'one_time_code', 'recipient_email' => $teacher->email, 'status' => 'queued'])->save();
        $job = new SendTransitionMail($dispatch->id, $dispatch->organization_id, new OneTimeCodeMail('123456', 10));
        $plan = new SecondTalkPlan;
        $plan->forceFill(['transition_student_id' => $this->student->id, 'secondary_teacher_name' => 'Sek Beispiel', 'secondary_teacher_email' => 'sek@example.org'])->save();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B',
            'parent_consent' => ParentConsent::Disagreed->value]);
        RestoreHold::hold();

        $job->handle();
        (new SendSecondTalkNotice($plan->id, $plan->organization_id, SendSecondTalkNotice::SECONDARY))->handle();
        Mail::assertNothingOutgoing();
        $this->assertSame(['failed', 'round_held'], [$dispatch->refresh()->status, $dispatch->error_code]);
        $this->assertStringContainsString('round_held', (string) json_encode(DB::table('security_events')->where('action', 'second_talk.notice_skipped')->first()));

        // Gegenprobe: ohne Sperre gingen beide hinaus
        RestoreHold::confirm($this->round->refresh());
        $job->handle();
        (new SendSecondTalkNotice($plan->id, $plan->organization_id, SendSecondTalkNotice::SECONDARY))->handle();
        Mail::assertSentCount(2);
    }

    /** Auch die Verwaltung sendet während der Sperre nichts zur Einschulung. */
    public function test_verwaltung_sendet_nichts(): void
    {
        config(['registry.parents.enabled' => true, 'registry.parent_mail.enabled' => true]);
        RestoreHold::hold();
        $student = $this->student->refresh();
        $user = User::factory()->withTwoFactor()->create(['role' => 'secretariat']);
        $calls = [
            fn () => app(SecondTalkPlanning::class)->notify($student),
            fn () => app(SecondTalkPlanning::class)->notifyPending($this->round->refresh(), HouseSight::everyone()),
            fn () => app(BoardHearings::class)->invite($student),
            fn () => app(SecondTalkInvitation::class)->mail($student, []),
            fn () => app(ParentDecisionMail::class)->send($student, 'ze1', []),
            fn () => app(InvitationService::class)->issueMissing($this->round, 1),
            fn () => app(EscolaTransfers::class)->run('fake-token', $student, $user, true),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('Versand trotz Sperre');
            } catch (ValidationException|InvalidArgumentException $e) {
                $this->assertStringContainsString(RoundLock::HELD, $e->getMessage());
            }
        }
        Mail::assertNothingOutgoing();
    }

    /** Seit der Sicherung gesetzte Vermerke lassen sich vor dem Bestätigen nachtragen, entfernen erst danach (Auflage 1536). */
    public function test_vermerk_kein_elternzugang_waehrend_der_sperre(): void
    {
        config(['registry.parents.enabled' => true]);
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother',
            'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example']);
        $access = app(ParentAccessService::class)->accessFor($guardian);
        $access->forceFill(['link_token_hash' => str_repeat('a', 64), 'link_expires_at' => now()->addDay()])->save();
        RestoreHold::hold();
        $father = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father',
            'last_name' => 'Vaterteil', 'first_name' => 'Emil', 'email' => 'emil.vaterteil@eltern.example']);
        $url = '/verwaltung/elternzugaenge/'.$access->id;
        $deny = fn (TransitionGuardian $g): string => '/verwaltung/elternzugaenge/personen/'.$g->id.'/vermerk-setzen';

        $this->signIn('reader');
        $this->post($deny($guardian))->assertForbidden();
        $this->flushSession();
        $this->signIn('secretariat');
        $this->get($this->url('/elternzugaenge'))->assertInertia(fn (AssertableInertia $page) => $page->where('round.held', true)
            ->has('without_access', 1)->where('without_access.0.guardian_id', $father->id));
        // auch ohne bestehenden Zugang
        $this->post($deny($father))->assertSessionHasNoErrors();
        $this->assertNotNull(ParentAccessService::find($father)?->no_access_at);
        $this->post($deny($guardian))->assertSessionHasNoErrors();
        $this->assertNotNull($access->refresh()->no_access_at);
        $this->assertNull($access->link_token_hash);
        $this->post($url.'/vermerk-entfernen')->assertSessionHasErrors('parent_access');
        $this->assertNotNull($access->refresh()->no_access_at);

        RestoreHold::confirm($this->round->refresh());
        $this->get($this->url('/elternzugaenge'))->assertInertia(fn (AssertableInertia $page) => $page->has('without_access', 0)->has('accesses', 2));
    }

    /** Adresse während der Sperre ändern: alte Links enden, ein neuer geht erst nach dem Bestätigen. */
    public function test_adresse_aendern_sendet_keinen_link(): void
    {
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->inviteTeacher();
        RestoreHold::hold();
        $teacher = $this->class->teachers()->firstOrFail();
        $this->signIn('admin');
        $this->put('/verwaltung/lehrpersonen/'.$teacher->id.'/email', ['email' => 'neu.klp@example.org'])->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Adresse geändert. Frühere Links gelten nicht mehr. Neue Links bitte nach dem Bestätigen des Standes senden.');
        $this->assertSame('neu.klp@example.org', $teacher->refresh()->email);
        Mail::assertSentCount(1);   // nur die Einladung vor der Sperre
        $this->assertSame(0, AccessLink::query()->whereNull('revoked_at')->count());
    }

    /** Hat Ident den Übertritt schon abgeschlossen, steht das schon vor dem Bestätigen da. */
    public function test_hinweis_auf_abschluss_in_ident_bleibt_waehrend_der_sperre(): void
    {
        TransitionScopes::closeScope(TransitionScopes::open($this->round));
        RestoreHold::hold();
        $this->signIn('secretariat');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('ident_closed_first', true)->has('round.held_since'));
    }

    /** `eduksx:wiederherstellen` sperrt selbst. */
    public function test_schritt_beim_zurueckspielen_ueber_den_core(): void
    {
        $steps = (new ReflectionProperty(BackupRestore::class, 'after'))->getValue();
        $this->assertIsArray($steps);
        $this->assertArrayHasKey('registry-einschulungen', $steps);
        $steps['registry-einschulungen'](now()->subDay()->toImmutable());
        $this->assertTrue($this->round->refresh()->isHeld());
        $this->assertSame('2027-01-31', $this->round->restored_backup_at?->toDateString());
    }
}
