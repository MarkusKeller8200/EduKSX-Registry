<?php

namespace Tests\Feature;

use App\Models\PlacementWish;
use App\Models\SecondTalkPlan;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Paket P3 (#114, #115): CHECK-Regeln, zusammengesetzte Fremdschlüssel und Rückbau der Migrationen
 * 2026_12_09_030100 (second_talk_plans), 030200 (placement_wishes) und 030300 (email_dispatches). Nur erfundene Daten.
 */
final class PlacementPlanningSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000b2';

    private const PLANS_MIGRATION = 'database/migrations/2026_12_09_030100_create_second_talk_plans.php';

    private const WISHES_MIGRATION = 'database/migrations/2026_12_09_030200_create_placement_wishes.php';

    private const DISPATCH_MIGRATION = 'database/migrations/2026_12_09_030300_add_second_talk_notice_to_email_dispatches.php';

    private const LATER_DISPATCH_MIGRATION = 'database/migrations/2026_12_13_080200_add_hearing_invitation_to_email_dispatches.php';

    /** noch spätere Erweiterung des CHECK (#205, PDF an die Eltern) */
    private const LATEST_DISPATCH_MIGRATION = 'database/migrations/2026_12_14_060100_add_decision_pdf_parents_to_email_dispatches.php';

    private const PARENT_ACCESS_DISPATCH_MIGRATION = 'database/migrations/2026_12_16_030600_add_parent_access_to_email_dispatches.php';

    /** Erweiterung um Anfrage und Einladung zum Zweitgespräch (#229, #230) */
    private const ZWEITGESPRAECH_DISPATCH_MIGRATION = 'database/migrations/2026_12_16_020200_add_second_talk_request_to_email_dispatches.php';

    /** @param  array<string, mixed>  $values */
    private function insert(string $table, array $values, ?TransitionStudent $student = null): void
    {
        $student ??= TransitionStudent::factory()->create();
        $base = $table === 'second_talk_plans'
            ? ['secondary_teacher_name' => 'Erfundene Lehrperson', 'secondary_teacher_email' => 'verschluesselt', 'lock_version' => 1]
            : ['kind' => 'class', 'content' => 'verschluesselt', 'outcome' => 'open', 'lock_version' => 0, 'transition_round_id' => $student->transition_round_id];
        DB::table($table)->insert($values + $base + [
            'id' => (string) Str::uuid7(),
            'organization_id' => $student->organization_id,
            'transition_student_id' => $student->id,
        ]);
    }

    /** @param  array<string, mixed>  $values */
    private function assertRejected(string $table, array $values, ?TransitionStudent $student = null): void
    {
        try {
            // eigener Sicherungspunkt: PostgreSQL bricht sonst die ganze Testtransaktion ab
            DB::transaction(fn () => $this->insert($table, $values, $student));
            $this->fail('CHECK hat nicht gegriffen: '.json_encode($values));
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_check_regeln_der_planung(): void
    {
        $this->insert('second_talk_plans', ['place' => 'Schulhaus Beispiel', 'notified_at' => now(), 'notified_version' => 1]);
        $this->insert('second_talk_plans', []);
        $this->assertSame(2, DB::table('second_talk_plans')->count());

        $this->assertRejected('second_talk_plans', ['secondary_teacher_name' => '']);
        $this->assertRejected('second_talk_plans', ['secondary_teacher_name' => str_repeat('x', 201)]);
        $this->assertRejected('second_talk_plans', ['place' => '']);
        $this->assertRejected('second_talk_plans', ['notified_at' => now()]);
        $this->assertRejected('second_talk_plans', ['notified_version' => 1]);
        $this->assertRejected('second_talk_plans', ['notified_at' => now(), 'notified_version' => 2]);
        $this->assertRejected('second_talk_plans', ['lock_version' => -1]);
        // eine Planung je Kind
        $student = TransitionStudent::factory()->create();
        $this->insert('second_talk_plans', [], $student);
        $this->assertRejected('second_talk_plans', [], $student);
    }

    public function test_check_regeln_der_wuensche(): void
    {
        $this->insert('placement_wishes', ['kind' => 'school_house']);
        $this->insert('placement_wishes', ['kind' => 'companion', 'outcome' => 'not_considered', 'outcome_reason' => 'verschluesselt']);
        $this->assertSame(2, DB::table('placement_wishes')->count());

        $this->assertRejected('placement_wishes', ['kind' => 'health']);
        $this->assertRejected('placement_wishes', ['outcome' => 'rejected']);
        $this->assertRejected('placement_wishes', ['outcome' => 'open', 'outcome_reason' => 'verschluesselt']);
        $this->assertRejected('placement_wishes', ['lock_version' => -1]);
    }

    public function test_zusammengesetzter_fremdschluessel_verhindert_verweis_ueber_die_organisation(): void
    {
        $student = TransitionStudent::factory()->create();
        foreach (['second_talk_plans', 'placement_wishes'] as $table) {
            try {
                DB::transaction(fn () => $this->insert($table, ['organization_id' => self::OTHER_ORGANIZATION], $student));
                $this->fail("Fremdschlüssel {$table} hat nicht gegriffen");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_loeschen_des_kindes_loescht_planung_und_wuensche(): void
    {
        $plan = SecondTalkPlan::factory()->create();
        PlacementWish::factory()->create(['transition_student_id' => $plan->transition_student_id]);
        TransitionStudent::query()->whereKey($plan->transition_student_id)->delete();
        $this->assertSame(0, DB::table('second_talk_plans')->count());
        $this->assertSame(0, DB::table('placement_wishes')->count());
    }

    public function test_rueckbau_bricht_ab_solange_daten_bestehen(): void
    {
        /** @var Migration $plans */
        $plans = require base_path(self::PLANS_MIGRATION);
        /** @var Migration $wishes */
        $wishes = require base_path(self::WISHES_MIGRATION);
        $plan = SecondTalkPlan::factory()->create();
        $wish = PlacementWish::factory()->create();

        foreach ([$wishes, $plans] as $migration) {
            try {
                $migration->down();
                $this->fail('Rückbau trotz bestehender Zeilen');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertTrue(Schema::hasTable('second_talk_plans'));
        $this->assertTrue(Schema::hasTable('placement_wishes'));

        $wish->delete();
        $plan->delete();
        $wishes->down();
        $plans->down();
        $this->assertFalse(Schema::hasTable('placement_wishes'));
        $this->assertFalse(Schema::hasTable('second_talk_plans'));
        $plans->up();
        $wishes->up();
        $this->assertTrue(Schema::hasTable('second_talk_plans'));
        $this->assertTrue(Schema::hasTable('placement_wishes'));
    }

    public function test_loeschen_des_kontos_leert_erfasst_von(): void
    {
        $user = User::factory()->create();
        $wish = PlacementWish::factory()->create();
        $wish->forceFill(['created_by_id' => $user->id])->save();
        $this->assertFalse($wish->isFillable('created_by_id'));

        $user->delete();
        $this->assertNull(DB::table('placement_wishes')->where('id', $wish->id)->value('created_by_id'));
        $this->assertSame(1, DB::table('placement_wishes')->count());
    }

    public function test_versandprotokoll_erlaubt_mitteilung_zweites_gespraech_und_rueckbau(): void
    {
        $round = TransitionRound::factory()->create();
        $row = fn (string $type): array => [
            'id' => (string) Str::uuid7(), 'organization_id' => $round->organization_id, 'transition_round_id' => $round->id,
            'message_type' => $type, 'recipient_email' => 'klp.beispiel@example.org', 'status' => 'sent',
        ];
        DB::table('email_dispatches')->insert($row('second_talk_notice'));
        try {
            DB::transaction(fn () => DB::table('email_dispatches')->insert($row('newsletter')));
            $this->fail('CHECK message_type hat nicht gegriffen');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // spätere Erweiterungen des CHECK (#205 PDF an die Eltern, #203 Einladung zum Gesprächstermin) zuerst zurücknehmen
        /** @var Migration $parentAccess Elternzugang (#224) */
        $parentAccess = require base_path(self::PARENT_ACCESS_DISPATCH_MIGRATION);
        // Terminbestätigung (#292) baut auf dem CHECK des Elternzugangs auf: zuerst zurück
        // Erinnerung Unterschriften (#326) baut auf der Terminbestätigung auf: zuerst zurück
        // Einmalcode des Elternzugangs (#322) baut auf der Erinnerung auf: zuerst zurück
        // Hinweis auf neue Elternadressen (#723) baut darauf auf: zuerst zurück
        // Einladung einer zweiten Person (#846) baut darauf auf: zuerst zurück
        (require base_path('database/migrations/2026_12_28_101200_add_person_invitations_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_28_100500_add_parent_new_address_to_email_dispatches.php'))->down();
        // Mails zum Standortgespräch (#744) bauen darauf auf: zuerst zurück
        (require base_path('database/migrations/2026_12_28_100100_add_talk_date_mails.php'))->down();
        (require base_path('database/migrations/2026_12_28_090200_add_access_code_to_email_dispatches.php'))->down();
        // Klassenzuteilung im Elternzugang (#739) baut auf den Erinnerungen auf: zuerst zurück
        (require base_path('database/migrations/2026_12_28_000300_add_class_announcement_for_parents.php'))->down();
        (require base_path('database/migrations/2026_12_27_016000_add_task_reminder_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_21_010200_add_one_time_code_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_20_010600_add_signature_reminder_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_18_020400_add_parent_appointment_to_email_dispatches.php'))->down();
        $parentAccess->down();
        /** @var Migration $zweitgespraech */
        $zweitgespraech = require base_path(self::ZWEITGESPRAECH_DISPATCH_MIGRATION);
        $zweitgespraech->down();
        /** @var Migration $latest */
        $latest = require base_path(self::LATEST_DISPATCH_MIGRATION);
        $latest->down();
        /** @var Migration $later */
        $later = require base_path(self::LATER_DISPATCH_MIGRATION);
        $later->down();

        /** @var Migration $migration */
        $migration = require base_path(self::DISPATCH_MIGRATION);
        try {
            $migration->down();
            $this->fail('Rückbau trotz bestehender Einträge');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        DB::table('email_dispatches')->where('message_type', 'second_talk_notice')->delete();
        $migration->down();
        try {
            DB::transaction(fn () => DB::table('email_dispatches')->insert($row('second_talk_notice')));
            $this->fail('Nach dem Rückbau noch erlaubt');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        DB::table('email_dispatches')->insert($row('reminder'));
        $migration->up();
        DB::table('email_dispatches')->insert($row('second_talk_notice'));
        $this->assertSame(2, DB::table('email_dispatches')->count());
        $later->up();
        $latest->up();
        $zweitgespraech->up();
        $parentAccess->up();
    }
}
