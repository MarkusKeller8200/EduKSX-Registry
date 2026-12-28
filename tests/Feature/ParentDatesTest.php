<?php

namespace Tests\Feature;

use App\Models\TransitionRound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Termine auf der öffentlichen Seite für Eltern (#724, U106). Nur erfundene Daten. */
class ParentDatesTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-15 09:00', 'Europe/Zurich'));
        $this->round = TransitionRound::factory()->open()->create([
            'school_year_start' => 2027, 'submission_due_on' => '2027-04-02', 'links_valid_until_on' => '2027-06-30',
            'info_event_on' => '2027-01-21', 'transfer_talks_from_on' => '2027-03-01', 'transfer_talks_to_on' => '2027-03-26',
            'board_meeting_on' => '2027-05-20', 'schedule_notes' => ['info_event_on' => 'Interner Vermerk'],
        ]);
    }

    private function publish(bool $published = true, ?string $place = '19.00 Uhr, Aula Musterhausen'): void
    {
        $this->put('/verwaltung/einschulungen/'.$this->round->id.'/terminplan/eltern', [
            'lock_version' => $this->round->refresh()->lock_version, 'info_event_place' => $place, 'published' => $published,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function assertPublic(int $rounds): void
    {
        $this->withoutVite()->get('/info/eltern')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('dates', $rounds));
    }

    public function test_erst_nach_der_freigabe_oeffentlich_und_ohne_interne_angaben(): void
    {
        $this->assertPublic(0);
        $this->signIn('editor');
        $this->publish();
        auth()->logout();
        $response = $this->withoutVite()->get('/info/eltern')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->where('dates', [[
            'school_year' => $this->round->schoolYearLabel('lang'),
            'dates' => [
                ['key' => 'info_event_on', 'label' => 'Infoveranstaltung', 'from' => '2027-01-21', 'to' => null, 'place' => '19.00 Uhr, Aula Musterhausen'],
                ['key' => 'transfer_talks_from_on', 'label' => 'Übertrittsgespräche', 'from' => '2027-03-01', 'to' => '2027-03-26', 'place' => null],
            ],
        ]]));
        $this->assertStringNotContainsString('Interner Vermerk', (string) $response->getContent());
        $this->assertStringNotContainsString('2027-05-20', (string) $response->getContent());
        $this->assertStringNotContainsString($this->round->id, (string) $response->getContent());
    }

    public function test_zuruecknehmen_wirkt_sofort_und_ort_bleibt(): void
    {
        $this->signIn('editor');
        $this->publish();
        $this->assertPublic(1);
        $this->publish(false);
        $this->assertPublic(0);
        $this->assertSame('19.00 Uhr, Aula Musterhausen', $this->round->refresh()->info_event_place);
        // Freitext nie im Wortlaut in der Historie (Auflage 2157)
        $this->assertStringNotContainsString('Aula', (string) json_encode(DB::table('data_changes')->get()));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function hidden(): array
    {
        return [
            'Entwurf' => [['status' => 'draft']],
            'abgeschlossen' => [['status' => 'closed', 'closed_at' => '2026-11-14 10:00:00']],
            'gesperrt nach dem Zurückspielen' => [['restored_at' => '2026-11-14 10:00:00']],
            'wiedergeöffnet' => [['reopened_at' => '2026-11-14 10:00:00']],
            'archiviert' => [['deleted_at' => '2026-11-14 10:00:00']],
            'Schuljahr begonnen' => [['school_year_start' => 2026, 'access_ends_on' => '2026-08-01']],
        ];
    }

    /** @param  array<string, mixed>  $state */
    #[DataProvider('hidden')]
    public function test_nur_offene_einschulungen(array $state): void
    {
        $this->round->forceFill(['parent_dates_published_at' => now()])->save();
        $this->assertPublic(1);
        $this->round->forceFill($state)->save();
        $this->assertPublic(0);
    }

    public function test_nur_mit_recht_mit_aktuellem_stand_und_auf_einer_zeile(): void
    {
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/terminplan/eltern';
        $this->signIn('reader');
        $this->put($url, ['lock_version' => 0, 'published' => true])->assertForbidden();
        $this->signIn('editor');
        $this->put($url, ['lock_version' => 99, 'published' => true])->assertSessionHasErrors('lock_version');
        $version = $this->round->refresh()->lock_version;
        $this->put($url, ['lock_version' => $version, 'published' => true, 'info_event_place' => "Aula\nMusterhausen"])->assertSessionHasErrors('info_event_place');
        $this->put($url, ['lock_version' => $version, 'published' => true, 'info_event_place' => str_repeat('a', 201)])->assertSessionHasErrors('info_event_place');
        $this->assertNull($this->round->refresh()->parent_dates_published_at);
    }
}
