<?php

namespace Tests\Feature;

use App\Models\Learner;
use App\Models\SecondaryClass;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionClass;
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
 * Klasseneinteilung (#31): CHECK-Regeln, eindeutige Namen, zusammengesetzte Fremdschlüssel (gleiche Einschulung,
 * gleiches Schulhaus, gleiche Organisation), Kaskade beim Löschen der Einschulung und Rückbau der Migrationen
 * 2026_12_12_020100 bis 020600. Nur erfundene Daten.
 */
final class ClassAssignmentSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000b2';

    private function student(?TransitionRound $round = null): TransitionStudent
    {
        $student = TransitionStudent::factory()->create(['family_name' => 'Erfunden', 'given_name' => 'Kind']);
        if ($round !== null) {
            $student->forceFill(['transition_class_id' => null, 'transition_round_id' => $round->id])->save();
        }

        return $student;
    }

    /** @param  array<string, mixed>  $values */
    private function assign(TransitionStudent $student, SecondarySchoolHouse $house, ?SecondaryClass $class, array $values = []): void
    {
        DB::table('secondary_class_assignments')->insert($values + [
            'id' => (string) Str::uuid7(),
            'organization_id' => $student->organization_id,
            'transition_round_id' => $student->transition_round_id,
            'transition_student_id' => $student->id,
            'secondary_school_house_id' => $house->id,
            'secondary_class_id' => $class?->id,
            'assigned_at' => now(),
            'lock_version' => 0,
        ]);
    }

    private function assertRejected(callable $write, string $message): void
    {
        try {
            // eigener Sicherungspunkt: PostgreSQL bricht sonst die ganze Testtransaktion ab
            DB::transaction(fn () => $write());
            $this->fail($message);
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_check_regeln_und_eindeutige_namen(): void
    {
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Ahorn']);
        $this->assertSame('schulhausahorn', $house->name_key);
        $this->assertRejected(fn () => SecondarySchoolHouse::factory()->create(['name' => 'schulhaus-AHORN']), 'Schulhausname doppelt');

        $round = TransitionRound::factory()->create();
        $class = SecondaryClass::factory()->create(['transition_round_id' => $round->id, 'secondary_school_house_id' => $house->id, 'name' => '1a']);
        $this->assertRejected(fn () => SecondaryClass::factory()->create(['transition_round_id' => $round->id, 'secondary_school_house_id' => $house->id, 'name' => '1 A']), 'Klassenname doppelt');
        // gleicher Name in einem anderen Schulhaus bzw. einer anderen Einschulung erlaubt
        SecondaryClass::factory()->create(['transition_round_id' => $round->id, 'name' => '1a']);
        SecondaryClass::factory()->create(['secondary_school_house_id' => $house->id, 'name' => '1a']);

        $this->assertRejected(fn () => DB::table('secondary_classes')->where('id', $class->id)->update(['division' => 'D']), 'Abteilung D');
        $this->assertRejected(fn () => DB::table('secondary_classes')->where('id', $class->id)->update(['name' => '']), 'leerer Name');
        $this->assertRejected(fn () => DB::table('secondary_classes')->where('id', $class->id)->update(['sort_order' => -1]), 'negative Reihenfolge');
        $this->assertRejected(fn () => DB::table('secondary_school_houses')->where('id', $house->id)->update(['lock_version' => -1]), 'lock_version');
        DB::table('secondary_classes')->where('id', $class->id)->update(['division' => 'B']);

        $user = User::factory()->create();
        $this->assertRejected(fn () => DB::table('transition_rounds')->where('id', $round->id)->update(['placement_completed_by_id' => $user->id]), 'Person ohne Datum');
        DB::table('transition_rounds')->where('id', $round->id)->update(['placement_completed_at' => now(), 'placement_completed_by_id' => $user->id]);
    }

    public function test_einteilung_nur_in_klasse_derselben_einschulung_und_desselben_schulhauses(): void
    {
        $round = TransitionRound::factory()->create();
        $house = SecondarySchoolHouse::factory()->create();
        $otherHouse = SecondarySchoolHouse::factory()->create();
        $class = SecondaryClass::factory()->create(['transition_round_id' => $round->id, 'secondary_school_house_id' => $house->id]);
        $otherRoundClass = SecondaryClass::factory()->create(['secondary_school_house_id' => $house->id]);

        $this->assertRejected(function () use ($round, $otherHouse, $class): void {
            $this->assign($this->student($round), $otherHouse, $class);
            $this->checkDeferred();
        }, 'Klasse eines anderen Schulhauses');
        $this->assertRejected(function () use ($round, $house, $otherRoundClass): void {
            $this->assign($this->student($round), $house, $otherRoundClass);
            $this->checkDeferred();
        }, 'Klasse einer anderen Einschulung');
        $this->assertRejected(fn () => $this->assign($this->student($round), $house, $class, ['organization_id' => self::OTHER_ORGANIZATION]), 'andere Organisation');
        // Kind und Einschulung müssen zusammenpassen
        $student = $this->student($round);
        $this->assertRejected(fn () => $this->assign($student, $house, null, ['transition_round_id' => $otherRoundClass->transition_round_id]), 'Kind einer anderen Einschulung');

        $this->assign($student, $house, $class);
        $this->assertRejected(fn () => $this->assign($student, $house, null), 'zweite Einteilung desselben Kindes');
        // nur Schulhaus (F5)
        $this->assign($this->student($round), $house, null);
        $this->assertSame(2, DB::table('secondary_class_assignments')->count());
    }

    public function test_schulhaus_mit_klassen_nicht_loeschbar_aber_einschulung_loescht_alles(): void
    {
        $round = TransitionRound::factory()->create();
        $house = SecondarySchoolHouse::factory()->create();
        $class = SecondaryClass::factory()->create(['transition_round_id' => $round->id, 'secondary_school_house_id' => $house->id]);
        $student = $this->student($round);
        $this->assign($student, $house, $class);

        $this->assertRejected(fn () => DB::table('secondary_school_houses')->where('id', $house->id)->delete(), 'Schulhaus mit Klassen gelöscht');
        $this->assertRejected(function () use ($class): void {
            DB::table('secondary_classes')->where('id', $class->id)->delete();
            $this->checkDeferred();
        }, 'Klasse mit Kindern gelöscht');

        // Kaskade über Kinder und Klassen in einer Anweisung (NO ACTION statt RESTRICT)
        DB::table('transition_rounds')->where('id', $round->id)->delete();
        $this->assertSame(0, DB::table('secondary_class_assignments')->count());
        $this->assertSame(0, DB::table('secondary_classes')->count());
        $this->assertSame(0, DB::table('transition_students')->where('id', $student->id)->count());
        // das Schulhaus bleibt (dauerhaft je Schule) und ist ohne Klassen löschbar
        $this->assertSame(1, DB::table('secondary_school_houses')->count());
        DB::table('secondary_school_houses')->where('id', $house->id)->delete();
    }

    /**
     * Kind mit Primarklasse derselben Einschulung: die Kaskade läuft über zwei Wege (Einschulung → Primarklasse → Kind
     * und Einschulung → Kind) und zusätzlich über die Sek-Klassen. Unter PostgreSQL hängt das ohne aufgeschobene
     * Fremdschlüssel von der Reihenfolge der Trigger ab.
     */
    public function test_einschulung_mit_primarklasse_loescht_kinder_klassen_und_einteilungen(): void
    {
        $round = TransitionRound::factory()->create();
        $house = SecondarySchoolHouse::factory()->create();
        $class = SecondaryClass::factory()->create(['transition_round_id' => $round->id, 'secondary_school_house_id' => $house->id]);
        $primary = TransitionClass::factory()->create(['transition_round_id' => $round->id]);
        $withPrimary = TransitionStudent::factory()->create(['transition_class_id' => $primary->id, 'family_name' => 'Erfunden', 'given_name' => 'Primar']);
        $this->assertSame($round->id, $withPrimary->transition_round_id);
        $this->assign($withPrimary, $house, $class);
        $this->assign($this->student($round), $house, $class);

        DB::transaction(function () use ($round): void {
            DB::table('transition_rounds')->where('id', $round->id)->delete();
            $this->checkDeferred();
        });
        $this->assertSame(0, DB::table('secondary_class_assignments')->count());
        $this->assertSame(0, DB::table('secondary_classes')->count());
        $this->assertSame(0, DB::table('transition_students')->where('transition_round_id', $round->id)->count());
        $this->assertSame(0, DB::table('transition_classes')->where('id', $primary->id)->count());
    }

    /**
     * Aufgeschobene Fremdschlüssel (PostgreSQL) sofort prüfen; die Testtransaktion wird nie bestätigt. Danach wieder
     * aufschieben (Ausgangslage), auch wenn die Prüfung scheitert und der Sicherungspunkt zurückgerollt wird.
     */
    private function checkDeferred(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            DB::statement('SET CONSTRAINTS ALL DEFERRED');
        }
    }

    public function test_klassen_fremdschluessel_sind_unter_postgresql_aufgeschoben(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Nur PostgreSQL kennt aufgeschobene Fremdschlüssel.');
        }
        $deferred = DB::table('pg_constraint')->whereIn('conname', ['secondary_class_assignments_class_round_fk', 'secondary_class_assignments_class_house_fk'])
            ->where('condeferrable', true)->where('condeferred', true)->count();
        $this->assertSame(2, $deferred);
    }

    public function test_klassenzuteilung_der_schullaufbahn(): void
    {
        $learner = Learner::factory()->create();
        $house = SecondarySchoolHouse::factory()->create(['name' => 'Schulhaus Birke']);
        $row = fn (array $values = []): array => $values + [
            'id' => (string) Str::uuid7(),
            'organization_id' => $learner->organization_id,
            'learner_id' => $learner->id,
            'school_year_start' => 2027,
            'starts_on' => '2027-08-01',
            'secondary_school_house_id' => $house->id,
            'school_house_name' => 'Schulhaus Birke',
            'class_name' => '1a',
            'lock_version' => 0,
        ];
        DB::table('career_class_assignments')->insert($row());
        $this->assertRejected(fn () => DB::table('career_class_assignments')->insert($row()), 'gleicher Beginn doppelt');
        $this->assertRejected(fn () => DB::table('career_class_assignments')->insert($row(['starts_on' => '2028-08-01', 'ends_on' => '2028-07-31'])), 'Ende vor Beginn');
        $this->assertRejected(fn () => DB::table('career_class_assignments')->insert($row(['starts_on' => '2028-08-01', 'school_house_name' => ''])), 'leerer Schulhausname');
        $this->assertRejected(fn () => DB::table('career_class_assignments')->insert($row(['starts_on' => '2028-08-01', 'organization_id' => self::OTHER_ORGANIZATION])), 'andere Organisation');

        // Schulhaus gelöscht: Verweis leer, Abschrift bleibt
        DB::table('secondary_school_houses')->where('id', $house->id)->delete();
        $this->assertNull(DB::table('career_class_assignments')->value('secondary_school_house_id'));
        $this->assertSame('Schulhaus Birke', DB::table('career_class_assignments')->value('school_house_name'));
        // Person gelöscht: Zuteilung gelöscht
        DB::table('learners')->where('id', $learner->id)->delete();
        $this->assertSame(0, DB::table('career_class_assignments')->count());
    }

    public function test_rueckbau_bricht_ab_solange_daten_bestehen(): void
    {
        $round = TransitionRound::factory()->create();
        $house = SecondarySchoolHouse::factory()->create();
        $class = SecondaryClass::factory()->create(['transition_round_id' => $round->id, 'secondary_school_house_id' => $house->id]);
        $this->assign($this->student($round), $house, $class);
        $round->forceFill(['placement_completed_at' => now()])->save();

        foreach (['020400_create_secondary_class_assignments', '020500_add_placement_completion_to_transition_rounds', '020200_create_secondary_classes', '020100_create_secondary_school_houses'] as $name) {
            /** @var Migration $migration */
            $migration = require base_path('database/migrations/2026_12_12_'.$name.'.php');
            try {
                $migration->down();
                $this->fail("Rückbau {$name} ohne Abbruch");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, DB::table('secondary_class_assignments')->count());
    }

    public function test_rueckbau_ohne_daten_und_erneuter_aufbau(): void
    {
        $names = [
            '020100_create_secondary_school_houses',
            '020200_create_secondary_classes',
            '020300_add_round_unique_to_transition_students',
            '020400_create_secondary_class_assignments',
            '020500_add_placement_completion_to_transition_rounds',
            '020600_create_career_class_assignments',
        ];
        $migrations = [];
        foreach ($names as $name) {
            $migrations[$name] = require base_path('database/migrations/2026_12_12_'.$name.'.php');
        }
        $tables = ['secondary_school_houses', 'secondary_classes', 'secondary_class_assignments', 'career_class_assignments'];
        // Bilder der Schulhäuser (#720) verweisen auf die Schulhäuser: zuerst zurück
        /** @var Migration $images */
        $images = require base_path('database/migrations/2026_12_28_100300_create_secondary_school_house_images.php');
        $images->down();
        // Varianten (#757) verweisen auf Schulhäuser, Klassen und Kinder: zuerst zurück
        /** @var Migration $variants */
        $variants = require base_path('database/migrations/2026_12_28_050000_create_class_assignment_variants.php');
        $variants->down();
        // Zuteilungswünsche mit Auswahl (#204) verweisen auf Schulhäuser und den Index der Einschulung: zuerst zurück
        /** @var Migration $note */
        $note = require base_path('database/migrations/2026_12_28_100000_add_reason_note_to_placement_wishes.php');
        $note->down();
        /** @var Migration $parentRequests Gesuche der Eltern (#746) liegen darüber */
        $parentRequests = require base_path('database/migrations/2026_12_28_000100_add_parent_requests_to_placement_wishes.php');
        $parentRequests->down();
        /** @var Migration $wishes */
        $wishes = require base_path('database/migrations/2026_12_13_090100_extend_placement_wishes_with_selection.php');
        $wishes->down();
        // Schulleitung je Schulhaus und Regel Primar → Sek (#221, #223) verweisen ebenfalls auf Schulhäuser
        /** @var Migration $heads */
        $heads = require base_path('database/migrations/2026_12_16_010100_create_secondary_school_house_heads.php');
        /** @var Migration $rules */
        $rules = require base_path('database/migrations/2026_12_16_010300_create_secondary_house_rules.php');
        // Lehrpersonen für Zweitgespräche mit Schulhaus (#702) ebenso
        /** @var Migration $talkTeachers */
        $talkTeachers = require base_path('database/migrations/2026_12_27_010000_add_assignment_details_to_second_talk_teachers.php');
        $talkTeachers->down();
        $rules->down();
        $heads->down();

        foreach (array_reverse($migrations) as $migration) {
            /** @var Migration $migration */
            $migration->down();
        }
        foreach ($tables as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
        $this->assertFalse(Schema::hasColumn('transition_rounds', 'placement_completed_at'));
        $this->assertFalse(Schema::hasIndex('transition_students', 'transition_students_round_id_unique'));

        foreach ($migrations as $migration) {
            /** @var Migration $migration */
            $migration->up();
        }
        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        $this->assertTrue(Schema::hasColumn('transition_rounds', 'placement_completed_by_id'));
        $this->assertTrue(Schema::hasIndex('transition_students', 'transition_students_round_id_unique'));
        $wishes->up();
        $parentRequests->up();
        $images->up();
        $heads->up();
        $rules->up();
        $talkTeachers->up();
        /** @var Migration $color Farbe der Schulhäuser (#709), mit der Tabelle weggefallen */
        $color = require base_path('database/migrations/2026_12_27_014000_add_color_to_secondary_school_houses.php');
        $color->up();
        $variants->up();
        /** @var Migration $variantHouse Schulhaus der Variante (#801) */
        $variantHouse = require base_path('database/migrations/2026_12_30_130000_add_house_to_class_assignment_variants.php');
        $variantHouse->up();
        $variantHouse->down();
        $variantHouse->up();
        $this->assertTrue(Schema::hasTable('class_assignment_variant_places'));

        // nach dem Aufbau wieder nutzbar, Fremdschlüssel greifen
        $round = TransitionRound::factory()->create();
        $house = SecondarySchoolHouse::factory()->create();
        $class = SecondaryClass::factory()->create(['transition_round_id' => $round->id, 'secondary_school_house_id' => $house->id]);
        $this->assign($this->student($round), $house, $class);
        $this->assertRejected(fn () => DB::table('secondary_school_houses')->where('id', $house->id)->delete(), 'Schulhaus mit Klassen gelöscht');
    }
}
