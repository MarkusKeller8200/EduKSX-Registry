<?php

namespace Tests\Feature;

use App\Models\PlacementWish;
use App\Models\SecondTalkPlan;
use App\Models\TransitionStudent;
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
 * 2026_12_09_030100 (second_talk_plans) und 030200 (placement_wishes). Nur erfundene Daten.
 */
final class PlacementPlanningSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000b2';

    private const PLANS_MIGRATION = 'database/migrations/2026_12_09_030100_create_second_talk_plans.php';

    private const WISHES_MIGRATION = 'database/migrations/2026_12_09_030200_create_placement_wishes.php';

    /** @param  array<string, mixed>  $values */
    private function insert(string $table, array $values, ?TransitionStudent $student = null): void
    {
        $student ??= TransitionStudent::factory()->create();
        $base = $table === 'second_talk_plans'
            ? ['secondary_teacher_name' => 'Erfundene Lehrperson', 'secondary_teacher_email' => 'verschluesselt', 'lock_version' => 1]
            : ['kind' => 'class', 'content' => 'verschluesselt', 'outcome' => 'open', 'lock_version' => 0];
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
}
