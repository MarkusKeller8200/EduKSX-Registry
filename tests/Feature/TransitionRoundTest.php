<?php

namespace Tests\Feature;

use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Einschulung anlegen und bearbeiten (Story B1, Bildschirme V1/V2).
 */
final class TransitionRoundTest extends TestCase
{
    use RefreshDatabase;

    public function test_fruehere_adressen_runden_leiten_weiter(): void
    {
        $this->signIn('editor');
        $round = TransitionRound::factory()->create();

        $this->get('/verwaltung/runden')->assertRedirect('/verwaltung/einschulungen')->assertStatus(301);
        $this->get('/verwaltung/runden/'.$round->id.'/klassen')->assertRedirect('/verwaltung/einschulungen/'.$round->id.'/klassen')->assertStatus(301);
    }

    public function test_standardname_einschulung(): void
    {
        // geschütztes Leerzeichen nach «SJ» (Guideline §6.1, DS18)
        $this->assertSame("Einschulung SJ\u{00A0}27/28", TransitionRound::defaultName(2027));
        $this->assertSame("Einschulung SJ\u{00A0}99/00", TransitionRound::defaultName(2099));
        $this->assertSame("Einschulung SJ\u{00A0}09/10", TransitionRound::defaultName(2109));
    }

    public function test_runde_anlegen(): void
    {
        $this->signIn('editor');

        $response = $this->post('/verwaltung/einschulungen', [
            'school_year_start' => 2027,
            'submission_due_on' => '2027-03-31',
            'second_submission_due_on' => '2027-05-15',
            'links_valid_until_on' => '2027-06-15',
        ]);

        $round = TransitionRound::query()->firstOrFail();
        $response->assertRedirect('/verwaltung/einschulungen/'.$round->id);
        $this->assertSame("Einschulung SJ\u{00A0}27/28", $round->name);
        $this->assertSame('draft', $round->status->value);
        $this->assertSame('2027-03-31', $round->submission_due_on->toDateString());
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'transition_rounds')->where('action', 'created')->exists());

        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/index')
            ->has('rounds', 1)
            ->where('rounds.0.name', "Einschulung SJ\u{00A0}27/28")
            ->where('rounds.0.school_year', "SJ\u{00A0}27/28")
            ->where('rounds.0.status_label', 'Vorbereitet'));

        $this->get('/verwaltung/einschulungen/'.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/show')
            ->where('round.school_year', "SJ\u{00A0}27/28"));
    }

    public function test_nur_eine_runde_je_schuljahr(): void
    {
        TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->signIn('editor');

        $this->post('/verwaltung/einschulungen', [
            'school_year_start' => 2027,
            'submission_due_on' => '2027-03-31',
            'links_valid_until_on' => '2027-06-15',
        ])->assertSessionHasErrors(['school_year_start' => 'Für dieses Schuljahr gibt es schon eine Einschulung.']);
        $this->assertSame(1, TransitionRound::query()->count());
    }

    public function test_fristen_werden_geprueft(): void
    {
        $this->signIn('editor');

        $this->post('/verwaltung/einschulungen', [
            'school_year_start' => 2027,
            'submission_due_on' => '2027-03-31',
            'second_submission_due_on' => '2027-03-01',
            'links_valid_until_on' => '2027-02-01',
        ])->assertSessionHasErrors(['second_submission_due_on', 'links_valid_until_on']);
    }

    public function test_bearbeiten_mit_veraltetem_stand_wird_abgelehnt(): void
    {
        $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->signIn('editor');
        $data = ['school_year_start' => 2027, 'name' => 'Einschulung SJ 27/28 (Probe)', 'submission_due_on' => '2027-04-15', 'links_valid_until_on' => '2027-06-30'];

        $this->put('/verwaltung/einschulungen/'.$round->id, $data + ['lock_version' => 0])->assertRedirect('/verwaltung/einschulungen/'.$round->id);
        $round->refresh();
        $this->assertSame('draft', $round->status->value);
        $this->assertSame('2027-04-15', $round->submission_due_on->toDateString());
        $this->assertSame(1, $round->lock_version);

        // zweites Fenster mit altem Stand
        $this->put('/verwaltung/einschulungen/'.$round->id, $data + ['lock_version' => 0, 'name' => 'Anders'])->assertSessionHasErrors('lock_version');
        $this->assertSame('Einschulung SJ 27/28 (Probe)', $round->refresh()->name);
    }

    public function test_geloeschte_runde_ist_nicht_mehr_erreichbar(): void
    {
        $round = TransitionRound::factory()->create();
        $round->delete();
        $this->signIn('reader');

        $this->get('/verwaltung/einschulungen/'.$round->id)->assertNotFound();
        $this->assertSoftDeleted('transition_rounds', ['id' => $round->id]);
    }

    public function test_rundenuebersicht_mit_fester_zahl_abfragen(): void
    {
        $this->signIn('editor');
        $round = TransitionRound::factory()->create();
        $other = TransitionRound::factory()->create(['school_year_start' => $round->school_year_start + 1]);

        // je Gemeinde eine Schule mit $classes Klassen zu je zwei Kindern; dazu eine Klasse einer anderen Einschulung
        $n = 0;
        $build = function (int $municipalities, int $classes) use ($round, $other, &$n): void {
            for ($m = 0; $m < $municipalities; $m++) {
                $n++;
                $school = SendingSchool::factory()->create([
                    'sending_municipality_id' => SendingMunicipality::factory()->create(['name' => 'Erfundene Gemeinde '.$n]),
                    'name' => 'Schulhaus Erfunden '.$n,
                ]);
                for ($c = 0; $c < $classes; $c++) {
                    $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => '6'.chr(97 + $c)]);
                    TransitionStudent::factory()->count(2)->create(['transition_class_id' => $class->id]);
                }
                TransitionClass::factory()->create(['transition_round_id' => $other->id, 'sending_school_id' => $school->id, 'name' => '6z']);
            }
        };
        // Liste der Abfragen (ohne Werte), damit ein Unterschied im Fehlerfall sichtbar ist
        $queries = function () use ($round): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/verwaltung/schulen?einschulung='.$round->id)->assertOk();
            DB::disableQueryLog();

            // Platzhalterlisten von Eager Loading («in (?, ?, …)») wachsen mit den Daten, nicht die Zahl der Abfragen
            return array_map(fn (array $query): string => (string) preg_replace('/in \\(\\?(, \\?)*\\)/', 'in (…)', (string) $query['query']), DB::getQueryLog());
        };

        $build(2, 1);
        $queries(); // Aufwärmen (einmalige Abfragen von Middleware und Caches)
        $few = $queries();
        $build(6, 3);
        $many = $queries();

        $this->assertSame($few, $many, 'Die Zahl der Abfragen darf nicht mit Gemeinden und Klassen wachsen.');
        $this->get('/verwaltung/schulen?einschulung='.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('lists.municipalities', 8)
            ->where('lists.municipalities.0.name', 'Erfundene Gemeinde 1')
            ->where('lists.municipalities.0.classes_count', 1)
            ->where('lists.municipalities.0.students_count', 2)
            ->where('lists.municipalities.7.classes_count', 3)
            ->where('lists.municipalities.7.students_count', 6));
    }
}
