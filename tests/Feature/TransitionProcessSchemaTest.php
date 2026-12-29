<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Process\EffectivePlacement;
use App\Transition\Process\RoundSchedule;
use App\Transition\Process\StudentStage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Prozess nach VSA (#66): CHECK-Regeln und Rückbau der Migrationen 2026_12_08_0301xx–0304xx sowie die berechneten
 * Stände (StudentStage), die massgebende Zuteilung (EffectivePlacement) und die Hinweise des Terminplans
 * (RoundSchedule) ohne Datenbank. Nur erfundene Daten.
 */
final class TransitionProcessSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const BOARD_MIGRATION = 'database/migrations/2026_12_08_030400_add_board_decision_to_placement_decisions.php';

    /** Zeile direkt in die Tabelle (an Modell und Validierung vorbei), damit die Datenbank selbst prüft. */
    private function insert(array $values): void
    {
        $student = TransitionStudent::factory()->create();
        DB::table('placement_decisions')->insert($values + [
            'id' => (string) Str::uuid7(),
            'organization_id' => $student->organization_id,
            'transition_student_id' => $student->id,
            'status' => 'draft',
            'lock_version' => 0,
        ]);
    }

    private function assertRejected(array $values): void
    {
        try {
            // eigener Sicherungspunkt: PostgreSQL bricht sonst die ganze Testtransaktion ab
            DB::transaction(fn () => $this->insert($values));
            $this->fail('CHECK hat nicht gegriffen: '.json_encode($values));
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_check_regeln_der_stufe_3_und_des_korrespondenzwegs(): void
    {
        // zulässig
        $this->insert(['stage' => 3, 'referred_on' => '2027-04-30', 'decided_on' => '2027-06-02', 'notified_on' => '2027-06-09',
            'appeal_filed_on' => '2027-06-20', 'appeal_decided_on' => '2027-07-10']);
        $this->insert(['stage' => 1, 'conversation_mode' => 'correspondence']);
        $this->insert(['stage' => 1, 'conversation_mode' => 'in_person', 'conversation_held_on' => '2027-03-01']);
        $this->assertSame(3, DB::table('placement_decisions')->count());

        // Stufe ausserhalb 1–3
        $this->assertRejected(['stage' => 4]);
        // Spalten der Stufe 3 nur bei stage = 3
        $this->assertRejected(['stage' => 2, 'referred_on' => '2027-04-30']);
        $this->assertRejected(['stage' => 1, 'decision_reference' => 'x']);
        // Reihenfolge der Daten
        $this->assertRejected(['stage' => 3, 'referred_on' => '2027-06-02', 'decided_on' => '2027-04-30']);
        $this->assertRejected(['stage' => 3, 'referred_on' => '2027-04-30', 'notified_on' => '2027-06-09']);
        $this->assertRejected(['stage' => 3, 'decided_on' => '2027-06-02', 'notified_on' => '2027-06-01']);
        $this->assertRejected(['stage' => 3, 'decided_on' => '2027-06-02', 'appeal_filed_on' => '2027-06-01']);
        $this->assertRejected(['stage' => 3, 'decided_on' => '2027-06-02', 'appeal_decided_on' => '2027-07-01']);
        $this->assertRejected(['stage' => 3, 'decided_on' => '2027-06-02', 'appeal_filed_on' => '2027-06-20', 'appeal_decided_on' => '2027-06-19']);
        // Korrespondenzweg: nur Stufe 1, ohne Gesprächsdatum, nur bekannte Werte
        $this->assertRejected(['stage' => 2, 'conversation_mode' => 'in_person']);
        $this->assertRejected(['stage' => 1, 'conversation_mode' => 'correspondence', 'conversation_held_on' => '2027-03-01']);
        $this->assertRejected(['stage' => 1, 'conversation_mode' => 'waived', 'conversation_held_on' => '2027-03-01']);
        $this->assertRejected(['stage' => 1, 'conversation_mode' => 'waived', 'guardians_present' => '1']);
        $this->assertRejected(['stage' => 1, 'conversation_mode' => 'telefon']);
    }

    public function test_gleicher_tag_ist_zulaessig_ueber_eloquent_und_query_builder(): void
    {
        // Eloquent (date-Cast) speichert unter SQLite «Y-m-d H:i:s», der Query Builder hier «Y-m-d»: gleicher Tag zulässig
        $columns = ['referred_on', 'decided_on', 'notified_on', 'appeal_filed_on', 'appeal_decided_on'];
        $sameDay = array_fill_keys($columns, '2027-05-03');
        $decision = PlacementDecision::factory()->create(['stage' => 3, 'status' => 'submitted'] + $sameDay);
        $this->assertSame('2027-05-03', $decision->refresh()->decided_on?->toDateString());

        // gemischt: abwechselnd Query Builder und Eloquent, so dass jedes Paar in beiden Richtungen vorkommt
        foreach ([true, false] as $builderFirst) {
            $row = PlacementDecision::factory()->create(['stage' => 3, 'status' => 'submitted']);
            foreach ($columns as $index => $column) {
                if (($index % 2 === 0) === $builderFirst) {
                    DB::transaction(fn () => DB::table('placement_decisions')->where('id', $row->id)->update([$column => '2027-05-03']));
                    $row->refresh();
                } else {
                    $row->forceFill([$column => '2027-05-03'])->save();
                }
            }
            $this->assertSame('2027-05-03', $row->refresh()->appeal_decided_on?->toDateString());
        }

        // früherer Tag bleibt abgelehnt, auch gemischt
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('placement_decisions')->where('id', $decision->id)->update(['decided_on' => '2027-05-02']));
    }

    public function test_rueckbau_bricht_ab_wenn_stufe_3_besteht(): void
    {
        /** @var Migration $migration */
        $migration = require base_path(self::BOARD_MIGRATION);
        $this->insert(['stage' => 3, 'referred_on' => '2027-04-30']);

        $this->expectException(RuntimeException::class);
        $migration->down();
    }

    public function test_rueckbau_und_wiederaufbau_behalten_daten_und_spalten(): void
    {
        /** @var Migration $migration */
        $migration = require base_path(self::BOARD_MIGRATION);
        $decision = PlacementDecision::factory()->create(['division' => 'A', 'school_head_email' => 'sl@schule.example']);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('placement_decisions', 'appeal_outcome'));
        $this->assertTrue(Schema::hasColumn('placement_decisions', 'conversation_mode'));
        $this->assertRejected(['stage' => 3]);

        $migration->up();
        foreach (['referred_on', 'notified_on', 'decision_reference', 'appeal_filed_on', 'appeal_decided_on', 'appeal_outcome', 'appeal_division', 'appeal_reference', 'school_head_email', 'conversation_mode'] as $column) {
            $this->assertTrue(Schema::hasColumn('placement_decisions', $column), $column);
        }
        $fresh = PlacementDecision::query()->findOrFail($decision->id);
        $this->assertSame('A', $fresh->division);
        $this->assertSame('sl@schule.example', $fresh->school_head_email);
        // eindeutige Stufe je Kind und neue Regeln gelten wieder
        $this->assertRejected(['stage' => 2, 'referred_on' => '2027-04-30']);
        $this->expectException(QueryException::class);
        PlacementDecision::factory()->create(['transition_student_id' => $decision->transition_student_id, 'stage' => 1]);
    }

    public function test_bestehendes_gespraechsdatum_wird_im_gespraech(): void
    {
        $migration = require base_path('database/migrations/2026_12_08_030300_add_conversation_mode_to_placement_decisions.php');
        $with = PlacementDecision::factory()->create(['conversation_held_on' => '2027-02-15']);
        $without = PlacementDecision::factory()->create(['conversation_held_on' => null]);
        // die Anwesenheit (#831) prüft gegen conversation_mode: zuerst die neuere Migration zurück
        $attendance = require base_path('database/migrations/2026_12_29_020100_add_guardians_present_to_placement_decisions.php');
        $waiver = require base_path('database/migrations/2026_12_29_020300_add_talk_waiver.php');
        $waiver->down();
        $attendance->down();
        $migration->down();
        $migration->up();
        $attendance->up();
        $waiver->up();
        $this->assertSame('in_person', DB::table('placement_decisions')->where('id', $with->id)->value('conversation_mode'));
        $this->assertNull(DB::table('placement_decisions')->where('id', $without->id)->value('conversation_mode'));
    }

    // ── Stände und massgebende Zuteilung ohne Datenbank ──────────────────────────────────────────────────────────

    /** @param  array<int, array<string, mixed>>  $decisions  Stufe → Werte */
    private function student(?bool $submitted, array $decisions = []): TransitionStudent
    {
        $student = new TransitionStudent;
        $student->setRelation('form', $submitted === null ? null : (new TransitionForm)->forceFill(['submitted_at' => $submitted ? now() : null]));
        $student->setRelation('placementDecisions', new Collection(array_map(
            fn (int $stage): PlacementDecision => (new PlacementDecision)->forceFill(['stage' => $stage] + $decisions[$stage]),
            array_keys($decisions),
        )));

        return $student;
    }

    public function test_staende_nach_u30(): void
    {
        $disagreed = [1 => ['division' => 'B', 'parent_consent' => 'disagreed'], 2 => ['division' => 'B', 'parent_consent' => 'disagreed']];
        $cases = [
            'open' => $this->student(null),
            'draft' => $this->student(false, [1 => ['division' => 'A']]),
            'agreed_ze1' => $this->student(true, [1 => ['division' => 'A', 'parent_consent' => 'agreed']]),
            'agreed_ze2' => $this->student(true, [1 => ['division' => 'B', 'parent_consent' => 'disagreed'], 2 => ['division' => 'A', 'parent_consent' => 'agreed']]),
            'school_board' => $this->student(true, $disagreed),
            'board_referred' => $this->student(true, $disagreed + [3 => ['referred_on' => '2027-04-30']]),
            'board_decided' => $this->student(true, $disagreed + [3 => ['referred_on' => '2027-04-30', 'decided_on' => '2027-06-02', 'division' => 'C']]),
            'board_notified' => $this->student(true, $disagreed + [3 => ['referred_on' => '2027-04-30', 'decided_on' => '2027-06-02', 'division' => 'C', 'notified_on' => '2027-06-09']]),
            'appeal_pending' => $this->student(true, $disagreed + [3 => ['decided_on' => '2027-06-02', 'division' => 'C', 'appeal_filed_on' => '2027-06-20']]),
            'appeal_decided' => $this->student(true, $disagreed + [3 => ['decided_on' => '2027-06-02', 'division' => 'C', 'appeal_filed_on' => '2027-06-20', 'appeal_decided_on' => '2027-07-10', 'appeal_outcome' => 'confirmed']]),
        ];
        foreach ($cases as $expected => $student) {
            $this->assertSame($expected, StudentStage::of($student, true)->value, $expected);
            // ohne read_sensitive: nur offen, in Arbeit, abgeschlossen – auch kein «Rekurs hängig» (Auflage 196)
            $neutral = StudentStage::of($student, false);
            $this->assertContains($neutral, [StudentStage::Open, StudentStage::Draft, StudentStage::Submitted], $expected);
            $this->assertNotSame('', $neutral->label());
        }
        $this->assertTrue(StudentStage::AppealPending->needsBoard());
        $this->assertFalse(StudentStage::AgreedSecond->needsBoard());
    }

    public function test_massgebende_zuteilung_rekurs_vor_schulpflege_vor_ze2_vor_ze1(): void
    {
        $disagreed = [1 => ['division' => 'B', 'parent_consent' => 'disagreed'], 2 => ['division' => 'B', 'parent_consent' => 'disagreed']];
        $board = ['referred_on' => '2027-04-30', 'decided_on' => '2027-06-02', 'division' => 'C'];

        $this->assertSame('Abteilung A – Zuteilungsentscheid 1', EffectivePlacement::of($this->student(true, [1 => ['division' => 'A', 'parent_consent' => 'agreed']]))?->label());
        // vor dem Abschluss keine Zuteilung
        $this->assertNull(EffectivePlacement::of($this->student(false, [1 => ['division' => 'A', 'parent_consent' => 'agreed']])));
        $this->assertSame('Abteilung A – Zuteilungsentscheid 2', EffectivePlacement::of($this->student(true, [1 => ['division' => 'B', 'parent_consent' => 'disagreed'], 2 => ['division' => 'A', 'parent_consent' => 'agreed']]))?->label());
        // ohne Einigung und ohne Entscheid: keine
        $this->assertNull(EffectivePlacement::of($this->student(true, $disagreed)));
        $this->assertNull(EffectivePlacement::of($this->student(true, $disagreed + [3 => ['referred_on' => '2027-04-30']])));
        $this->assertSame('Abteilung C – Entscheid der Schulpflege', EffectivePlacement::of($this->student(true, $disagreed + [3 => $board]))?->label());
        // Rekurs hängig bzw. bestätigt: Entscheid der Schulpflege gilt
        $this->assertSame(EffectivePlacement::SOURCE_BOARD, EffectivePlacement::of($this->student(true, $disagreed + [3 => $board + ['appeal_filed_on' => '2027-06-20']]))?->source);
        $this->assertSame('C', EffectivePlacement::of($this->student(true, $disagreed + [3 => $board + ['appeal_filed_on' => '2027-06-20', 'appeal_decided_on' => '2027-07-10', 'appeal_outcome' => 'confirmed']]))?->division->value);
        // Rekurs geändert: neue Abteilung gilt
        $changed = EffectivePlacement::of($this->student(true, $disagreed + [3 => $board + ['appeal_filed_on' => '2027-06-20', 'appeal_decided_on' => '2027-07-10', 'appeal_outcome' => 'changed', 'appeal_division' => 'A']]));
        $this->assertSame('Abteilung A – Rekursentscheid', $changed?->label());
        $this->assertSame(EffectivePlacement::SOURCE_APPEAL, $changed?->source);
    }

    public function test_terminplan_hinweise_nicht_blockierend(): void
    {
        $round = (new TransitionRound)->forceFill([
            'info_event_on' => '2026-10-20',
            'preliminary_talk_due_on' => '2027-02-15',
            'assessment_due_on' => '2027-03-15',
            'submission_due_on' => '2027-03-31',
            'second_submission_due_on' => '2027-03-01',
            'board_meeting_on' => '2027-06-02',
            'effective_on' => '2027-08-16',
        ]);
        $hints = RoundSchedule::hints($round);
        $this->assertCount(1, $hints);
        $this->assertStringContainsString('«Frist ZE2» (01.03.2027) liegt vor «Frist ZE1» (31.03.2027)', $hints[0]);

        $round->forceFill(['second_submission_due_on' => '2027-04-30', 'effective_on' => '2027-02-01']);
        $hints = RoundSchedule::hints($round);
        $this->assertCount(1, $hints);
        $this->assertStringContainsString('«Wirksam ab» (01.02.2027) liegt vor «Promotionssitzung der Schulpflege»', $hints[0]);
        $this->assertSame('2027-06-02', RoundSchedule::dates($round)['board_meeting_on']);
    }
}
