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
        $this->get('/verwaltung/statistik')->assertRedirect('/anmelden');
        foreach (['reader', 'editor', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/statistik')->assertForbidden();
        }
        foreach (['admin', 'school_head', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/statistik')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/statistik')
                ->where('round', null)
                ->where('statistics', null));
        }
    }

    public function test_modell_unterdrueckt_zeilen_und_spalten(): void
    {
        // Zeile a: 7 + 3 = 10 (Total öffentlich) → 3 klein; danach darf kein Wert mehr eindeutig bestimmbar sein
        $model = new SuppressionModel;
        foreach (['a.x' => 7, 'a.y' => 3, 'b.x' => 8, 'b.y' => 9, 'a' => 10, 'b' => 17, 'x' => 15, 'y' => 12, 'all' => 27] as $id => $value) {
            $model->add($id, $value);
        }
        $lines = [[['a.x', 'a.y'], ['a']], [['b.x', 'b.y'], ['b']], [['a.x', 'b.x'], ['x']], [['a.y', 'b.y'], ['y']], [['a', 'b'], ['all']], [['x', 'y'], ['all']]];
        foreach ($lines as [$parts, $totals]) {
            $model->line($parts, $totals);
        }
        $values = $model->solve();

        $this->assertSame(self::SMALL, $values['a.y']);
        foreach ($lines as [$parts, $totals]) {
            $hidden = count(array_filter([...$parts, ...$totals], fn (string $id): bool => is_array($values[$id])));
            $this->assertNotSame(1, $hidden, implode(',', $parts));
        }
    }

    public function test_kein_wert_ueber_mehrere_gleichungen_bestimmbar(): void
    {
        // Gegenbeispiel aus dem Review: ohne = 0, A = 7, B = 0 sichtbar, ZE gesamt = 8 → C wäre 1
        $model = new SuppressionModel;
        $model->addFixed('kinder', 8, 8);
        foreach (['a' => 7, 'b' => 0, 'c' => 1, 'ohne' => 0, 'entschieden' => 8] as $id => $value) {
            $model->add($id, $value);
        }
        $model->line(['a', 'b', 'c', 'ohne'], ['kinder']);
        $model->line(['a', 'b', 'c'], ['entschieden']);
        $values = $model->solve();

        $this->assertSame(self::SMALL, $values['c']);
        // a + c = 8 in beiden Gleichungen: mit a unterdrückt ist c nicht mehr bestimmbar
        $this->assertSame(self::SECONDARY, $values['a']);
        $this->assertSame(8, $values['entschieden']);
    }

    public function test_feste_werte_bleiben_wie_veroeffentlicht(): void
    {
        $model = new SuppressionModel;
        $model->addFixed('total', 20, 20);
        $model->add('a', 3);
        $model->add('b', 17);
        $model->line(['a', 'b'], ['total']);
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
        // feste, erfundene Namen (AGENTS.md: keine Faker-Namen, wenn auf Namen geprüft wird)
        $bigStudents = TransitionStudent::factory()->count(12)
            ->sequence(fn ($sequence) => ['family_name' => 'Statistikkind'.$sequence->index, 'given_name' => 'Testa'])
            ->create(['transition_class_id' => $big->id]);
        $smallStudents = TransitionStudent::factory()->count(3)
            ->sequence(fn ($sequence) => ['family_name' => 'Kleingemeindekind'.$sequence->index, 'given_name' => 'Testo'])
            ->create(['transition_class_id' => $small->id]);
        // Beispielhausen: 9 × A (ZE1), 1 × C (ZE2 ersetzt ZE1 mit B), 2 ohne (davon 1 Entwurf, zählt nicht)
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
        $response = $this->get('/verwaltung/statistik?einschulung='.$round->id)->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/statistik')
            ->where('round.id', $round->id)
            ->where('sensitive', true)
            ->where('threshold', 5)
            ->has('statistics.tables', 2)
            // Kinder je Gemeinde wie in der Übersicht: 12 sichtbar, 3 klein, Total sekundär
            ->where('statistics.tables.0.key', 'students')
            ->where('statistics.tables.0.rows.0.cells.students', 12)
            ->where('statistics.tables.0.rows.1.cells.students', self::SMALL)
            ->where('statistics.tables.0.totals.students', self::SECONDARY)
            // Abteilung: C = 1 und ohne = 2 klein, A = 9 sekundär (sonst aus 12 rückrechenbar), B = 0 sichtbar
            ->where('statistics.tables.1.key', 'division')
            ->where('statistics.tables.1.rows.0.cells.A', self::SECONDARY)
            ->where('statistics.tables.1.rows.0.cells.B', 0)
            ->where('statistics.tables.1.rows.0.cells.C', self::SMALL)
            ->where('statistics.tables.1.rows.0.cells.none', self::SMALL)
            ->where('statistics.tables.1.rows.0.total', 12)
            // ZE und Anmeldungen nur als Total der Sek (Auflage 88)
            ->where('statistics.round_totals.0.key', 'decided')
            ->where('statistics.round_totals.0.value', 10)
            ->where('statistics.round_totals.1.value', self::SMALL)
            ->where('statistics.round_totals.2.value', 6)
            ->where('statistics.round_totals.3.value', self::SMALL)
            ->where('statistics.round_totals.4.value', 0));

        $json = json_encode($response->viewData('page'), JSON_THROW_ON_ERROR);
        // keine Namen, kein K4
        $this->assertStringNotContainsString('Statistikkind', $json);
        $this->assertStringNotContainsString('Kleingemeindekind', $json);
        $this->assertStringNotContainsString('Nachteilsausgleich', $json);
        // keine Rohwerte 1–4 in den Zellen
        $tables = $response->viewData('page')['props']['statistics']['tables'];
        foreach ($tables as $table) {
            foreach ($table['rows'] as $row) {
                foreach ($row['cells'] as $value) {
                    $this->assertTrue(is_array($value) || $value === 0 || $value >= 5, json_encode($value) ?: '');
                }
            }
        }
    }

    /** #743: Ein entschiedener Rekurs «geändert» zählt mit seiner Abteilung; hängig, bestätigt oder ohne Datum zählt der Entscheid. */
    public function test_rekurs_zaehlt_mit_seiner_abteilung(): void
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2031]);
        $class = $this->classIn($round, 'Beispielhausen', 1);
        $students = TransitionStudent::factory()->count(18)
            ->sequence(fn ($sequence) => ['family_name' => 'Statistikkind'.$sequence->index, 'given_name' => 'Testa'])
            ->create(['transition_class_id' => $class->id]);
        $appeals = [
            ...array_fill(0, 6, ['appeal_outcome' => 'changed', 'appeal_division' => 'A', 'appeal_decided_on' => '2031-06-10']),
            ...array_fill(0, 2, ['appeal_outcome' => 'changed', 'appeal_division' => 'A', 'appeal_decided_on' => null]),
            ...array_fill(0, 2, ['appeal_outcome' => 'confirmed', 'appeal_division' => null, 'appeal_decided_on' => '2031-06-10']),
            ...array_fill(0, 8, []),
        ];
        foreach ($students as $i => $student) {
            PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 3, 'status' => 'submitted', 'division' => 'B',
                'referred_on' => '2031-04-01', 'decided_on' => '2031-05-01'] + ($appeals[$i] === [] ? [] : ['appeal_filed_on' => '2031-05-20'] + $appeals[$i]));
        }

        $this->signIn('admin');
        $response = $this->get('/verwaltung/statistik?einschulung='.$round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('statistics.tables.1.rows.0.cells.A', 6)
            ->where('statistics.tables.1.rows.0.cells.B', 12)
            ->where('statistics.round_totals.0.value', 18));
        // keine eigene Zahl der Rekurse
        $this->assertStringNotContainsString('appeal', json_encode($response->viewData('page')['props']['statistics'], JSON_THROW_ON_ERROR));
    }

    public function test_statistik_nur_fuer_rollen_mit_einzelzugriff(): void
    {
        // Auflagen 120, 121, 183, 1564: Live-Werte nur, solange jede Rolle mit Statistik die Einschulungen lesen darf, und die
        // Verteilung der Abteilungen nur, wenn sie die Zuteilungsentscheide liest. Beide Rollenmodelle.
        foreach (['access.today.roles', 'access.core.roles'] as $model) {
            $roles = (array) config($model);
            // heutiges Modell: eine Rolle erbt über den Namen einer anderen
            $expand = function (string $name) use (&$expand, $roles): array {
                return array_merge(...array_map(fn (string $item): array => isset($roles[$item]) ? $expand($item) : [$item], $roles[$name]), ...[[]]);
            };
            foreach (array_keys($roles) as $role) {
                $rights = $expand((string) $role);
                if (in_array('transition_statistics.read', $rights, true)) {
                    $this->assertContains('transition_rounds.read', $rights, $model.' '.$role);
                }
                if (in_array('statistics.read_sensitive', $rights, true)) {
                    $this->assertContains('placement_decisions.read_sensitive', $rights, $model.' '.$role);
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

        $this->get('/verwaltung/statistik')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sensitive', false)
            ->has('statistics.tables', 1)
            ->where('statistics.tables.0.key', 'students')
            ->where('statistics.round_totals', fn ($totals): bool => collect($totals)->pluck('key')->intersect(['decided', 'ze2'])->isEmpty()));
    }

    public function test_kein_export(): void
    {
        $this->signIn('admin');
        $this->get('/verwaltung/statistik.csv')->assertNotFound();
        $this->get('/verwaltung/statistik/export')->assertNotFound();
    }

    private function classIn(TransitionRound $round, string $municipality, int $sort): TransitionClass
    {
        $m = SendingMunicipality::factory()->create(['name' => $municipality, 'sort_order' => $sort]);
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $m->id]);

        return TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id]);
    }
}
