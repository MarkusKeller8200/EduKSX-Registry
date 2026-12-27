<?php

namespace Tests\Feature;

use App\Models\TransitionRound;
use App\Support\SchoolHolidays;
use App\Transition\Overview\ScheduleSteps;
use App\Transition\Process\RoundSchedule;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Terminprüfung (#666) und Verbindung des Terminplans mit dem Ablauf (#665). Nur erfundene Daten. */
class ScheduleCheckTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-15 09:00', 'Europe/Zurich'));
        app(Settings::class)->set([SchoolHolidays::SETTING => "Frühlingsferien 26.04.2027–07.05.2027\nPfingstmontag 17.05.2027–17.05.2027"]);
        $this->round = TransitionRound::factory()->open()->create([
            'school_year_start' => 2027, 'submission_due_on' => '2027-04-02', 'second_submission_due_on' => null, 'links_valid_until_on' => '2027-06-30',
            'placement_from_on' => '2027-04-26', 'placement_to_on' => '2027-05-07',
        ]);
    }

    private function url(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/terminplan';
    }

    /** @param  array<string, mixed>  $change */
    private function confirm(array $change = []): TestResponse
    {
        $check = RoundSchedule::checks($this->round->refresh())[0];

        return $this->patch($this->url().'/pruefung', $change + [
            'key' => $check['key'], 'fingerprint' => $check['fingerprint'], 'confirmed' => true, 'lock_version' => $this->round->lock_version,
        ]);
    }

    public function test_zeitraum_gegen_ferien(): void
    {
        $periods = SchoolHolidays::parse("Frühlingsferien 26.04.2027–07.05.2027\nOstern 26.03.2027–29.03.2027\nPfingstmontag 17.05.2027–17.05.2027");
        $warning = fn (string $from, string $until): ?string => SchoolHolidays::rangeWarning(Carbon::parse($from), Carbon::parse($until), $periods);

        $this->assertSame('fällt vollständig in die Frühlingsferien (26.04.–07.05.2027)', $warning('2027-04-26', '2027-05-07'));
        $this->assertSame('fällt vollständig in die Frühlingsferien (26.04.–07.05.2027)', $warning('2027-05-01', '2027-05-02'));
        $this->assertSame('überschneidet sich mit den Frühlingsferien (26.04.–07.05.2027)', $warning('2027-04-20', '2027-04-26'));
        $this->assertSame('überschneidet sich mit den Frühlingsferien (26.04.–07.05.2027)', $warning('2027-04-20', '2027-05-20'));
        $this->assertSame('überschneidet sich mit «Ostern» (26.03.–29.03.2027) und endet an einem Samstag', $warning('2027-03-24', '2027-04-03'));
        // ein einzelner freier Tag zählt nur am Rand
        $this->assertNull($warning('2027-05-10', '2027-05-21'));
        $this->assertSame('überschneidet sich mit «Pfingstmontag» (17.05.2027)', $warning('2027-05-17', '2027-05-21'));
        $this->assertNull($warning('2027-04-12', '2027-04-23'));
        // ein Tag: wie ein Termin
        $this->assertSame('fällt auf Pfingstmontag (17.05.2027)', $warning('2027-05-17', '2027-05-17'));
        $this->assertSame('liegt im Zeitraum «Ostern» (26.03.–29.03.2027)', SchoolHolidays::warning(Carbon::parse('2027-03-26'), $periods));
    }

    public function test_nur_bis_ohne_von_wird_als_termin_geprueft(): void
    {
        $this->round->forceFill(['placement_from_on' => null])->save();
        $this->assertSame(['placement_to_on'], array_column(RoundSchedule::checks($this->round), 'key'));
    }

    public function test_bestaetigen_zuruecknehmen_und_verfall(): void
    {
        $this->signIn('editor');
        $this->confirm()->assertSessionHasNoErrors()->assertSessionHas('status', 'Überschneidung bestätigt.');
        $this->assertTrue(RoundSchedule::checks($this->round->refresh())[0]['confirmed']);
        $this->assertSame([], RoundSchedule::warnings($this->round));
        // beide Seiten zeigen denselben Stand
        $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $p) => $p->where('checks.0.confirmed', true));
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $p) => $p->where('round.schedule_checks.0.confirmed', true));

        $this->confirm(['confirmed' => false])->assertSessionHas('status', 'Bestätigung zurückgenommen.');
        $this->assertNull($this->round->refresh()->schedule_confirmations);

        // verschobener Zeitraum: wieder offen
        $this->confirm()->assertSessionHasNoErrors();
        $this->patch($this->url(), ['dates' => ['placement_to_on' => '2027-05-06'], 'lock_version' => $this->round->refresh()->lock_version])
            ->assertSessionHas('status', 'Termin gespeichert. Bitte die Hinweise zum Terminplan beachten.');
        $this->assertFalse(RoundSchedule::checks($this->round->refresh())[0]['confirmed']);

        // geänderte Ferien: wieder offen
        $this->confirm()->assertSessionHasNoErrors();
        app(Settings::class)->set([SchoolHolidays::SETTING => 'Frühlingsferien 24.04.2027–09.05.2027']);
        $this->assertFalse(RoundSchedule::checks($this->round->refresh())[0]['confirmed']);
    }

    public function test_bestaetigt_wird_nur_was_angezeigt_war(): void
    {
        $this->signIn('editor');
        $this->confirm(['fingerprint' => str_repeat('0', 64)])->assertSessionHasErrors('check');
        $this->confirm(['key' => 'info_event_on'])->assertSessionHasErrors('check');
        $this->confirm(['key' => 'unbekannt'])->assertSessionHasErrors('key');
        $this->confirm(['lock_version' => 999])->assertSessionHasErrors('check');
        $this->assertNull($this->round->refresh()->schedule_confirmations);
    }

    public function test_nur_mit_schreibrecht_und_bei_offener_einschulung(): void
    {
        $this->signIn('reader');
        $this->confirm()->assertForbidden();
        $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $p) => $p->where('editing', null)->has('checks', 1));

        $this->signIn('editor');
        $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('editing.dates.placement_to_on', '2027-05-07')->where('editing.lock_version', $this->round->lock_version));
        $check = RoundSchedule::checks($this->round)[0];
        $this->round->forceFill(['status' => 'closed', 'closed_at' => now(), 'submission_due_on' => '2027-01-10'])->save();
        $this->patch($this->url().'/pruefung', ['key' => $check['key'], 'fingerprint' => $check['fingerprint'], 'confirmed' => true,
            'lock_version' => $this->round->lock_version])->assertSessionHasErrors();
        $this->assertNull($this->round->refresh()->schedule_confirmations);
        $this->get('/verwaltung/terminplan?einschulung='.$this->round->id)->assertInertia(fn (AssertableInertia $p) => $p->where('editing', null)->where('edit_url', null)
            // abgeschlossen: nichts mehr zu prüfen, nichts überfällig
            ->where('checks', [])->where('steps.submission_due_on.overdue', false));
    }

    public function test_schritt_link_und_ueberfaellig(): void
    {
        $step = fn (string $key, string $state, ?string $deadline = '2027-01-01'): array => [
            'key' => $key, 'label' => 'Schritt '.$key, 'state' => $state, 'state_label' => $state, 'deadline' => $deadline, 'link' => null,
        ];
        $this->round->forceFill(['submission_due_on' => '2027-01-14', 'preliminary_talk_due_on' => '2027-01-15', 'second_submission_due_on' => '2027-01-10', 'links_sent_on' => '2027-01-05'])->save();
        $steps = ScheduleSteps::for([
            $step('submit_classes', 'running'), $step('parent_conversations', 'open'), $step('invite_teachers', 'open'), $step('plan_second_decision', 'open', null),
        ], $this->round);

        $this->assertTrue($steps['submission_due_on']['overdue']);
        // am Fristtag selbst noch nicht
        $this->assertFalse($steps['preliminary_talk_due_on']['overdue']);
        // Termin ohne eigene Frist
        $this->assertFalse($steps['links_sent_on']['overdue']);
        // ZE2 ohne Recht: weder Stand noch «überfällig» (Auflage 242)
        $this->assertFalse($steps['second_submission_due_on']['overdue']);
        $this->assertNull($steps['second_submission_due_on']['state_label']);
        // Schritt nicht sichtbar
        $this->assertArrayNotHasKey('placement_from_on', $steps);
        $this->assertFalse(ScheduleSteps::for([$step('submit_classes', 'done')], $this->round)['submission_due_on']['overdue']);
    }

    public function test_seite_verbindet_termine_mit_dem_ablauf(): void
    {
        $this->signIn('editor');
        $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('steps.submission_due_on.link.href', '/verwaltung/einschulungen/'.$this->round->id.'/klassen')
            ->where('steps.submission_due_on.overdue', false));
        $this->round->forceFill(['submission_due_on' => '2027-01-14'])->save();
        $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $p) => $p->where('steps.submission_due_on.overdue', true));
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $p) => $p->where('round.schedule_steps.submission_due_on.overdue', true));
    }

    public function test_gesuche_und_ze2_werden_nie_ueberfaellig_und_ze2_stand_nur_mit_recht(): void
    {
        $this->round->forceFill(['placement_requests_due_on' => '2027-01-10', 'second_submission_due_on' => '2027-01-10'])->save();
        foreach (['editor' => false, 'admin' => true] as $role => $sensitive) {
            $this->signIn($role);
            $this->get('/verwaltung/terminplan')->assertInertia(fn (AssertableInertia $p) => $p
                ->where('steps.placement_requests_due_on.overdue', false)
                ->where('steps.second_submission_due_on.overdue', false)
                ->where('steps.second_submission_due_on.state_label', fn (?string $label): bool => ($label !== null) === $sensitive));
        }
    }
}
