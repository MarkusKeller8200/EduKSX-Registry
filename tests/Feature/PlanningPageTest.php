<?php

namespace Tests\Feature;

use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Transition\Planning\PlanningChecklist;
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

    public function test_menuepunkt_oeffnet_die_laufende_einschulung(): void
    {
        $this->signIn('reader');
        $this->get('/verwaltung/einschulung/planung')->assertRedirect('/verwaltung/einschulungen');

        $closed = TransitionRound::factory()->create(['school_year_start' => 2028, 'status' => 'closed', 'closed_at' => now()]);
        $open = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);

        $this->get('/verwaltung/einschulung/planung')->assertRedirect('/verwaltung/einschulungen/'.$open->id);
        $this->get('/verwaltung/einschulungen/'.$open->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rounds', [
                ['id' => $closed->id, 'name' => $closed->name, 'school_year' => $closed->schoolYearLabel('lang')],
                ['id' => $open->id, 'name' => $open->name, 'school_year' => $open->schoolYearLabel('lang')],
            ])
            ->has('next_step_link'));
    }

    public function test_einzelner_termin_aendert_nur_diesen_termin(): void
    {
        $round = TransitionRound::factory()->open()->create([
            'school_year_start' => 2027, 'submission_due_on' => '2027-03-20', 'second_submission_due_on' => null, 'links_valid_until_on' => '2027-06-30',
            'info_event_on' => '2027-01-21', 'effective_on' => '2027-08-23',
            'schedule_notes' => ['effective_on' => 'Bleibt.', 'info_event_on' => 'Alt.'],
        ]);
        $url = '/verwaltung/einschulungen/'.$round->id.'/terminplan';
        $send = fn (array $data) => $this->patch($url, $data + ['lock_version' => $round->refresh()->lock_version]);

        $this->signIn('reader');
        $send(['dates' => ['info_event_on' => '2027-01-22']])->assertForbidden();

        $this->signIn('editor');
        $send(['dates' => ['info_event_on' => '2027-01-22'], 'notes' => ['info_event_on' => 'Raum reservieren.']])->assertSessionHasNoErrors();
        $round->refresh();
        $this->assertSame('2027-01-22', $round->info_event_on?->toDateString());
        $this->assertSame('2027-08-23', $round->effective_on?->toDateString());
        $this->assertEqualsCanonicalizing(['effective_on' => 'Bleibt.', 'info_event_on' => 'Raum reservieren.'], $round->schedule_notes);

        // leer entfernt den Termin und den Hinweis; ohne «notes» bleiben die Hinweise
        $send(['dates' => ['info_event_on' => null], 'notes' => ['info_event_on' => '']])->assertSessionHasNoErrors();
        $this->assertNull($round->refresh()->info_event_on);
        $send(['dates' => ['info_event_on' => '2027-01-25']])->assertSessionHasNoErrors();
        $this->assertSame(['effective_on' => 'Bleibt.'], $round->refresh()->schedule_notes);

        // Fristen der Einschulung gehen denselben Weg
        $send(['dates' => ['submission_due_on' => '2027-03-22']])->assertSessionHasNoErrors();
        $this->assertSame('2027-03-22', $round->refresh()->submission_due_on->toDateString());
    }

    public function test_einzelner_termin_prueft_wie_die_formulare(): void
    {
        $round = TransitionRound::factory()->open()->create([
            'school_year_start' => 2027, 'submission_due_on' => '2027-03-20', 'second_submission_due_on' => '2027-05-20', 'links_valid_until_on' => '2027-06-30',
            'transfer_talks_from_on' => '2027-03-01', 'transfer_talks_to_on' => '2027-03-12',
        ]);
        $url = '/verwaltung/einschulungen/'.$round->id.'/terminplan';
        $this->signIn('editor');

        foreach ([
            [['dates' => ['submission_due_on' => null]], 'dates.submission_due_on'],
            [['dates' => ['links_valid_until_on' => '2027-03-01']], 'dates.links_valid_until_on'],
            [['dates' => ['second_submission_due_on' => '2027-03-01']], 'dates.second_submission_due_on'],
            // die Frist ZE1 nach einer gespeicherten späteren Frist
            [['dates' => ['submission_due_on' => '2027-05-25']], 'dates.submission_due_on'],
            [['dates' => ['transfer_talks_to_on' => '2027-02-20']], 'dates.transfer_talks_to_on'],
            [['dates' => ['transfer_talks_from_on' => '2027-03-20']], 'dates.transfer_talks_from_on'],
            [['dates' => ['info_event_on' => '21.01.2027']], 'dates.info_event_on'],
            [['dates' => ['status' => '2027-01-01']], 'dates'],
            [['dates' => []], 'dates'],
            [['dates' => ['info_event_on' => '2027-01-21'], 'notes' => ['unbekannt' => 'x']], 'notes'],
            [['dates' => ['info_event_on' => '2027-01-21'], 'notes' => ['info_event_on' => "Zeile 1\nZeile 2"]], 'notes.info_event_on'],
        ] as [$data, $error]) {
            $this->patch($url, $data + ['lock_version' => $round->lock_version])->assertSessionHasErrors($error);
        }
        $this->patch($url, ['dates' => ['info_event_on' => '2027-01-21'], 'lock_version' => 99])->assertSessionHasErrors('lock_version');
        $this->assertSame('2027-03-20', $round->refresh()->submission_due_on->toDateString());
        $this->assertNull($round->info_event_on);

        $round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->patch($url, ['dates' => ['info_event_on' => '2027-01-21'], 'lock_version' => $round->refresh()->lock_version])->assertSessionHasErrors('schedule');
    }

    public function test_eine_geaenderte_frist_verlangt_neue_bestaetigung(): void
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        $user = $this->signIn('editor');
        PlanningChecklist::confirm($round, 'schedule', $user, (string) PlanningChecklist::evaluate($round)['schedule']['fingerprint']);
        $this->patch('/verwaltung/einschulungen/'.$round->id.'/terminplan', ['dates' => ['info_event_on' => '2027-01-21'], 'lock_version' => $round->refresh()->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame('changed', PlanningChecklist::evaluate($round->refresh())['schedule']['state']);
    }
}
