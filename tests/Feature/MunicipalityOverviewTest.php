<?php

namespace Tests\Feature;

use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Support\Organization;
use App\Transition\Delivery\DeliveryState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Stand der Klassenliste je Schulgemeinde in der Übersicht (#632). */
final class MunicipalityOverviewTest extends TestCase
{
    use RefreshDatabase;

    private TransitionRound $round;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-15 10:00:00');
        $this->round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
    }

    /** @param array<string, mixed> $values */
    private function delivery(array $values = [], ?SendingMunicipality $municipality = null): MunicipalityDelivery
    {
        return MunicipalityDelivery::query()->forceCreate($values + [
            'transition_round_id' => $this->round->id,
            'sending_municipality_id' => ($municipality ?? SendingMunicipality::factory()->create())->id,
            'due_on' => '2027-01-31', 'invited_at' => '2027-01-05 08:00:00',
        ]);
    }

    /** @return array<string, array{DeliveryState, array<string, mixed>, bool}> */
    public static function states(): array
    {
        return [
            'eingeladen' => [DeliveryState::Invited, [], false],
            'letzter Tag der Frist' => [DeliveryState::Invited, ['due_on' => '2027-01-15'], false],
            'Frist überschritten' => [DeliveryState::Overdue, ['due_on' => '2027-01-14'], false],
            'geliefert, nicht abgeschlossen' => [DeliveryState::InProgress, ['delivered_at' => '2027-01-10'], false],
            'geliefert, nicht abgeschlossen, Frist vorbei' => [DeliveryState::InProgress, ['delivered_at' => '2027-01-10', 'due_on' => '2027-01-14'], false],
            'abgeschlossen' => [DeliveryState::Submitted, ['delivered_at' => '2027-01-10', 'completed_at' => '2027-01-12', 'due_on' => '2027-01-14'], false],
            'nach 30 Tagen selbsttätig geschlossen' => [DeliveryState::Submitted, ['delivered_at' => '2026-12-01', 'due_on' => '2026-12-10'], false],
            'nie geliefert, längst vorbei' => [DeliveryState::Overdue, ['due_on' => '2026-12-10'], false],
            'von der Sek importiert' => [DeliveryState::Submitted, ['due_on' => '2027-01-14'], true],
            'Gemeinde arbeitet weiter' => [DeliveryState::InProgress, ['delivered_at' => '2027-01-10'], true],
            'beendet ohne Liste' => [DeliveryState::NotInvited, ['ended_at' => '2027-01-11'], false],
            'beendet mit Liste' => [DeliveryState::Submitted, ['ended_at' => '2027-01-11', 'delivered_at' => '2027-01-10'], false],
        ];
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('states')]
    public function test_stand_der_klassenliste(DeliveryState $expected, array $values, bool $imported): void
    {
        $this->assertSame($expected, DeliveryState::for($this->delivery($values), $imported));
    }

    public function test_stand_ohne_einladung(): void
    {
        $this->assertSame(DeliveryState::NotInvited, DeliveryState::for(null, false));
        $this->assertSame(DeliveryState::Submitted, DeliveryState::for(null, true));
    }

    public function test_uebersicht_liefert_den_stand_und_zaehlt_nur_uebernommene_importe(): void
    {
        $this->signIn('editor');
        [$a, $b, $c] = array_map(fn (string $name) => SendingMunicipality::factory()->create(['name' => $name]), ['Gemeinde A', 'Gemeinde B', 'Gemeinde C']);
        $this->delivery([], $a);
        ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $b->id, 'status' => 'applied']);
        ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $c->id, 'status' => 'preview']);

        $this->get('/verwaltung/schulen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lists.municipalities.0.state', 'invited')
            ->where('lists.municipalities.1.state', 'submitted')
            ->where('lists.municipalities.2.state', 'not_invited'));
    }

    public function test_andere_schule_bleibt_unsichtbar_und_zaehlt_nicht(): void
    {
        $this->signIn('editor');
        SendingMunicipality::factory()->create(['name' => 'Gemeinde A']);
        $foreign = Organization::run('01937a00-0000-7000-8000-0000000000ff', function (): TransitionRound {
            $round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
            $municipality = SendingMunicipality::factory()->create(['name' => 'Fremde Gemeinde']);
            ImportRun::factory()->create(['transition_round_id' => $round->id, 'sending_municipality_id' => $municipality->id, 'status' => 'applied']);

            return $round;
        });

        $this->get('/verwaltung/schulen?einschulung='.$foreign->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lists.round.id', $this->round->id)->has('lists.rounds', 1)
            ->has('lists.municipalities', 1)->where('lists.municipalities.0.state', 'not_invited'));
    }

    public function test_zahl_der_abfragen_waechst_nicht_mit_den_lieferungen(): void
    {
        $this->signIn('editor');
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/verwaltung/schulen')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->delivery(['delivered_at' => '2027-01-10']);
        $count(); // Aufwärmen
        $few = $count();
        for ($i = 0; $i < 4; $i++) {
            $this->delivery(['delivered_at' => '2027-01-10']);
        }

        $this->assertSame($few, $count());
    }
}
