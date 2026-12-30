<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Signature\DigitalSignature;
use App\Support\RegistrySettings;
use App\Support\SchoolHolidays;
use App\Transition\Form\TransitionFormService;
use App\Transition\ParentConsent;
use App\Transition\Process\BoardDecisionService;
use App\Transition\ReadLog;
use App\Transition\ReopenReason;
use App\Transition\RoundStatus;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Prozess nach VSA (#66, U28–U30, U34, U35, U38): Terminplan, Schulpflege der Sekundarstufe, Rekurs, Stände,
 * Gespräch voraussichtliche Zuteilung und Korrespondenzweg. Nur erfundene Daten.
 */
final class TransitionProcessTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
        // Termine relativ zu heute: ohne die Vorgabe der Ferien (#562), sonst hängen die Meldungen vom Datum ab
        app(Settings::class)->set([SchoolHolidays::SETTING => '']);
        // feste Fristen: die Hinweise zur Reihenfolge hängen davon ab
        $this->round->forceFill(['second_submission_due_on' => null])->save();
        $this->round->refresh();
    }

    /** Abgeschlossenes Formular; ZE1 nicht einverstanden und ZE2 wie angegeben («Schulpflegeentscheid verlangt»). */
    private function submitted(TransitionStudent $student, string $second = 'disagreed'): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $student->id])
            ->forceFill(['submitted_at' => now()->subDays(40), 'special_needs_completed_at' => now()->subDays(41)])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B',
            'parent_consent' => ParentConsent::Disagreed->value,
        ]);
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'B',
            'parent_consent' => $second,
        ]);
    }

    private function boardUrl(string $part = 'schulpflege'): string
    {
        return '/verwaltung/kinder/'.$this->student->id.'/'.$part;
    }

    private function version(): int
    {
        return (int) PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->value('lock_version');
    }

    private function day(int $daysAgo): string
    {
        return now()->subDays($daysAgo)->toDateString();
    }

    // ── Terminplan (U28) ─────────────────────────────────────────────────────────────────────────────────────────

    public function test_terminplan_speichert_und_meldet_reihenfolge_nur_als_hinweis(): void
    {
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/terminplan';
        $dates = [
            'info_event_on' => now()->subMonths(2)->toDateString(),
            'preliminary_talk_due_on' => now()->subMonth()->toDateString(),
            'assessment_due_on' => now()->toDateString(),
            // Promotionssitzung vor der Frist ZE1: erlaubt, aber mit Hinweis
            'board_meeting_on' => now()->addMonth()->toDateString(),
            'effective_on' => now()->addMonths(8)->toDateString(),
        ];

        $this->signIn('reader');
        $this->put($url, $dates + ['lock_version' => $this->round->lock_version])->assertForbidden();

        $this->signIn('editor');
        $this->put($url, $dates + ['lock_version' => $this->round->lock_version])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'Bitte Reihenfolge prüfen'));
        $round = $this->round->refresh();
        $this->assertSame($dates['board_meeting_on'], $round->board_meeting_on?->toDateString());
        $this->assertSame($dates['effective_on'], $round->effective_on?->toDateString());

        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.schedule.board_meeting_on', $dates['board_meeting_on'])
            ->where('round.schedule_hints', fn ($hints): bool => collect($hints)->contains(fn ($hint): bool => str_contains((string) $hint, 'Promotionssitzung'))));

        // veralteter Stand
        $this->put($url, $dates + ['lock_version' => 0])->assertSessionHasErrors('lock_version');
        // abgeschlossene Einschulung: nur lesen
        $round->forceFill(['status' => RoundStatus::Closed->value, 'closed_at' => now()])->save();
        $this->put($url, $dates + ['lock_version' => $round->refresh()->lock_version])->assertSessionHasErrors();
    }

    public function test_terminplan_in_richtiger_reihenfolge_ohne_hinweis(): void
    {
        $this->signIn('editor');
        $this->put('/verwaltung/einschulungen/'.$this->round->id.'/terminplan', [
            'lock_version' => $this->round->lock_version,
            'info_event_on' => now()->subMonths(3)->subDay()->nextWeekday()->toDateString(),   // Werktag (#335)
            'board_meeting_on' => now()->addMonths(3)->subDay()->nextWeekday()->toDateString(),
        ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Terminplan gespeichert.');
    }

    // ── Schulpflege und Rekurs (U29, U38): Rechte ────────────────────────────────────────────────────────────────

    public function test_schulpflege_und_rekurs_nur_mit_recht_board_write(): void
    {
        $this->submitted($this->student);
        foreach (['reader', 'editor', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->put($this->boardUrl(), ['lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(10)])->assertForbidden();
            $this->put($this->boardUrl('rekurs'), ['lock_version' => 0, 'appeal_filed_on' => $this->day(1)])->assertForbidden();
        }
        $this->assertFalse(BoardDecisionService::exists($this->student));
    }

    public function test_schulpflege_verlangt_frischen_zweiten_faktor(): void
    {
        $this->submitted($this->student);
        $this->signIn('school_head');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(61)->getTimestamp()]);
        $this->put($this->boardUrl(), ['lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(10)])->assertRedirect('/admin/bestaetigen');
        $this->assertFalse(BoardDecisionService::exists($this->student));
    }

    // ── Schulpflege: Ablauf, Stand, Zuteilung ────────────────────────────────────────────────────────────────────

    public function test_ueberweisen_entscheiden_eroeffnen_mit_stand_und_zuteilung(): void
    {
        $this->submitted($this->student);
        $this->signIn('school_head');
        $show = '/verwaltung/kinder/'.$this->student->id;
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('status', 'school_board')->where('board.referred_on', null)->where('placement', null));

        $this->put($this->boardUrl(), ['lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30)])->assertSessionHasNoErrors();
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('status', 'board_referred')
            ->where('status_label', 'An die Schulpflege überwiesen'));

        // Entscheid vor der Überweisung, Abteilung ohne Datum, Geschäftsnummer mit Komma: abgelehnt
        $this->put($this->boardUrl(), ['lock_version' => $this->version(), 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'decided_on' => $this->day(31), 'division' => 'C'])
            ->assertSessionHasErrors('decided_on');
        $this->put($this->boardUrl(), ['lock_version' => $this->version(), 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'division' => 'C'])
            ->assertSessionHasErrors('decided_on');
        $this->put($this->boardUrl(), ['lock_version' => $this->version(), 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'decided_on' => $this->day(10), 'division' => 'C', 'decision_reference' => 'Muster, Erika'])
            ->assertSessionHasErrors('decision_reference');
        // Eröffnung ohne Entscheid
        $this->put($this->boardUrl(), ['lock_version' => $this->version(), 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'notified_on' => $this->day(5)])
            ->assertSessionHasErrors('notified_on');

        $this->put($this->boardUrl(), [
            'lock_version' => $this->version(), 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'decided_on' => $this->day(10), 'division' => 'C',
            'decision_reference' => 'SP-2027/014', 'hearing_absence' => 'waived',
        ])->assertSessionHasNoErrors();
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('status', 'board_decided')
            ->where('placement', 'Abteilung C – Entscheid der Schulpflege')
            ->where('board.division', 'C')->where('board.decision_reference', 'SP-2027/014'));

        $this->put($this->boardUrl(), [
            'lock_version' => $this->version(), 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'decided_on' => $this->day(10), 'division' => 'C',
            'decision_reference' => 'SP-2027/014', 'notified_on' => $this->day(8),
        ])->assertSessionHasNoErrors();
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('status', 'board_notified'));

        // Abteilung und Geschäftsnummer verschlüsselt (Auflagen 195, 196)
        $raw = (array) DB::table('placement_decisions')->where('transition_student_id', $this->student->id)->where('stage', 3)->first();
        $this->assertSame('C', Crypt::decryptString((string) $raw['division']));
        $this->assertSame('SP-2027/014', Crypt::decryptString((string) $raw['decision_reference']));
        // Sicherheitsprotokoll nur mit IDs
        $event = DB::table('security_events')->where('action', 'placement.board_recorded')->orderByDesc('occurred_at')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString($this->student->id, (string) $event->details);
        $this->assertStringNotContainsString('SP-2027', (string) $event->details);
        $this->assertStringNotContainsString('"C"', (string) $event->details);
    }

    public function test_schulpflege_nur_wenn_ze2_nicht_einverstanden(): void
    {
        $this->submitted($this->student, ParentConsent::Agreed->value);
        $this->signIn('admin');
        $this->put($this->boardUrl(), ['lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(10)])
            ->assertSessionHasErrors(['board' => BoardDecisionService::NOT_ELIGIBLE]);
        $this->assertFalse(BoardDecisionService::exists($this->student));
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('board', null)->where('placement', 'Abteilung B – Zuteilungsentscheid 2'));
    }

    public function test_schulpflege_auch_nach_abschluss_der_einschulung(): void
    {
        $this->submitted($this->student);
        $this->round->forceFill(['status' => RoundStatus::Closed->value, 'closed_at' => now()])->save();
        $this->signIn('admin');
        $this->put($this->boardUrl(), ['lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(10)])->assertSessionHasNoErrors();
        $this->assertTrue(BoardDecisionService::exists($this->student));
    }

    public function test_veralteter_stand_wird_gemeldet(): void
    {
        $this->submitted($this->student);
        $this->signIn('admin');
        $this->put($this->boardUrl(), ['lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(10)])->assertSessionHasNoErrors();
        // zweites Fenster mit Stand 0
        $this->put($this->boardUrl(), ['lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(9)])
            ->assertSessionHasErrors(['lock_version' => BoardDecisionService::STALE]);
        $this->assertSame($this->day(10), PlacementDecision::query()->where('stage', 3)->firstOrFail()->referred_on?->toDateString());
    }

    // ── Rekurs (U38) ─────────────────────────────────────────────────────────────────────────────────────────────

    public function test_rekurs_geaendert_gilt_als_zuteilung(): void
    {
        $this->submitted($this->student);
        $this->signIn('admin');
        $show = '/verwaltung/kinder/'.$this->student->id;
        $this->put($this->boardUrl(), ['lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30)])->assertSessionHasNoErrors();
        // Rekurs erst nach dem Entscheid
        $this->put($this->boardUrl('rekurs'), ['lock_version' => $this->version(), 'appeal_filed_on' => $this->day(5)])
            ->assertSessionHasErrors('appeal_filed_on');

        $this->put($this->boardUrl(), ['lock_version' => $this->version(), 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'decided_on' => $this->day(20), 'division' => 'C', 'notified_on' => $this->day(18), 'hearing_absence' => 'waived'])
            ->assertSessionHasNoErrors();
        $this->put($this->boardUrl('rekurs'), ['lock_version' => $this->version(), 'appeal_filed_on' => $this->day(10)])->assertSessionHasNoErrors();
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('status', 'appeal_pending')
            ->where('status_label', 'Rekurs hängig')->where('placement', 'Abteilung C – Entscheid der Schulpflege'));

        // «geändert» verlangt eine neue, andere Abteilung
        $base = ['lock_version' => $this->version(), 'appeal_filed_on' => $this->day(10), 'appeal_decided_on' => $this->day(2), 'appeal_outcome' => 'changed'];
        $this->put($this->boardUrl('rekurs'), $base)->assertSessionHasErrors('appeal_division');
        $this->put($this->boardUrl('rekurs'), $base + ['appeal_division' => 'C'])->assertSessionHasErrors('appeal_division');
        $this->put($this->boardUrl('rekurs'), ['appeal_outcome' => 'aufgehoben'] + $base + ['appeal_division' => 'B'])->assertSessionHasErrors('appeal_outcome');

        $this->put($this->boardUrl('rekurs'), $base + ['appeal_division' => 'B', 'appeal_reference' => 'BR-27-3'])->assertSessionHasNoErrors();
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('status', 'appeal_decided')
            ->where('placement', 'Abteilung B – Rekursentscheid')
            ->where('board.appeal_outcome', 'changed')->where('board.appeal_division', 'B'));

        $raw = (array) DB::table('placement_decisions')->where('stage', 3)->first();
        foreach (['appeal_outcome' => 'changed', 'appeal_division' => 'B', 'appeal_reference' => 'BR-27-3'] as $column => $plain) {
            $this->assertNotSame($plain, $raw[$column], "Spalte {$column} im Klartext");
            $this->assertSame($plain, Crypt::decryptString((string) $raw[$column]));
        }
        $this->assertTrue(DB::table('security_events')->where('action', 'placement.appeal_recorded')->exists());
    }

    public function test_rekurs_bestaetigt_laesst_entscheid_der_schulpflege(): void
    {
        $this->submitted($this->student);
        $this->signIn('school_head');
        $this->put($this->boardUrl(), ['lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'decided_on' => $this->day(20), 'division' => 'A', 'hearing_absence' => 'waived'])
            ->assertSessionHasNoErrors();
        // neue Abteilung wird bei «bestätigt» nicht gespeichert
        $this->put($this->boardUrl('rekurs'), [
            'lock_version' => $this->version(), 'appeal_filed_on' => $this->day(15), 'appeal_decided_on' => $this->day(3),
            'appeal_outcome' => 'confirmed', 'appeal_division' => 'C',
        ])->assertSessionHasNoErrors();
        $board = PlacementDecision::query()->where('stage', 3)->firstOrFail();
        $this->assertNull($board->appeal_division);
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('placement', 'Abteilung A – Entscheid der Schulpflege')
            ->where('board.appeal_outcome_label', 'Entscheid der Schulpflege bestätigt'));
    }

    // ── Sichtbarkeit (Auflage 196) ───────────────────────────────────────────────────────────────────────────────

    public function test_ohne_read_sensitive_neutraler_stand_auch_bei_rekurs(): void
    {
        $this->submitted($this->student);
        app(BoardDecisionService::class)->recordBoard($this->student, [
            'referral_responsible' => 'primary_head', 'referred_on' => $this->day(30), 'decided_on' => $this->day(20), 'division' => 'C', 'decision_reference' => 'SP-1', 'notified_on' => $this->day(19), 'hearing_absence' => 'waived',
        ], 0);
        app(BoardDecisionService::class)->recordAppeal($this->student, [
            'appeal_filed_on' => $this->day(10), 'appeal_decided_on' => null, 'appeal_outcome' => null, 'appeal_division' => null, 'appeal_reference' => null,
        ], $this->version());

        foreach (['reader', 'editor', 'special_needs', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/klassen/'.$this->class->id)->assertInertia(fn (AssertableInertia $page) => $page
                ->where('with_placement', false)
                ->where('students', fn ($students): bool => collect($students)->every(fn ($s): bool => $s['placement'] === null
                    && in_array($s['status'], ['open', 'draft', 'submitted'], true))));
            $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
                ->where('status', 'submitted')->where('status_label', 'Abgeschlossen')
                ->where('board', null)->where('placement', null)->where('preliminary_talk_on', null));
        }

        $before = DB::table('security_events')->where('action', ReadLog::ACTION)->count();
        $this->signIn('admin');
        $this->get('/verwaltung/klassen/'.$this->class->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('with_placement', true)
            ->where('students', fn ($students): bool => collect($students)->contains(fn ($s): bool => $s['status'] === 'appeal_pending'
                && $s['placement'] === 'Abteilung C – Entscheid der Schulpflege')));
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('status', 'appeal_pending')->where('board.decision_reference', 'SP-1'));
        // Liste und Detail protokolliert
        $this->assertSame($before + 2, DB::table('security_events')->where('action', ReadLog::ACTION)->count());
    }

    // ── Wiederöffnen und Abschliessen lassen die Stufe 3 unverändert (Plan P8) ────────────────────────────────────

    public function test_wiederoeffnen_gesperrt_sobald_stufe_3_besteht(): void
    {
        $this->submitted($this->student);
        app(BoardDecisionService::class)->recordBoard($this->student, [
            'referral_responsible' => 'primary_head', 'referred_on' => $this->day(5), 'decided_on' => null, 'division' => null, 'decision_reference' => null, 'notified_on' => null,
        ], 0);

        // ohne read_sensitive ohne Hinweis auf die Schulpflege
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])
            ->assertSessionHasErrors(['reason' => 'Dieses Formular lässt sich nicht mehr wieder öffnen. Bitte wenden Sie sich an die Schulleitung.']);
        $this->signIn('admin');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])
            ->assertSessionHasErrors(['reason' => TransitionFormService::REOPEN_BOARD]);

        $this->assertNotNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('submitted_at'));
        $this->assertSame($this->day(5), PlacementDecision::query()->where('stage', 3)->firstOrFail()->referred_on?->toDateString());
    }

    public function test_abschliessen_und_wiederoeffnen_wirken_nur_auf_ze1_und_ze2(): void
    {
        $this->submitted($this->student);
        $board = PlacementDecision::query()->create(['transition_student_id' => $this->student->id, 'stage' => 3]);
        $board->forceFill(['status' => 'signed_received', 'referred_on' => $this->day(3)])->save();
        $before = $board->refresh()->only(['status', 'submitted_at', 'lock_version', 'updated_at']);

        // Wiederöffnen lehnt ab, Stufe 3 bleibt
        try {
            app(TransitionFormService::class)->reopen($this->student->refresh(), ReopenReason::Other);
            $this->fail('Wiederöffnen trotz Stufe 3');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame(TransitionFormService::REOPEN_BOARD, $e->getMessage());
        }

        // Abschliessen: Formular künstlich offen, Stufe 3 bleibt unverändert
        $form = TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail();
        $form->forceFill(['submitted_at' => null, 'preliminary_talk_planned_on' => $this->day(10), 'preliminary_talk_shared_at' => now()])->save();
        // gültige erfundene AHV-Nummer: eine falsche Prüfziffer (Fixture) sperrt den Abschluss (#161)
        $this->student->forceFill(['personal_data_reviewed_at' => now(), 'social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()])->save();
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1]);
        app(TransitionFormService::class)->submit($this->student->refresh(), $form->refresh()->lock_version);
        // geplantes Standortgespräch (#744): entfällt mit dem Abschluss
        $this->assertSame([null, null], [$form->refresh()->preliminary_talk_planned_on, $form->preliminary_talk_shared_at]);

        $this->assertEquals($before, $board->refresh()->only(['status', 'submitted_at', 'lock_version', 'updated_at']));
        $this->assertSame(2, PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('status', 'submitted')->count());
    }

    // ── Klassenlehrperson: Gespräch voraussichtliche Zuteilung (U34), Korrespondenzweg (U35) ─────────────────────

    /** @return array<string, mixed> */
    private function payload(array $ze1 = [], array $extra = []): array
    {
        return [
            'lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id)),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12',
                'nationality_code' => 'CH', 'first_language_code' => 'de', 'street_address' => 'Musterweg 1', 'postal_code' => '8000',
                'locality' => 'Beispielstadt', 'phone' => '', 'reviewed' => true,
            ],
            'guardians' => ['1' => ['relationship_type' => 'mother', 'last_name' => 'Bärtschi', 'first_name' => 'Erika', 'email' => '', 'mobile_phone' => '']],
            'ze1' => $ze1 + [
                'division' => 'B', 'is_registered_gymnasium' => false, 'is_registered_private_school' => false,
                'conversation_held_on' => now()->toDateString(), 'conversation_place' => 'Beispielhausen', 'parent_consent' => 'agreed',
            ],
            'ze2' => [],
            'remarks' => ['remarks' => ''],
        ] + $extra;
    }

    public function test_verzicht_ohne_gespraechsdatum_und_gespraech_voraussichtliche_zuteilung(): void
    {
        app(Settings::class)->set([RegistrySettings::DIGITAL_SIGNATURE => DigitalSignature::DEEPSIGN], null);
        $this->student->municipality()->sole()->forceFill(['talk_waiver_allowed' => true])->save();
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        // Datum in der Zukunft abgelehnt, unbekannte Art abgelehnt
        $this->put($url, $this->payload([], ['preliminary_talk_on' => now()->addDay()->toDateString()]))->assertSessionHasErrors('preliminary_talk_on');
        $this->put($url, $this->payload(['conversation_mode' => 'telefon']))->assertSessionHasErrors('ze1.conversation_mode');

        // Verzicht auf das Gespräch: mitgesendetes Datum und Ort werden nicht gespeichert
        $this->put($url, $this->payload(['conversation_mode' => 'waived'], ['preliminary_talk_on' => $this->day(20)]))->assertSessionHasNoErrors();
        $first = PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->firstOrFail();
        $this->assertSame('waived', $first->conversation_mode);
        $this->assertNull($first->conversation_held_on);
        $this->assertNull($first->conversation_place);
        $this->assertSame($this->day(20), TransitionForm::query()->where('transition_student_id', $this->student->id)->firstOrFail()->preliminary_talk_on?->toDateString());

        $missing = app(TransitionFormService::class)->missing(TransitionStudent::query()->with(['form', 'placementDecisions'])->findOrFail($this->student->id));
        $this->assertArrayNotHasKey('ze1.conversation_held_on', $missing);
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ze1.conversation_mode', 'waived')->where('preliminary_talk_on', $this->day(20))
            ->where('student.preliminary_talk_due_on', null));
        // Terminplan gesetzt: Datum statt «Mitte Februar»
        $this->round->forceFill(['preliminary_talk_due_on' => '2027-02-15'])->save();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('student.preliminary_talk_due_on', '2027-02-15'));

        // zurück zum Gespräch: Datum ist wieder Pflicht
        $this->put($url, $this->payload(['conversation_mode' => 'in_person', 'conversation_held_on' => '']))->assertSessionHasNoErrors();
        $missing = app(TransitionFormService::class)->missing(TransitionStudent::query()->with(['form', 'placementDecisions'])->findOrFail($this->student->id));
        $this->assertArrayHasKey('ze1.conversation_held_on', $missing);

        // ohne Angabe gilt ein Gesprächsdatum als «im Gespräch»
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $this->assertSame('in_person', PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->value('conversation_mode'));

        // Schlüssel fehlt im Request: gewählter Verzicht auf das Gespräch bleibt, mitgesendetes Datum wird nicht gespeichert
        $this->put($url, $this->payload(['conversation_mode' => 'waived']))->assertSessionHasNoErrors();
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $first = PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->firstOrFail();
        $this->assertSame('waived', $first->conversation_mode);
        $this->assertNull($first->conversation_held_on);
        $this->assertNull($first->conversation_place);
        // leere Angabe im Request: gilt mit Gesprächsdatum wieder als «im Gespräch»
        $this->put($url, $this->payload(['conversation_mode' => '']))->assertSessionHasNoErrors();
        $this->assertSame('in_person', PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->value('conversation_mode'));
    }

    public function test_verwaltung_sieht_korrespondenzweg_und_gespraechsdatum_nur_mit_recht(): void
    {
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id, 'preliminary_talk_on' => $this->day(40)])
            ->forceFill(['submitted_at' => now()->subDays(2)])->save();
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 1, 'division' => 'A', 'parent_consent' => 'agreed',
            'conversation_held_on' => null, 'conversation_mode' => 'correspondence',
        ]);
        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('decisions.0.by_correspondence', true)
            ->where('preliminary_talk_on', $this->day(40))
            ->where('placement', 'Abteilung A – Zuteilungsentscheid 1')
            ->where('board', null));
        $this->signIn('editor');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('decisions', null)->where('preliminary_talk_on', null)->where('placement', null));
    }

    public function test_stufe_3_aendert_nichts_an_runden_ohne_schulpflege(): void
    {
        // Liste der Einschulung bleibt ohne Inhalte, auch mit Stufe 3
        $this->submitted($this->student);
        app(BoardDecisionService::class)->recordBoard($this->student, [
            'referral_responsible' => 'primary_head', 'referred_on' => $this->day(5), 'decided_on' => null, 'division' => null, 'decision_reference' => null, 'notified_on' => null,
        ], 0);
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/klassen')->assertOk();
        $this->assertSame(1, TransitionRound::query()->count());
    }
}
