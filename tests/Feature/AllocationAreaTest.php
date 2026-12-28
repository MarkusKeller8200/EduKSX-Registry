<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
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
                ->where('round', null)->has('rounds', 0)->has('tasks', 0));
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
                ->has('tasks', 7)
                ->where('tasks.0.key', 'invite_teachers')->where('tasks.0.current', true)->where('tasks.0.status', 'pending')->where('tasks.0.status_label', 'Ausstehend')
                ->where('tasks.0.measure', ['done' => 0, 'total' => 0, 'text' => '0 von 0 Klassen eingeladen'])
                ->where('tasks.6.key', 'school_assignment')->where('tasks.6.current', false));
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

    // ── Cockpit (#758) ──────────────────────────────────────────────────────────────────────────────────────────

    /** @return array<string, array<string, mixed>> Aufgaben nach Schlüssel */
    private function tasks(string $role): array
    {
        $this->signIn($role);
        $tasks = [];
        $this->get('/verwaltung/zuteilung')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$tasks): void {
            $tasks = $page->toArray()['props']['tasks'];
        });

        return array_column($tasks, null, 'key');
    }

    public function test_stand_nach_frist_und_fehlenden_angaben(): void
    {
        $round = $this->round('Einschulung offen', 2027, RoundStatus::Open);
        TransitionClass::factory()->create(['transition_round_id' => $round->id]);
        $task = $this->tasks('reader')['invite_teachers'];
        $this->assertSame(['attention', 'Handlungsbedarf', '1 Klasse ohne Klassenlehrperson'], [$task['status'], $task['status_label'], $task['reason']]);

        $round->forceFill(['placement_from_on' => now()->addDays(10)->toDateString()])->save();
        $task = $this->tasks('reader')['review_forms'];
        $this->assertSame(['attention', 'Frist nähert sich'], [$task['status'], $task['reason']]);

        $round->forceFill(['placement_from_on' => now()->subDay()->toDateString()])->save();
        $task = $this->tasks('reader')['review_forms'];
        $this->assertSame(['overdue', 'Überfällig', null], [$task['status'], $task['status_label'], $task['reason']]);
    }

    public function test_ohne_recht_keine_zahlen_und_links_zu_ze2_schulpflege_und_einteilung(): void
    {
        // Auflagen 242, 527, 2003
        $this->round('Einschulung offen', 2027, RoundStatus::Open)->forceFill(['second_submission_due_on' => now()->subDay()->toDateString()])->save();
        $tasks = $this->tasks('reader');
        foreach (['plan_second_decision', 'school_assignment', 'appeals_and_requests'] as $key) {
            $this->assertNull($tasks[$key]['measure'], $key);
            $this->assertNull($tasks[$key]['reason'], $key);
            $this->assertSame([], $tasks[$key]['links'], $key);
        }
        $this->assertSame(['pending', null], [$tasks['plan_second_decision']['status'], $tasks['plan_second_decision']['deadline']]);

        $tasks = $this->tasks('admin');
        $this->assertSame('0 Fälle', $tasks['plan_second_decision']['measure']['text']);
        $this->assertSame(['Zuteilungswünsche', 'Schulpflege und Rekurse'], array_column($tasks['appeals_and_requests']['links'], 'label'));
    }
}
