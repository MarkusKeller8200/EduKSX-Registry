<?php

namespace Tests\Feature;

use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Transition\Planning\PlanningChecklist;
use App\Transition\Process\RoundSchedule;
use App\Transition\RoundLock;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        // die Historie hält die Änderung fest, nie den Text des Hinweises (Auflage 1666)
        $history = (string) json_encode(DB::table(DataChanges::table())->where('subject_type', 'transition_rounds')->get(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('schedule_notes', $history);
        $this->assertStringNotContainsString('Raum reservieren', $history);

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

    public function test_einzelner_termin_nur_mit_schreibrecht_und_in_der_eigenen_organisation(): void
    {
        $round = $this->plannedRound();
        $before = $this->stored($round);
        $url = '/verwaltung/einschulungen/'.$round->id.'/terminplan';
        $data = ['dates' => ['info_event_on' => '2027-01-22'], 'notes' => ['info_event_on' => 'Neu.'], 'lock_version' => $round->lock_version];

        $this->patch($url, $data)->assertRedirect();   // nicht angemeldet
        $this->assertSame($before, $this->stored($round));
        foreach (['school_head', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->patch($url, $data)->assertForbidden();
            $this->assertSame($before, $this->stored($round), $role);
        }

        $this->signIn('editor');
        $own = config('registry.organization_id');
        config(['registry.organization_id' => '01937a00-0000-7000-8000-0000000000b2']);
        $this->patch($url, $data)->assertNotFound();
        config(['registry.organization_id' => $own]);
        $this->assertSame($before, $this->stored($round));

        $this->signIn('secretariat');
        $this->patch($url, $data)->assertSessionHasNoErrors();
        $this->assertSame('2027-01-22', $round->refresh()->info_event_on?->toDateString());
    }

    public function test_abgeschlossene_einschulung_ist_nur_lesbar(): void
    {
        $round = $this->plannedRound(['status' => 'closed', 'closed_at' => now()]);
        $before = $this->stored($round);
        $this->signIn('admin');

        foreach (['info_event_on', 'submission_due_on', 'placement_from_on'] as $field) {
            $this->patch('/verwaltung/einschulungen/'.$round->id.'/terminplan', [
                'dates' => [$field => '2027-01-22'], 'notes' => [$field => 'Neu.'], 'lock_version' => $round->lock_version,
            ])->assertSessionHasErrors(['schedule' => RoundLock::MESSAGE]);
        }
        $this->assertSame($before, $this->stored($round));
        $this->get('/verwaltung/einschulungen/'.$round->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.status', 'closed')->where('planning.editable', false)->where('round.schedule.info_event_on', '2027-01-21'));
    }

    public function test_nicht_gesendete_termine_und_hinweise_bleiben_unveraendert(): void
    {
        $round = $this->plannedRound();
        $url = '/verwaltung/einschulungen/'.$round->id.'/terminplan';
        $this->signIn('editor');
        $expected = $this->stored($round);

        // nur ein Datum
        $this->patch($url, ['dates' => ['board_meeting_on' => '2027-06-10'], 'lock_version' => $round->lock_version])->assertSessionHasNoErrors();
        $expected['dates']['board_meeting_on'] = '2027-06-10';
        $this->assertSame($expected, $this->stored($round));

        // leere Liste der Hinweise löscht nichts
        $this->patch($url, ['dates' => ['board_meeting_on' => '2027-06-11'], 'notes' => [], 'lock_version' => $round->lock_version])->assertSessionHasNoErrors();
        $expected['dates']['board_meeting_on'] = '2027-06-11';
        $this->assertSame($expected, $this->stored($round));

        // nur der Hinweis eines Termins
        $this->patch($url, ['dates' => ['board_meeting_on' => '2027-06-11'], 'notes' => ['board_meeting_on' => 'Unterlagen.'], 'lock_version' => $round->lock_version])
            ->assertSessionHasNoErrors();
        $expected['notes']['board_meeting_on'] = 'Unterlagen.';
        ksort($expected['notes']);
        $this->assertSame($expected, $this->stored($round));
    }

    public function test_fristen_am_selben_tag_und_gemeinsam_verschoben(): void
    {
        $round = $this->plannedRound();
        $url = '/verwaltung/einschulungen/'.$round->id.'/terminplan';
        $this->signIn('editor');

        // gleicher Tag wie die Frist ZE1 ist erlaubt
        $this->patch($url, ['dates' => ['second_submission_due_on' => '2027-03-20', 'links_valid_until_on' => '2027-03-20'], 'lock_version' => $round->lock_version])
            ->assertSessionHasNoErrors();
        // einzeln läge die Frist ZE1 zu spät, zusammen mit den späteren Fristen nicht
        $round->refresh();
        $this->patch($url, ['dates' => ['submission_due_on' => '2027-04-01'], 'lock_version' => $round->lock_version])->assertSessionHasErrors('dates.submission_due_on');
        $this->patch($url, ['dates' => ['submission_due_on' => '2027-04-01', 'second_submission_due_on' => null, 'links_valid_until_on' => '2027-04-02'], 'lock_version' => $round->lock_version])
            ->assertSessionHasNoErrors();
        $round->refresh();
        $this->assertSame('2027-04-01', $round->submission_due_on->toDateString());
        $this->assertNull($round->second_submission_due_on);

        // auch ohne Frist ZE2 bleibt das Ende der Links massgebend
        $this->patch($url, ['dates' => ['submission_due_on' => '2027-04-03'], 'lock_version' => $round->lock_version])->assertSessionHasErrors('dates.submission_due_on');
        $this->patch($url, ['dates' => ['links_valid_until_on' => ''], 'lock_version' => $round->lock_version])->assertSessionHasErrors('dates.links_valid_until_on');
        $this->assertSame('2027-04-02', $round->refresh()->links_valid_until_on->toDateString());
    }

    /** Die Reihenfolge des Ablaufs bleibt ein Hinweis (#66), auch beim einzelnen Termin. */
    public function test_abweichende_reihenfolge_wird_gespeichert_mit_hinweis(): void
    {
        $round = $this->plannedRound();
        $this->signIn('editor');
        $this->patch('/verwaltung/einschulungen/'.$round->id.'/terminplan', ['dates' => ['info_event_on' => '2027-04-07'], 'lock_version' => $round->lock_version])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Termin gespeichert. Bitte die Hinweise über dem Terminplan beachten.');
        $this->assertSame('2027-04-07', $round->refresh()->info_event_on?->toDateString());
        $this->assertNotSame([], RoundSchedule::hints($round));
    }

    public function test_zeitraeume_beim_einzelnen_termin(): void
    {
        $this->signIn('editor');
        foreach (RoundSchedule::RANGES as $from => [$to, $label]) {
            $round = $this->plannedRound([$from => '2027-04-26', $to => '2027-05-07']);
            $url = '/verwaltung/einschulungen/'.$round->id.'/terminplan';
            $send = fn (array $dates) => $this->patch($url, ['dates' => $dates, 'lock_version' => $round->refresh()->lock_version]);

            $send([$from => '2027-05-08', $to => '2027-05-07'])->assertSessionHasErrors(['dates.'.$to => '«'.$label.' bis» liegt nicht vor «von».']);
            $this->assertSame('2027-04-26', $round->refresh()->getAttribute($from)->toDateString());

            // ein Tag, danach beide gemeinsam später, danach nur noch «bis»
            $send([$from => '2027-05-07'])->assertSessionHasNoErrors();
            $send([$from => '2027-05-10', $to => '2027-05-12'])->assertSessionHasNoErrors();
            $this->assertSame('2027-05-12', $round->refresh()->getAttribute($to)->toDateString());
            $send([$from => null])->assertSessionHasNoErrors();
            $send([$to => '2027-04-01'])->assertSessionHasNoErrors();
            $this->assertNull($round->refresh()->getAttribute($from));
            $this->assertSame('2027-04-01', $round->getAttribute($to)->toDateString());
            $round->forceDelete();
        }
    }

    public function test_ein_unbekannter_schluessel_verwirft_die_ganze_eingabe(): void
    {
        $round = $this->plannedRound();
        $before = $this->stored($round);
        $this->signIn('editor');
        $valid = ['info_event_on' => '2027-01-22'];

        foreach ([
            [['dates' => $valid + ['closed_at' => '2027-01-01']], 'dates'],
            [['dates' => $valid + ['organization_id' => '2027-01-01']], 'dates'],
            [['dates' => $valid, 'notes' => ['info_event_on' => 'Neu.', 'name' => 'x']], 'notes'],
            [['dates' => $valid, 'notes' => ['info_event_on' => str_repeat('x', RoundSchedule::NOTE_MAX + 1)]], 'notes.info_event_on'],
            [['notes' => ['info_event_on' => 'Neu.']], 'dates'],
        ] as [$data, $error]) {
            $this->patch('/verwaltung/einschulungen/'.$round->id.'/terminplan', $data + ['lock_version' => $round->lock_version])->assertSessionHasErrors($error);
        }
        $this->patch('/verwaltung/einschulungen/'.$round->id.'/terminplan', ['dates' => $valid])->assertSessionHasErrors('lock_version');
        $this->assertSame($before, $this->stored($round));
    }

    public function test_naechster_schritt_mit_seite_und_wahl_des_schuljahrs(): void
    {
        $round = $this->plannedRound(['status' => 'draft']);
        $this->signIn('editor');
        $this->get('/verwaltung/einschulungen/'.$round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('next_step', 'Schuljahr eröffnen')
            ->where('next_step_link.href', '/verwaltung/einschulungen/'.$round->id)
            ->has('next_step_link.label')
            ->where('rounds', [['id' => $round->id, 'name' => $round->name, 'school_year' => $round->schoolYearLabel('lang')]]));
    }

    public function test_leserolle_erhaelt_das_cockpit_ohne_interne_hinweise(): void
    {
        $round = $this->plannedRound();
        $this->signIn('reader');
        $props = $this->get('/verwaltung/einschulungen/'.$round->id)->assertOk()->viewData('page')['props'];

        $this->assertStringNotContainsString('INTERN-', (string) json_encode($props));
        $this->assertArrayNotHasKey('schedule_notes', $props['round']);
        $this->assertArrayNotHasKey('default_notes', $props);
        $this->assertNotEmpty($props['print_sheet']['entries']);
        foreach ([...$props['print_sheet']['entries'], ...$props['round']['schedule_list']] as $entry) {
            $this->assertArrayNotHasKey('note', $entry);
        }
        $this->assertFalse($props['planning']['editable']);
        $this->assertArrayNotHasKey('contacts', $props['planning']);
        $this->assertSame(['id', 'name', 'school_year'], array_keys($props['rounds'][0]));
    }

    /** Ein Tippfehler im Namen einer Angabe bliebe sonst unbemerkt: TypeScript prüft nicht, was der Server liefert. */
    public function test_die_seite_liest_nur_angaben_die_der_server_liefert(): void
    {
        $source = (string) file_get_contents(resource_path('js/pages/verwaltung/runden/show.tsx'));
        $this->assertSame(1, preg_match('/export default function RoundShow\(\{(.*?)\n\}: \{/s', $source, $match));
        preg_match_all('/^    (\w+)(?::|,)/m', $match[1], $names);
        $this->assertContains('planning', $names[1]);

        $this->signIn('admin');
        $props = $this->get('/verwaltung/einschulungen/'.$this->plannedRound()->id)->assertOk()->viewData('page')['props'];
        $this->assertSame([], array_values(array_diff($names[1], array_keys($props))), 'Diese Angaben liefert der Server nicht.');
    }

    /** @param  array<string, mixed>  $attributes */
    private function plannedRound(array $attributes = []): TransitionRound
    {
        return TransitionRound::factory()->open()->create($attributes + [
            'school_year_start' => 2027, 'submission_due_on' => '2027-03-20', 'second_submission_due_on' => '2027-05-20', 'links_valid_until_on' => '2027-06-30',
            'placement_requests_due_on' => '2027-04-15', 'info_event_on' => '2027-01-21', 'board_meeting_on' => '2027-06-09', 'effective_on' => '2027-08-23',
            'transfer_talks_from_on' => '2027-03-01', 'transfer_talks_to_on' => '2027-03-12',
            'schedule_notes' => ['info_event_on' => 'INTERN-Raum', 'submission_due_on' => 'INTERN-Frist'],
        ])->refresh();
    }

    /** @return array{dates: array<string, string|null>, notes: array<string, string>} gespeicherter Stand, Hinweise nach Schlüssel sortiert */
    private function stored(TransitionRound $round): array
    {
        $round->refresh();
        $dates = [];
        foreach (RoundSchedule::noteKeys() as $key) {
            $dates[$key] = $round->getAttribute($key)?->toDateString();
        }
        $notes = $round->schedule_notes ?? [];
        ksort($notes);

        return ['dates' => $dates, 'notes' => $notes];
    }
}
