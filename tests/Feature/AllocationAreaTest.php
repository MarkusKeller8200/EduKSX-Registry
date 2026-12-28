<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Bereich «Zuteilung» (#192, Z1 aus #189): Übersicht der laufenden Einschulung, Auswahl bei mehreren, feste
 * Menüadressen leiten auf die Seiten der Einschulung weiter. Auflage 600 (Stand nur über den Assistenten).
 * Nur erfundene Daten.
 */
final class AllocationAreaTest extends TestCase
{
    use RefreshDatabase;

    private function round(string $name, int $year, RoundStatus $status): TransitionRound
    {
        return TransitionRound::factory()->create([
            'name' => $name,
            'school_year_start' => $year,
            'status' => $status->value,
            'submission_due_on' => now()->addMonths(2)->toDateString(),
            'links_valid_until_on' => now()->addMonths(4)->toDateString(),
        ]);
    }

    public function test_ohne_laufende_einschulung_leerer_zustand(): void
    {
        $this->round('Einschulung alt', 2025, RoundStatus::Closed);
        $this->signIn('reader');
        $this->get('/verwaltung/zuteilung')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('verwaltung/zuteilung/index')
                ->where('round', null)->has('rounds', 0)->has('steps', 0));
        $this->get('/verwaltung/zuteilung/ze1')->assertRedirect('/verwaltung/zuteilung');
    }

    public function test_uebersicht_zeigt_nur_zuteilungsschritte_der_offenen_einschulung(): void
    {
        $this->round('Einschulung vorbereitet', 2028, RoundStatus::Draft);
        $open = $this->round('Einschulung offen', 2027, RoundStatus::Open);
        $this->signIn('reader');
        $this->get('/verwaltung/zuteilung')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('round.id', $open->id)
                // vorbereitete Einschulungen nur, wenn keine offen ist
                ->has('rounds', 1)
                ->has('steps', 7)
                ->where('steps.0.key', 'invite_teachers')
                ->where('steps.6.key', 'school_assignment'));
    }

    public function test_auswahl_gilt_fuer_die_sitzung_und_die_menueadressen(): void
    {
        $open = $this->round('Einschulung offen', 2027, RoundStatus::Open);
        $draft = $this->round('Einschulung zweite', 2028, RoundStatus::Open);
        $this->round('Einschulung vorbereitet', 2029, RoundStatus::Draft);
        $this->signIn('admin');

        $this->get('/verwaltung/zuteilung/ze2')->assertRedirect('/verwaltung/einschulungen/'.$draft->id.'/ze2');
        $this->get('/verwaltung/zuteilung?einschulung='.$open->id)->assertRedirect('/verwaltung/zuteilung');
        $this->get('/verwaltung/zuteilung/ze2')->assertRedirect('/verwaltung/einschulungen/'.$open->id.'/ze2');
        $this->get('/verwaltung/zuteilung?einschulung='.$draft->id)->assertRedirect('/verwaltung/zuteilung');
        $this->get('/verwaltung/zuteilung')->assertInertia(fn (AssertableInertia $page) => $page->where('round.id', $draft->id));
        $this->get('/verwaltung/zuteilung/klassen')->assertRedirect('/verwaltung/einschulungen/'.$draft->id.'/klassen');
        $this->get('/verwaltung/zuteilung/ze1')->assertRedirect('/verwaltung/einschulungen/'.$draft->id.'/pruefstand');
        $this->get('/verwaltung/zuteilung/wuensche')->assertRedirect('/verwaltung/einschulungen/'.$draft->id.'/zuteilungswuensche');
        $this->get('/verwaltung/zuteilung/schulpflege')->assertRedirect('/verwaltung/einschulungen/'.$draft->id.'/schulpflege');
        $this->get('/verwaltung/zuteilung/unbekannt')->assertNotFound();
    }

    public function test_feste_menueadressen_der_laufenden_einschulung(): void
    {
        $this->get('/verwaltung/einschulung/ablauf')->assertRedirect();
        $this->signIn('admin');
        $this->get('/verwaltung/einschulung/ablauf')->assertRedirect('/verwaltung/einschulungen');
        $open = $this->round('Einschulung offen', 2027, RoundStatus::Open);
        $base = '/verwaltung/einschulungen/'.$open->id;
        $this->get('/verwaltung/zuteilung/pruefliste')->assertRedirect($base.'/pruefliste');
        $this->get('/verwaltung/einschulung/ablauf')->assertRedirect($base.'/ablauf');
        $this->get('/verwaltung/einschulung/import')->assertRedirect($base.'/import');
        $this->get('/verwaltung/einschulung/sek-klassen')->assertRedirect($base.'/sek-klassen');
        $this->get('/verwaltung/einschulung/klasseneinteilung')->assertRedirect($base.'/klasseneinteilung');
        $this->get('/verwaltung/einschulung/klassenplaner')->assertRedirect($base.'/klasseneinteilung/planer');
        $this->get('/verwaltung/einschulung/einteilung-stand')->assertRedirect($base.'/klasseneinteilung/uebersicht');
        $this->get('/verwaltung/einschulung/escola-sammellauf')->assertRedirect('/verwaltung/escola/einschulungen/'.$open->id.'/sammellauf');
        $this->get('/verwaltung/einschulung/unbekannt')->assertNotFound();
    }

    public function test_abgeschlossene_einschulung_laesst_sich_nicht_waehlen(): void
    {
        $open = $this->round('Einschulung offen', 2027, RoundStatus::Open);
        $closed = $this->round('Einschulung alt', 2025, RoundStatus::Closed);
        $this->signIn('reader');
        $this->get('/verwaltung/zuteilung?einschulung='.$closed->id)->assertRedirect('/verwaltung/zuteilung');
        $this->get('/verwaltung/zuteilung')->assertInertia(fn (AssertableInertia $page) => $page->where('round.id', $open->id));
    }

    public function test_nur_angemeldet_und_mit_recht(): void
    {
        $this->get('/verwaltung/zuteilung')->assertRedirect();
        $user = User::factory()->withTwoFactor()->make(['email' => 'p.meier@beispielhausen.example', 'role' => 'primary_office']);
        $user->forceFill(['sending_municipality_id' => SendingMunicipality::factory()->create()->id])->save();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get('/verwaltung/zuteilung')->assertForbidden();
    }
}
