<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionMeasure;
use App\Models\TransitionRound;
use App\Models\TransitionStatistic;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\TransitionTeacher;
use App\Statistics\RoundStatistics;
use App\Statistics\StatisticsArchive;
use App\Transition\RoundDataDeletion;
use Carbon\CarbonImmutable;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\GivesHandoverConsent;
use Tests\TestCase;

/** Statistik je Schuljahr, die nach der Löschung der Kinder bleibt (#615, Auflage 1629). Nur erfundene Daten. */
final class StatisticsArchiveTest extends TestCase
{
    use GivesHandoverConsent, RefreshDatabase;

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Europe/Zurich'));
    }

    /** 12 Kinder in einer Klasse mit dem Namen der Lehrperson, 6 in einer zweiten, 1 ohne Klasse, 1 nicht eintretend. */
    private function round(): TransitionRound
    {
        $round = TransitionRound::factory()->create(['school_year_start' => 2027, 'status' => 'closed', 'closed_at' => now()]);
        $school = SendingSchool::factory()->create([
            'sending_municipality_id' => SendingMunicipality::factory()->create(['name' => 'Musterhausen'])->id, 'name' => 'Musterschulhaus',
        ]);
        $first = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => '6a Beispielmann']);
        $second = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => '6b']);
        $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $round->id, 'family_name' => 'Beispielmann', 'given_name' => 'Vera']);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $first->id, 'transition_teacher_id' => $teacher->id]);
        $students = TransitionStudent::factory()->count(12)->create(['transition_class_id' => $first->id, 'family_name' => 'Statistikkind'])
            ->concat(TransitionStudent::factory()->count(6)->create(['transition_class_id' => $second->id, 'family_name' => 'Statistikkind']));
        $loose = TransitionStudent::factory()->create(['transition_class_id' => $second->id]);
        $loose->forceFill(['transition_class_id' => null])->save();
        TransitionStudent::factory()->create(['transition_class_id' => $second->id])->forceFill(['not_entering_at' => now()])->save();
        foreach ($students->values() as $i => $student) {
            TransitionStudentDetail::query()->create(['transition_student_id' => $student->id, 'gender' => $i < 10 ? 'female' : 'male']);
            TransitionForm::factory()->create(['transition_student_id' => $student->id, 'submitted_at' => now(),
                'is_registered_gymnasium' => $i < 7, 'is_registered_private_school' => $i === 17, 'special_needs_required' => $i < 5]);
            PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => $i < 11 ? 'A' : 'B', 'parent_consent' => 'agreed']);
            if ($i < 6) {
                $student->forceFill(['exit_outcome' => $i < 5 ? 'gymnasium_passed' : 'gymnasium_failed', 'exit_outcome_at' => now()])->save();
            }
        }
        // Massnahme ohne den Vermerk «erforderlich» zählt auch
        TransitionMeasure::factory()->create(['transition_student_id' => $students[6]->id]);

        // ohne Einwilligung bei allen gibt es keine Zahl zu den Massnahmen (#1081)
        foreach ([...$students, $loose] as $student) {
            $this->giveHandoverConsent($student);
        }

        return $round;
    }

    /** @return array<string, int> */
    private function stored(TransitionRound $round): array
    {
        return TransitionStatistic::query()->where('transition_round_id', $round->id)->where('metric', '!=', 'class')->get()
            ->mapWithKeys(fn (TransitionStatistic $r): array => [$r->metric.($r->value_key !== null ? '.'.$r->value_key : '') => $r->students_count])->all();
    }

    public function test_lauf_haelt_zahlen_fest_und_loescht_die_kinder(): void
    {
        $this->at('2027-07-01 10:00:00');
        $round = $this->round();
        $this->at('2027-10-30 23:00:00');
        Artisan::call('registry:loeschfristen');
        $this->assertFalse(StatisticsArchive::exists($round));

        // 31. Oktober: vor der Löschung der Rückseite
        $this->at('2027-10-31 04:00:00');
        Artisan::call('registry:loeschfristen', ['--vorschau' => true]);
        $this->assertFalse(StatisticsArchive::exists($round), 'Vorschau schreibt nichts');
        $this->assertSame(0, Artisan::call('registry:loeschfristen'), Artisan::output());
        $stored = $this->stored($round);
        $this->assertSame(0, TransitionMeasure::query()->count());
        foreach (['girls' => 10, 'boys' => 8, 'gender_unknown' => 1, 'private_school' => 1, 'gymnasium' => 7, 'gymnasium_passed' => 5, 'special_needs' => 6, 'division.A' => 11, 'division.B' => 7, 'division.C' => 0, 'division.none' => 1] as $key => $count) {
            $this->assertSame($count, $stored[$key] ?? null, $key);
        }
        $this->assertEquals(['Klasse 1' => 12, '6b' => 6, '' => 1], TransitionStatistic::query()->where('metric', 'class')->pluck('students_count', 'class_name')->all());

        // danach unverändert, auch wenn die Kinder weg sind
        $this->at('2027-11-02 04:00:00');
        $this->assertSame(0, Artisan::call('registry:loeschfristen'), Artisan::output());
        $this->assertSame(0, TransitionStudent::query()->count());
        $this->assertSame($stored, $this->stored($round));
        $raw = (string) json_encode(DB::table('transition_statistics')->get());
        foreach (['Beispielmann', 'Vera', 'Statistikkind'] as $name) {
            $this->assertStringNotContainsString($name, $raw);
        }

        $this->signIn('admin');
        $this->get('/verwaltung/statistik?einschulung='.$round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('statistics.archived_on', '2027-10-31')
            ->where('statistics.missing', [])
            ->where('statistics.classes_count', 2)
            ->has('statistics.tables', 4)
            ->where('statistics.tables.0.rows.0.label', 'Musterhausen')
            ->where('statistics.tables.0.rows.0.cells.students', 19)
            ->where('statistics.tables.2.rows.2.label', 'Musterhausen, ohne Klasse')
            // Kleinzahlregel gilt auch für die festgehaltenen Zahlen
            ->where('statistics.tables.2.rows.2.cells.students', ['suppressed' => 'small'])
            ->where('statistics.tables.3.key', 'division')
            ->where('statistics.round_totals', fn ($totals): bool => collect($totals)->pluck('value', 'key')->all()['special_needs'] === 6));
        $this->get('/verwaltung/dashboard?einschulung='.$round->id)->assertOk();
        // Abschlussseite: keine Dateien und keine Kontrolle über gelöschte Angaben
        $this->get('/verwaltung/abschluss?einschulung='.$round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('data_deleted', true));
        $round->refresh()->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $props = $this->get('/verwaltung/einschulungen/'.$round->id.'/ablauf')->viewData('page')['props'];
        $this->assertSame([true, []], [$props['archived'], $props['steps']]);
    }

    public function test_ohne_read_sensitive_keine_heiklen_zahlen(): void
    {
        $this->at('2027-09-05 10:00:00');
        $round = $this->round();
        StatisticsArchive::freeze($round);
        $this->signIn('secretariat');
        $this->get('/verwaltung/statistik?einschulung='.$round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sensitive', false)
            ->has('statistics.tables', 3)
            ->where('statistics.missing', [])
            ->where('statistics.round_totals', fn ($totals): bool => collect($totals)->pluck('key')->intersect(['gymnasium_passed', 'special_needs'])->isEmpty()));
    }

    public function test_knopf_haelt_zuerst_fest(): void
    {
        $this->at('2027-07-01 10:00:00');
        $round = $this->round();
        $this->at('2027-09-05 10:00:00');
        config(['registry.features.career' => false]);
        RoundDataDeletion::delete($round);
        $this->assertSame(0, TransitionStudent::query()->count());
        $this->assertSame(6, $this->stored($round)['special_needs']);
    }

    public function test_rueckseite_schon_geloescht_keine_falsche_null(): void
    {
        $this->at('2027-07-01 10:00:00');
        $round = $this->round();
        // so, wie die bisherige Version am 31. Oktober hinterlässt: Rückseiten gelöscht, nichts festgehalten
        $this->at('2027-10-31 04:00:00');
        Artisan::call('registry:loeschfristen');
        TransitionStatistic::query()->delete();
        $this->assertTrue(TransitionStudent::query()->exists());
        $this->at('2027-12-26 04:00:00');
        $this->assertSame(0, Artisan::call('registry:loeschfristen'), Artisan::output());
        $this->assertArrayNotHasKey('special_needs', $this->stored($round));
        $this->signIn('admin');
        $this->get('/verwaltung/statistik?einschulung='.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('statistics.missing', ['Kinder mit sonderpädagogischen Massnahmen']));
    }

    public function test_nur_aus_dem_vollstaendigen_bestand(): void
    {
        $this->at('2027-07-01 10:00:00');
        $round = $this->round();
        $this->at('2027-11-02 04:00:00');
        Artisan::call('registry:loeschfristen');
        TransitionStatistic::query()->delete();
        // ein zurückgestelltes Kind ergibt keine Jahresstatistik über ein Kind
        TransitionStudent::factory()->create(['transition_class_id' => TransitionClass::query()->firstOrFail()->id]);
        $this->assertFalse(StatisticsArchive::freeze($round));
    }

    public function test_nicht_nach_einer_loeschung_der_uebernommenen_kinder(): void
    {
        $this->at('2027-09-05 10:00:00');
        $round = $this->round();
        SecurityLog::record('career.transition_data_deleted', $round->organization_id, ['transition_round_id' => $round->id, 'deleted' => 0]);
        $other = TransitionRound::factory()->create(['school_year_start' => 2028]);
        SecurityLog::record('career.transition_data_deleted', $round->organization_id, ['transition_round_id' => $other->id, 'deleted' => 5]);
        SecurityLog::record('career.transition_data_deleted', $round->organization_id, ['transition_round_id' => $round->id, 'deleted' => 16]);
        $this->assertFalse(StatisticsArchive::freeze($round));
    }

    public function test_gleiche_unterdrueckung_wie_in_der_laufenden_statistik(): void
    {
        $this->at('2027-09-05 10:00:00');
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        foreach (['Adorf' => 3, 'Bdorf' => 10, 'Cdorf' => 20] as $name => $count) {
            $school = SendingSchool::factory()->create(['sending_municipality_id' => SendingMunicipality::factory()->create(['name' => $name])->id]);
            TransitionStudent::factory()->count($count)->create(['transition_class_id' => TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id])->id]);
        }
        $table = fn (array $statistics): array => [array_column(array_column($statistics['tables'][0]['rows'], 'cells'), 'students'), $statistics['tables'][0]['totals']];
        $live = $table(RoundStatistics::for($round, true, HouseSight::everyone()));
        StatisticsArchive::freeze($round);
        $this->assertSame($live, $table(StatisticsArchive::for($round, true)));
        $this->assertSame([['suppressed' => 'small'], 10, 20], $live[0]);
    }

    /** #616, Auflage 2163: Ein Total, das die laufende Statistik je Schulgemeinde verbirgt, zeigt auch die festgehaltene nicht. */
    public function test_laufende_und_festgehaltene_ergeben_zusammen_keine_kleinen_zahlen(): void
    {
        $this->at('2027-09-05 10:00:00');
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        foreach (['Adorf' => ['A' => 10, 'B' => 2], 'Bdorf' => ['A' => 11, 'B' => 4, 'C' => 8]] as $name => $divisions) {
            $school = SendingSchool::factory()->create(['sending_municipality_id' => SendingMunicipality::factory()->create(['name' => $name])->id]);
            $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id]);
            foreach ($divisions as $division => $count) {
                foreach (TransitionStudent::factory()->count($count)->create(['transition_class_id' => $class->id]) as $student) {
                    TransitionForm::factory()->create(['transition_student_id' => $student->id, 'submitted_at' => now()]);
                    PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted', 'division' => $division, 'parent_consent' => 'agreed']);
                }
            }
        }
        $totals = array_column(RoundStatistics::for($round, true, HouseSight::everyone())['tables'], 'totals', 'key')['division'];
        $hidden = ['suppressed' => 'secondary'];
        $this->assertSame([21, $hidden, $hidden], [$totals['A'], $totals['B'], $totals['C']], 'laufend: kleine Zahlen bei B, zwei Totale verborgen');
        StatisticsArchive::freeze($round);

        $archive = array_column(StatisticsArchive::for($round, true)['tables'], null, 'key')['division']['rows'][0]['cells'];
        foreach (['A', 'B', 'C'] as $division) {
            $this->assertSame($totals[$division], $archive[$division], $division);
        }
        // früher festgehalten, ohne Vermerk: Regel wie bisher
        TransitionStatistic::query()->update(['published_as' => null]);
        $archive = array_column(StatisticsArchive::for($round, true)['tables'], null, 'key')['division']['rows'][0]['cells'];
        $this->assertSame([21, 6, 8], [$archive['A'], $archive['B'], $archive['C']]);
    }
}
