<?php

namespace Tests\Feature;

use App\Models\TransitionRound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Übertrittsrunde anlegen und bearbeiten (Story B1, Bildschirme V1/V2).
 */
final class TransitionRoundTest extends TestCase
{
    use RefreshDatabase;

    public function test_runde_anlegen(): void
    {
        $this->signIn('editor');

        $response = $this->post('/verwaltung/runden', [
            'school_year_start' => 2027,
            'submission_due_on' => '2027-03-31',
            'second_submission_due_on' => '2027-05-15',
            'links_valid_until_on' => '2027-06-15',
        ]);

        $round = TransitionRound::query()->firstOrFail();
        $response->assertRedirect('/verwaltung/runden/'.$round->id);
        $this->assertSame('Übertritt 2027/28', $round->name);
        $this->assertSame('draft', $round->status->value);
        $this->assertSame('2027-03-31', $round->submission_due_on->toDateString());
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'transition_rounds')->where('action', 'created')->exists());

        $this->get('/verwaltung/runden')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/index')
            ->has('rounds', 1)
            ->where('rounds.0.name', 'Übertritt 2027/28')
            ->where('rounds.0.status_label', 'Vorbereitet'));

        $this->get('/verwaltung/runden/'.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/show')
            ->where('round.school_year', '2027/28'));
    }

    public function test_nur_eine_runde_je_schuljahr(): void
    {
        TransitionRound::factory()->create(['school_year_start' => 2027]);
        $this->signIn('editor');

        $this->post('/verwaltung/runden', [
            'school_year_start' => 2027,
            'submission_due_on' => '2027-03-31',
            'links_valid_until_on' => '2027-06-15',
        ])->assertSessionHasErrors(['school_year_start' => 'Für dieses Schuljahr gibt es schon eine Runde.']);
        $this->assertSame(1, TransitionRound::query()->count());
    }

    public function test_fristen_werden_geprueft(): void
    {
        $this->signIn('editor');

        $this->post('/verwaltung/runden', [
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
        $data = ['school_year_start' => 2027, 'name' => 'Übertritt 2027/28 (Probe)', 'submission_due_on' => '2027-04-15', 'links_valid_until_on' => '2027-06-30', 'status' => 'open'];

        $this->put('/verwaltung/runden/'.$round->id, $data + ['lock_version' => 0])->assertRedirect('/verwaltung/runden/'.$round->id);
        $round->refresh();
        $this->assertSame('open', $round->status->value);
        $this->assertSame('2027-04-15', $round->submission_due_on->toDateString());
        $this->assertSame(1, $round->lock_version);

        // zweites Fenster mit altem Stand
        $this->put('/verwaltung/runden/'.$round->id, $data + ['lock_version' => 0, 'name' => 'Anders'])->assertSessionHasErrors('lock_version');
        $this->assertSame('Übertritt 2027/28 (Probe)', $round->refresh()->name);
    }

    public function test_geloeschte_runde_ist_nicht_mehr_erreichbar(): void
    {
        $round = TransitionRound::factory()->create();
        $round->delete();
        $this->signIn('reader');

        $this->get('/verwaltung/runden/'.$round->id)->assertNotFound();
        $this->assertSoftDeleted('transition_rounds', ['id' => $round->id]);
    }
}
