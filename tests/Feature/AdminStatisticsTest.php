<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionForm;
use App\Models\TransitionMeasure;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Statistics\SuppressionModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Administration › Statistik (#64, KONZEPT-ADMIN AD17, AD18; Kleinzahlregel #55): nur Aggregate, Verteilung A/B/C nur
 * mit statistics.read_sensitive, Werte 1–4 als «small», rückrechenbare Werte als «secondary», kein Export. Nur
 * erfundene Daten mit festen Namen.
 */
final class AdminStatisticsTest extends TestCase
{
    use RefreshDatabase;

    private const SMALL = ['suppressed' => 'small'];

    private const SECONDARY = ['suppressed' => 'secondary'];

    public function test_rechte(): void
    {
        $this->get('/admin/statistik')->assertRedirect('/anmelden');
        foreach (['reader', 'editor', 'special_needs', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get('/admin/statistik')->assertForbidden();
        }
        foreach (['admin', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get('/admin/statistik')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/statistik')
                ->where('round', null)
                ->where('statistics', null));
        }
    }

    public function test_modell_unterdrueckt_zeilen_und_spalten(): void
    {
        // Zeile a: 7 + 3 = 10 (Total öffentlich) → 3 klein, 7 sekundär; Spalte x: 7 + 8 = 15 → 8 sekundär usw.
        $model = new SuppressionModel;
        foreach (['a.x' => 7, 'a.y' => 3, 'b.x' => 8, 'b.y' => 9, 'a' => 10, 'b' => 17, 'x' => 15, 'y' => 12, 'all' => 27] as $id => $value) {
            $model->add($id, $value);
        }
        $model->line(['a.x', 'a.y', 'a']);
        $model->line(['b.x', 'b.y', 'b']);
        $model->line(['a.x', 'b.x', 'x']);
        $model->line(['a.y', 'b.y', 'y']);
        $model->line(['a', 'b', 'all']);
        $model->line(['x', 'y', 'all']);
        $values = $model->solve();

        $this->assertSame(self::SMALL, $values['a.y']);
        foreach ([['a.x', 'a.y', 'a'], ['b.x', 'b.y', 'b'], ['a.x', 'b.x', 'x'], ['a.y', 'b.y', 'y'], ['a', 'b', 'all'], ['x', 'y', 'all']] as $line) {
            $hidden = count(array_filter($line, fn (string $id): bool => is_array($values[$id])));
            $this->assertNotSame(1, $hidden, implode(',', $line));
        }
    }

    public function test_feste_werte_bleiben_wie_veroeffentlicht(): void
    {
        $model = new SuppressionModel;
        $model->addFixed('total', 20, 20);
        $model->add('a', 3);
        $model->add('b', 17);
        $model->line(['a', 'b', 'total']);
        $values = $model->solve();

        $this->assertSame(20, $values['total']);
        $this->assertSame(self::SMALL, $values['a']);
        $this->assertSame(self::SECONDARY, $values['b']);
    }

    public function test_statistik_ohne_rohwerte_unter_der_schwelle(): void
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2031]);
        $big = $this->classIn($round, 'Beispielhausen', 1);
        $small = $this->classIn($round, 'Musterwil', 2);
        $bigStudents = TransitionStudent::factory()->count(12)->create(['transition_class_id' => $big->id]);
        $smallStudents = TransitionStudent::factory()->count(3)->create(['transition_class_id' => $small->id]);
        // 9 Kinder mit ZE1 (A), 1 mit ZE2 (C), 2 ohne Entscheid; Entwürfe zählen nicht
        foreach ($bigStudents->take(9) as $student) {
            PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'status' => 'submitted', 'division' => 'A']);
        }
        PlacementDecision::factory()->create(['transition_student_id' => $bigStudents[9]->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B']);
        PlacementDecision::factory()->create(['transition_student_id' => $bigStudents[9]->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'C']);
        PlacementDecision::factory()->create(['transition_student_id' => $bigStudents[10]->id, 'status' => 'draft', 'division' => 'B']);
        foreach ($bigStudents->take(6) as $student) {
            TransitionForm::factory()->create(['transition_student_id' => $student->id, 'submitted_at' => now(), 'is_registered_gymnasium' => $student->is($bigStudents[0])]);
        }
        foreach ($smallStudents as $student) {
            TransitionForm::factory()->withSpecialNeeds()->create(['transition_student_id' => $student->id]);
        }
        TransitionMeasure::factory()->create(['transition_student_id' => $smallStudents[0]->id]);

        $this->signIn('admin');
        $response = $this->get('/admin/statistik?einschulung='.$round->id)->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/statistik')
            ->where('round.id', $round->id)
            ->where('sensitive', true)
            ->where('threshold', 5)
            ->has('statistics.tables', 4)
            // Kinder je Gemeinde wie in der Übersicht: 12 sichtbar, 3 klein, Total sekundär
            ->where('statistics.tables.0.key', 'students')
            ->where('statistics.tables.0.rows.0.cells.students', 12)
            ->where('statistics.tables.0.rows.1.cells.students', self::SMALL)
            ->where('statistics.tables.0.totals.students', self::SECONDARY)
            // Stand: Beispielhausen 2 ohne, 9 ZE1, 1 ZE2 → 2 und 1 klein, 9 sekundär (Zeile hat ein öffentliches Total)
            ->where('statistics.tables.1.key', 'stage')
            ->where('statistics.tables.1.rows.0.cells.none', self::SMALL)
            ->where('statistics.tables.1.rows.0.cells.ze2', self::SMALL)
            ->where('statistics.tables.1.rows.0.cells.ze1', 9)
            ->where('statistics.tables.1.rows.0.total', 12)
            ->where('statistics.tables.3.key', 'division'));

        $json = json_encode($response->viewData('page'), JSON_THROW_ON_ERROR);
        // keine Namen, kein K4
        foreach (TransitionStudent::all() as $student) {
            $this->assertStringNotContainsString($student->family_name, $json);
        }
        $this->assertStringNotContainsString('Nachteilsausgleich', $json);
        // in keiner Linie genau ein unterdrückter Wert: aus den ausgelieferten Tabellen nachprüfen
        $tables = $response->viewData('page')['props']['statistics']['tables'];
        foreach ($tables as $table) {
            foreach ($table['rows'] as $row) {
                foreach ($row['cells'] as $value) {
                    $this->assertTrue(is_array($value) || $value === 0 || $value >= 5, json_encode($value) ?: '');
                }
            }
        }
    }

    public function test_ohne_read_sensitive_keine_verteilung(): void
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2031]);
        $class = $this->classIn($round, 'Beispielhausen', 1);
        $student = TransitionStudent::factory()->create(['transition_class_id' => $class->id]);
        PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'status' => 'submitted', 'division' => 'A']);
        $this->signIn('school_head');
        // heute haben alle Rollen mit statistics.read auch read_sensitive; das Recht für diesen Test entziehen
        Gate::before(fn (mixed $user, string $ability): ?bool => $ability === 'statistics.read_sensitive' ? false : null);

        $this->get('/admin/statistik')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sensitive', false)
            ->has('statistics.tables', 3)
            ->where('statistics.tables.2.key', 'form'));
    }

    public function test_kein_export(): void
    {
        $this->signIn('admin');
        $this->get('/admin/statistik.csv')->assertNotFound();
        $this->get('/admin/statistik/export')->assertNotFound();
    }

    private function classIn(TransitionRound $round, string $municipality, int $sort): TransitionClass
    {
        $m = SendingMunicipality::factory()->create(['name' => $municipality, 'sort_order' => $sort]);
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $m->id]);

        return TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id]);
    }
}
