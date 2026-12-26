<?php

namespace Tests\Feature;

use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** «Vorbereitung und Planung» enthält nur die Planung (#572); was auszog, liefern die neuen Orte. */
final class PlanningPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_einschulung_liefert_nur_die_planung(): void
    {
        $this->signIn('admin');
        $round = TransitionRound::factory()->create();

        $this->get('/verwaltung/einschulungen/'.$round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('round')
            ->missing('municipalities')
            ->missing('imports')
            ->missing('export')
            ->missing('escola_file'));
    }

    public function test_abschluss_und_export_waehlt_die_aktuelle_oder_die_gewaehlte_einschulung(): void
    {
        $this->signIn('admin');
        $this->get('/verwaltung/abschluss')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/abschluss')->where('round', null)->where('export', null)->where('escola_file', null));

        $closed = TransitionRound::factory()->create(['school_year_start' => 2026, 'status' => 'closed', 'closed_at' => now()]);
        $open = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);

        $this->get('/verwaltung/abschluss')->assertInertia(fn (AssertableInertia $page) => $page->where('round.id', $open->id)->has('rounds', 2));
        $this->get('/verwaltung/abschluss?einschulung='.$closed->id)->assertInertia(fn (AssertableInertia $page) => $page->where('round.id', $closed->id));
    }

    public function test_abschluss_und_export_nur_mit_exportrecht(): void
    {
        foreach (['reader', 'editor', 'school_head', 'secretariat'] as $role) {
            $this->signIn($role);
            $this->get('/verwaltung/abschluss')->assertForbidden();
        }
    }

    public function test_eingelesene_listen_stehen_bei_kinder_importieren(): void
    {
        $this->signIn('editor');
        $round = TransitionRound::factory()->create();
        ImportRun::factory()->create(['transition_round_id' => $round->id]);

        $this->get('/verwaltung/einschulungen/'.$round->id.'/import')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('imports', 1)->has('rounds', 1));
    }

    public function test_importe_abgeschlossener_einschulungen_bleiben_waehlbar(): void
    {
        $this->signIn('editor');
        $closed = TransitionRound::factory()->create(['school_year_start' => 2026, 'status' => 'closed', 'closed_at' => now()]);
        TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        ImportRun::factory()->create(['transition_round_id' => $closed->id]);

        $this->get('/verwaltung/einschulungen/'.$closed->id.'/import')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('imports', 1)->has('rounds', 2)->where('round.closed', true));
    }

    public function test_stand_je_gemeinde_waehlt_die_offene_oder_die_gewaehlte_einschulung(): void
    {
        $this->signIn('editor');
        $closed = TransitionRound::factory()->create(['school_year_start' => 2026, 'status' => 'closed', 'closed_at' => now()]);
        $open = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);

        $this->get('/verwaltung/schulen')->assertInertia(fn (AssertableInertia $page) => $page->where('lists.round.id', $open->id)->has('lists.rounds', 2));
        $this->get('/verwaltung/schulen?einschulung='.$closed->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lists.round.id', $closed->id)->where('lists.accessible', false));
    }

    public function test_stand_je_gemeinde_ohne_einschulung(): void
    {
        $this->signIn('editor');
        SendingMunicipality::factory()->create();

        $this->get('/verwaltung/schulen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lists.round', null)->where('lists.municipalities', []));
    }
}
