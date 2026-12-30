<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Assistant\Assistant;
use App\Transition\ParentConsent;
use App\Transition\Process\BoardDecisionService;
use App\Transition\Process\NotEnteringService;
use App\Transition\Process\Referrals;
use App\Transition\Process\RoundSchedule;
use App\Transition\Process\StudentStage;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Frist 30. April für Einigung oder Aktenüberweisung (#828) und Nachweis der Überweisung (#829), U155, Auflagen 2430–2433. Nur
 * erfundene Daten.
 */
final class ReferralTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private int $year;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->year = $this->round->school_year_start;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Zeit in der Schweiz am genannten Tag */
    private function at(string $monthDay, string $time = '12:00'): void
    {
        Carbon::setTestNow(Carbon::parse($this->year.'-'.$monthDay.' '.$time, 'Europe/Zurich'));
    }

    /** @param  array<string, mixed>  $second */
    private function case(TransitionStudent $student, ?ParentConsent $consent = ParentConsent::Disagreed, array $second = []): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $student->id])
            ->forceFill(['submitted_at' => now(), 'special_needs_completed_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B',
            'parent_consent' => ParentConsent::Disagreed->value]);
        PlacementDecision::factory()->create($second + ['transition_student_id' => $student->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'B',
            'parent_consent' => $consent?->value]);
    }

    private function refer(string $monthDay): void
    {
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 3, 'status' => 'submitted', 'division' => null,
            'decided_on' => null, 'referred_on' => $this->year.'-'.$monthDay]);
    }

    private function state(): ?string
    {
        return Referrals::state($this->student->fresh(['form', 'placementDecisions']) ?? $this->student, Referrals::deadline($this->round));
    }

    /** @return array{deadline: Carbon, passed: bool, soon: bool, undecided: int, talked: int, open: int, late: int, agreed_late: list<TransitionStudent>, clarify: list<array{student: TransitionStudent, reasons: list<string>}>} */
    private function overview(): array
    {
        return Referrals::overview($this->round->refresh(), HouseSight::everyone());
    }

    /** @return array<string, mixed> */
    private function task(User $user): array
    {
        $assistant = app(Assistant::class);

        return $assistant->cockpit($assistant->snapshot($this->round->refresh(), $user), ['appeals_and_requests'])[0];
    }

    private function url(): string
    {
        return '/verwaltung/kinder/'.$this->student->id.'/schulpflege';
    }

    /** @return array<string, array{string, string, string}> */
    public static function days(): array
    {
        return [
            'Mitte März' => ['03-15', '12:00', Referrals::OPEN],
            '29. April' => ['04-29', '12:00', Referrals::SOON],
            '30. April, kurz vor Mitternacht' => ['04-30', '23:59', Referrals::SOON],
            '1. Mai, kurz nach Mitternacht' => ['05-01', '00:01', Referrals::OVERDUE],
        ];
    }

    #[DataProvider('days')]
    public function test_stand_vor_und_nach_dem_30_april_in_schweizer_zeit(string $day, string $time, string $expected): void
    {
        $this->case($this->student);
        $this->at($day, $time);
        $this->assertSame($this->year.'-04-30', Referrals::deadline($this->round)->toDateString());
        $this->assertSame($expected, $this->state());
        $overview = $this->overview();
        $this->assertSame([1, 2, 0], [$overview['open'], $overview['undecided'], $overview['late']]);
        $this->assertSame($expected === Referrals::OVERDUE, $overview['passed']);
    }

    public function test_ueberweisung_beendet_die_aufgabe_und_verspaetung_bleibt_sichtbar(): void
    {
        $this->case($this->student);
        $this->at('05-10');
        $this->refer('04-30');
        $this->assertSame(Referrals::DONE, $this->state());
        $this->assertSame(0, $this->overview()['late']);
        PlacementDecision::query()->where('stage', 3)->delete();
        $this->refer('05-01');
        $this->assertSame(Referrals::LATE, $this->state());
        $this->assertSame([0, 1], [$this->overview()['open'], $this->overview()['late']]);
    }

    public function test_einigung_beendet_die_aufgabe_auch_verspaetet(): void
    {
        $this->case($this->student, ParentConsent::Agreed, ['parents_declared_on' => $this->year.'-04-30']);
        $this->at('05-10');
        $this->assertNull($this->state());
        $this->assertSame([0, 0], [$this->overview()['open'], $this->overview()['late']]);
        PlacementDecision::query()->where('stage', 2)->update(['parents_declared_on' => $this->year.'-05-03']);
        $this->assertSame([0, 1], [$this->overview()['open'], $this->overview()['late']]);
    }

    public function test_zweitgespraech_allein_zaehlt_nicht_als_ueberweisung(): void
    {
        $this->case($this->student, ParentConsent::Disagreed, ['conversation_held_on' => $this->year.'-04-20']);
        $this->at('05-02');
        $this->assertSame(Referrals::OVERDUE, $this->state());
    }

    public function test_aufgabe_in_der_zuteilung_nur_mit_recht(): void
    {
        $this->case($this->student);
        $this->at('05-02');
        $head = User::factory()->create(['role' => 'school_head']);
        $task = $this->task($head);
        $this->assertSame(['overdue', $this->year.'-04-30'], [$task['status'], $task['deadline']]);
        $this->assertStringContainsString('1 Überweisung an die Schulpflege offen (Frist 30.04.'.$this->year.')', (string) $task['reason']);
        $this->assertStringContainsString('2 Kinder ohne abgeschlossenen Entscheid', (string) $task['reason']);

        foreach (['secretariat', 'editor', 'reader'] as $role) {
            $task = $this->task(User::factory()->create(['role' => $role]));
            $this->assertStringNotContainsString('Überweisung', $task['reason'].$task['progress']);
            $this->assertNotSame($this->year.'-04-30', $task['deadline']);
        }
    }

    public function test_seite_zeigt_frist_und_faelle_zum_klaeren_mit_leseprotokoll(): void
    {
        $this->case($this->student, ParentConsent::Agreed);
        foreach (['reader', 'editor', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/einschulungen/'.$this->round->id.'/schulpflege')->assertForbidden();
        }
        $this->signIn('school_head');
        $before = DB::table('security_events')->where('action', 'placement_decisions.read')->count();
        // einverstanden, also kein Fall; ohne Unterschrift aber zu klären
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/schulpflege')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('cases', 0)
            ->where('referrals.deadline', $this->year.'-04-30')
            ->where('referrals.open', 0)
            ->has('referrals.clarify', 1)
            ->where('referrals.clarify.0.id', $this->student->id)
            ->where('referrals.clarify.0.reasons', ['Unterschrift auf einem Entscheid fehlt']));
        $this->assertGreaterThan($before, DB::table('security_events')->where('action', 'placement_decisions.read')->count());
    }

    public function test_fehlende_oder_widerspruechliche_angaben_sind_keine_zustimmung(): void
    {
        $this->case($this->student, null, ['conversation_held_on' => $this->year.'-04-20']);
        $fresh = fn (): TransitionStudent => TransitionStudent::query()->with(['form', 'placementDecisions', 'guardians', 'round'])->findOrFail($this->student->id);
        $this->assertSame(StudentStage::BoardRequested, StudentStage::of($fresh(), true));
        $this->assertContains('Erklärung der Eltern zum Zuteilungsentscheid 2 fehlt', Referrals::clarify($fresh(), Referrals::deadline($this->round)));

        $this->refer('04-15');
        $this->assertContains('Überweisung liegt vor dem Zweitgespräch', Referrals::clarify($fresh(), Referrals::deadline($this->round)));

        PlacementDecision::query()->where('stage', 2)->firstOrFail()->forceFill(['parent_consent' => ParentConsent::Agreed->value])->save();
        $this->assertContains('Eltern einverstanden, trotzdem an die Schulpflege überwiesen', Referrals::clarify($fresh(), Referrals::deadline($this->round)));

        // nach dem Entscheid der Schulpflege gibt es nichts mehr zu klären
        PlacementDecision::query()->where('stage', 2)->firstOrFail()->forceFill(['parent_consent' => ParentConsent::Disagreed->value])->save();
        PlacementDecision::query()->where('stage', 3)->firstOrFail()->forceFill(['decided_on' => $this->year.'-05-20'])->save();
        $this->assertSame([], Referrals::clarify($fresh(), Referrals::deadline($this->round)));
    }

    public function test_ueberweisung_verlangt_zustaendigkeit_und_haelt_die_erfassung_fest(): void
    {
        $this->case($this->student);
        $this->at('05-04');
        $this->signIn('school_head');
        $data = ['lock_version' => 0, 'referred_on' => $this->year.'-04-28'];
        $this->put($this->url(), $data)->assertSessionHasErrors(['referral_responsible' => BoardDecisionService::RESPONSIBLE_REQUIRED]);
        $this->put($this->url(), $data + ['referral_responsible' => 'Herr Muster'])->assertSessionHasErrors('referral_responsible');
        $this->assertSame(0, PlacementDecision::query()->where('stage', 3)->count());

        $this->put($this->url(), $data + ['referral_responsible' => 'primary_head'])->assertSessionHasNoErrors();
        $board = PlacementDecision::query()->where('stage', 3)->sole();
        $this->assertSame([$this->year.'-04-28', 'primary_head', $this->year.'-05-04'],
            [$board->referred_on?->toDateString(), $board->referral_responsible, $board->referral_recorded_at?->toDateString()]);

        // zweites Fenster: kein zweiter Fall, die erste Bestätigung bleibt
        $this->put($this->url(), $data + ['referral_responsible' => 'on_behalf'])->assertSessionHasErrors('lock_version');
        $this->assertSame('primary_head', PlacementDecision::query()->where('stage', 3)->sole()->referral_responsible);

        // andere Schritte ändern den Nachweis nicht
        $this->at('05-20');
        $this->flushSession();
        $this->signIn('school_head');
        $this->put($this->url(), ['lock_version' => $board->lock_version, 'referred_on' => $this->year.'-04-28', 'referral_responsible' => 'primary_head',
            'decided_on' => $this->year.'-05-19', 'division' => 'A', 'hearing_absence' => 'waived'])->assertSessionHas('status');
        $this->assertSame($this->year.'-05-04', $board->refresh()->referral_recorded_at?->toDateString());
    }

    public function test_ueberweisung_nur_ohne_einigung_und_nur_mit_recht(): void
    {
        $this->case($this->student, ParentConsent::Agreed);
        $data = ['lock_version' => 0, 'referred_on' => now()->toDateString(), 'referral_responsible' => 'primary_head'];
        $this->signIn('school_head');
        $this->put($this->url(), $data)->assertSessionHasErrors('board');
        $this->signIn('secretariat');
        $this->put($this->url(), $data)->assertForbidden();
        $this->assertSame(0, PlacementDecision::query()->where('stage', 3)->count());
    }

    public function test_fruehere_ueberweisung_ohne_zustaendigkeit_bleibt_bearbeitbar(): void
    {
        $this->case($this->student);
        $this->at('05-20');
        $this->refer('04-28');
        $this->signIn('school_head');
        $version = PlacementDecision::query()->where('stage', 3)->sole()->lock_version;
        $this->put($this->url(), ['lock_version' => $version, 'referred_on' => $this->year.'-04-28', 'decided_on' => $this->year.'-05-19', 'division' => 'A',
            'hearing_absence' => 'waived'])->assertSessionHasNoErrors();
        $board = PlacementDecision::query()->where('stage', 3)->sole();
        $this->assertSame([null, null], [$board->referral_responsible, $board->referral_recorded_at]);
    }

    public function test_datenbank_erlaubt_den_nachweis_nur_bei_stufe_3(): void
    {
        $this->case($this->student);
        $this->expectException(QueryException::class);
        PlacementDecision::query()->where('stage', 2)->update(['referral_responsible' => 'primary_head']);
    }

    public function test_terminpruefung_meldet_eine_planung_nach_der_frist(): void
    {
        $this->at('02-01');
        $check = fn (string $key): ?array => array_column(RoundSchedule::checks($this->round->refresh()), null, 'key')[$key] ?? null;
        $this->round->forceFill(['second_submission_due_on' => $this->year.'-04-30', 'board_decision_due_on' => $this->year.'-06-30'])->save();
        $this->assertFalse($check('second_submission_due_on')['statutory'] ?? false);

        $this->round->forceFill(['second_submission_due_on' => $this->year.'-05-12'])->save();
        $late = $check('second_submission_due_on');
        $this->assertNotNull($late);
        $this->assertTrue($late['statutory']);
        $this->assertStringContainsString('liegt nach dem 30.04.'.$this->year, $late['message']);
        // der Entscheid der Schulpflege darf später fallen
        $this->assertFalse($check('board_decision_due_on')['statutory'] ?? false);

        // eine gesetzliche Frist lässt sich nicht als gewollt bestätigen
        $this->signIn('admin');
        $this->patch('/verwaltung/einschulungen/'.$this->round->id.'/terminplan/pruefung', ['key' => 'second_submission_due_on', 'fingerprint' => $late['fingerprint'],
            'confirmed' => true, 'lock_version' => $this->round->lock_version])->assertSessionHasErrors('check');
        $this->assertFalse($check('second_submission_due_on')['confirmed'] ?? true);
    }

    public function test_offene_entscheide_melden_sich_schon_vor_der_frist(): void
    {
        $this->round->forceFill(['placement_requests_due_on' => $this->year.'-03-01'])->save();
        $head = User::factory()->create(['role' => 'school_head']);
        $this->at('03-15');
        $this->assertNotSame($this->year.'-04-30', $this->task($head)['deadline']);
        foreach (['04-29' => 'vor dem', '04-30' => 'vor dem', '05-01' => 'nach dem'] as $day => $text) {
            $this->at($day);
            $task = $this->task($head);
            $this->assertSame($this->year.'-04-30', $task['deadline'], $day);
            $this->assertStringContainsString('3 Kinder ohne abgeschlossenen Entscheid '.$text.' 30.04.'.$this->year, (string) $task['reason']);
        }
    }

    public function test_entwurf_mit_gefuehrtem_zweitgespraech_zaehlt_ohne_namen(): void
    {
        $this->case($this->student, null, ['conversation_held_on' => $this->year.'-04-20', 'status' => 'draft']);
        TransitionForm::query()->update(['submitted_at' => null]);
        $this->at('04-25');
        $overview = $this->overview();
        $this->assertSame([3, 1, 0, []], [$overview['undecided'], $overview['talked'], $overview['open'], $overview['clarify']]);
    }

    public function test_einigung_ohne_datum_ist_nach_der_frist_zu_klaeren(): void
    {
        $this->case($this->student, ParentConsent::Agreed, ['parents_declared_on' => null]);
        $reason = 'Datum der Einigung fehlt, rechtzeitig oder verspätet ist offen';
        $this->at('04-30');
        $this->assertNotContains($reason, $this->overview()['clarify'][0]['reasons'] ?? []);
        $this->at('05-01');
        $this->assertContains($reason, $this->overview()['clarify'][0]['reasons'] ?? []);
    }

    public function test_tag_der_erfassung_gilt_fuer_das_datum_und_faellt_bei_nicht_eintretend_weg(): void
    {
        $this->case($this->student);
        $this->at('05-02');
        $this->signIn('school_head');
        $board = fn (): PlacementDecision => PlacementDecision::query()->where('stage', 3)->sole();
        $save = fn (string $day, string $who) => $this->put($this->url(), ['lock_version' => PlacementDecision::query()->where('stage', 3)->value('lock_version') ?? 0,
            'referred_on' => $this->year.'-'.$day, 'referral_responsible' => $who])->assertSessionHas('status', 'Angaben der Schulpflege gespeichert.');
        $save('05-02', 'primary_head');
        $this->at('05-10');
        $this->flushSession();
        $this->signIn('school_head');
        $save('05-02', 'on_behalf');
        $this->assertSame($this->year.'-05-02', $board()->referral_recorded_at?->toDateString());
        $save('04-30', 'on_behalf');
        $this->assertSame($this->year.'-05-10', $board()->referral_recorded_at?->toDateString());

        app(NotEnteringService::class)->mark($this->student->fresh() ?? $this->student);
        $this->assertSame([null, null], [$board()->referral_responsible, $board()->referral_recorded_at]);
    }

    public function test_blosse_termine_zaehlen_nicht_als_ueberweisung(): void
    {
        $this->case($this->student);
        $this->round->forceFill(['second_submission_due_on' => $this->year.'-04-20', 'board_decision_due_on' => $this->year.'-06-30'])->save();
        SecondTalkPlan::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => Carbon::parse($this->year.'-04-20 15:00', 'Europe/Zurich')]);
        $this->at('05-02');
        $this->assertSame(Referrals::OVERDUE, $this->state());
        $this->assertSame([1, 0], [$this->overview()['open'], $this->overview()['late']]);

        // auch eine erst geplante Überweisung lässt sich nicht als erfolgt eintragen
        $this->at('04-29');
        $this->signIn('school_head');
        $this->put($this->url(), ['lock_version' => 0, 'referred_on' => $this->year.'-04-30', 'referral_responsible' => 'primary_head'])->assertSessionHasErrors('referred_on');
        $this->assertSame(0, PlacementDecision::query()->where('stage', 3)->count());
        $this->assertSame(Referrals::SOON, $this->state());
    }

    public function test_offene_uebergabe_auf_der_seite_bis_zur_verspaeteten_bestaetigung(): void
    {
        $this->case($this->student);
        $this->at('05-04');
        $head = $this->signIn('school_head');
        $page = '/verwaltung/einschulungen/'.$this->round->id.'/schulpflege';
        $this->get($page)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('cases', 1)
            ->where('cases.0.id', $this->student->id)
            ->where('cases.0.current_step', 'referral')
            ->where('cases.0.referral.state', Referrals::OVERDUE)
            ->where('referrals.open', 1)
            ->where('referrals.late', 0));

        $this->put($this->url(), ['lock_version' => 0, 'referred_on' => $this->year.'-05-03', 'referral_responsible' => 'on_behalf'])->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('cases', 1)
            ->where('cases.0.current_step', fn (?string $step): bool => $step !== 'referral')
            ->where('cases.0.referral.state', Referrals::LATE)
            ->where('cases.0.board.referral_responsible_label', 'Schulverwaltung im Auftrag der Schulleitung')
            ->where('cases.0.board.referral_recorded_on', $this->year.'-05-04')
            ->where('referrals.open', 0)
            ->where('referrals.late', 1));
        $this->assertStringNotContainsString('Überweisung an die Schulpflege offen', (string) $this->task($head)['reason']);

        // auch nach dem Entscheid der Schulpflege bleibt die Verspätung sichtbar
        PlacementDecision::query()->where('stage', 3)->firstOrFail()->forceFill(['decided_on' => $this->year.'-05-20'])->save();
        $this->assertSame(Referrals::LATE, $this->state());
        $this->assertSame(1, $this->overview()['late']);
    }
}
