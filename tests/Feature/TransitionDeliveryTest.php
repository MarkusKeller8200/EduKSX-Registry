<?php

namespace Tests\Feature;

use App\Access\Ident\IdentStatus;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Support\Organization;
use App\Transition\IdentTransitionClient;
use App\Transition\RestoreHold;
use App\Transition\TransitionDelivery;
use App\Transition\TransitionReporting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ConfirmsPlanning;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Versand der Meldung zum Übertritt an EduKSX-Ident (#510 Paket 4, KONZEPT-IDENT IA11, UT3, UT8, UT10) gegen einen Ersatz, der sich nach
 * dem Schema verhält. Mit echtem Ident ist nichts erprobt. Alle Angaben sind erfunden.
 */
final class TransitionDeliveryTest extends TestCase
{
    use ConfirmsPlanning, RefreshDatabase, TransitionFixtures;

    /** @var array<string, array<string, mixed>> Stand des Ersatzes für Ident je Übertritt */
    private array $ident = [];

    /** @var int|array<string, mixed>|'down'|null Antwort statt des üblichen Verhaltens */
    private int|array|string|null $answer = null;

    /** @var (callable(): void)|null geschieht, während die Meldung unterwegs ist */
    private mixed $during = null;

    /** @var list<Request> */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 10:00:00');
        Mail::fake();
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027, 'links_valid_until_on' => '2027-06-30', 'status' => 'draft'])->save();
        $this->signIn('admin');
        config(['registry.ident_transitions' => ['enabled' => true, 'url' => 'https://ident.example/', 'token' => 'fake-token-0001']]);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->respond($request));
    }

    private function respond(Request $request): mixed
    {
        $this->requests[] = $request;
        if (($during = $this->during) !== null) {
            $this->during = null;
            $during();
        }
        if ($this->answer === 'down') {
            throw new ConnectionException('nicht erreichbar');
        }
        if (is_int($this->answer)) {
            return Http::response(['message' => 'Text der Antwort'], $this->answer);
        }
        if (is_array($this->answer)) {
            return Http::response($this->answer);
        }
        $id = basename($request->url());
        $known = $this->ident[$id] ?? null;
        if ($request->method() === 'GET') {
            return $known === null ? Http::response([], 404) : Http::response($this->state($known));
        }
        $report = $request->data();
        $newer = $known === null || ($known['state'] === 'open' && $report['sequence'] > $known['sequence']);
        if (! $newer && $known !== $report) {
            return Http::response($this->state($known), 409);
        }
        $this->ident[$id] = $report;

        return Http::response($this->state($report));
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function state(array $report): array
    {
        return ['transition_id' => $report['transition_id'], 'organization_id' => $report['organization_id'], 'state' => $report['state'],
            'sequence' => $report['sequence'], 'generated_at' => '2027-02-01T09:00:00Z'];
    }

    /** @param  array<string, mixed>  $more */
    private function act(string $action, array $more = []): TransitionScope
    {
        if ($action === 'eroeffnen') {
            $this->confirmPlanning($this->round->refresh());
        }
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/'.$action, ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version] + $more)
            ->assertSessionHasNoErrors();

        return $this->scope();
    }

    private function scope(): TransitionScope
    {
        return TransitionScope::query()->where('transition_round_id', $this->round->id)->sole();
    }

    private function addClass(string $name): void
    {
        TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => $name]);
    }

    /** @return array{0: int, 1: string|null, 2: int|null} */
    private function lastAttempt(): array
    {
        $scope = $this->scope();

        return [$scope->attempts, $scope->last_error, $scope->next_attempt_at === null ? null : (int) round(now()->diffInMinutes($scope->next_attempt_at))];
    }

    public function test_meldet_eroeffnen_aendern_und_abschliessen(): void
    {
        $scope = $this->act('eroeffnen');
        // ausgelöst wird der Versand nie durch die Anfrage selbst (UT10)
        $this->assertCount(0, $this->requests);
        $this->artisan('registry:uebertritte-melden')->assertSuccessful();
        $request = $this->requests[0];
        $this->assertSame(['PUT', 'https://ident.example/api/v1/transitions/'.$scope->reference, ['Bearer fake-token-0001']],
            [$request->method(), $request->url(), $request->header('Authorization')]);
        $this->assertSame(TransitionReporting::report($scope), $request->data());
        $this->assertSame(0, TransitionReporting::pending()->count());

        // nichts Neues: keine weitere Meldung
        TransitionDelivery::send();
        $this->assertCount(1, $this->requests);

        $this->addClass('6x');
        $this->assertSame(['confirmed' => 1, 'failed' => 0], TransitionDelivery::send());
        $this->act('abschliessen');
        $this->assertSame(['confirmed' => 1, 'failed' => 0], TransitionDelivery::send());
        $this->assertSame(['closed', 3], [$this->ident[$scope->reference]['state'], $this->ident[$scope->reference]['sequence']]);
        $this->assertCount($this->round->classes()->count(), $this->ident[$scope->reference]['classes']);
        $this->assertNull(TransitionReporting::closingPendingSince($this->round));

        // Wiederöffnen erreicht Ident nie (UT8)
        $this->act('wieder-oeffnen', ['reason' => 'correction']);
        $this->addClass('6y');
        TransitionDelivery::send();
        $this->assertCount(3, $this->requests);
    }

    public function test_abschluss_gelingt_ohne_ident_und_wird_ohne_ende_wiederholt(): void
    {
        $this->act('eroeffnen');
        TransitionDelivery::send();
        $this->answer = 'down';
        $this->act('abschliessen');
        $this->assertTrue($this->round->refresh()->isClosed());
        foreach ([1, 2, 4, 8, 16, 32, 64, 128, 256, 360, 360, 360, 360] as $i => $minutes) {
            TransitionDelivery::send();
            $this->assertSame([$i + 1, 'unreachable', $minutes], $this->lastAttempt());
            // vor der Zeit kein weiterer Versuch
            TransitionDelivery::send();
            $this->assertSame($i + 1, $this->scope()->attempts);
            $this->travel($minutes)->minutes();
        }
        $line = collect(IdentStatus::checks())->firstWhere('name', 'Übertritt');
        $this->assertStringContainsString('nicht erreichbar', (string) ($line['text'] ?? ''));

        // auch nach dem Ausschalten geht der ausstehende Abschluss hinaus (Auflage 1511)
        config(['registry.ident_transitions.enabled' => false]);
        $this->answer = null;
        $this->assertSame(['confirmed' => 1, 'failed' => 0], TransitionDelivery::send());
        $this->assertSame([0, null, null], $this->lastAttempt());
    }

    public function test_ungueltige_antworten_bestaetigen_nichts(): void
    {
        $scope = $this->act('eroeffnen');
        $valid = $this->state(TransitionReporting::report($scope));
        $answers = [
            [401, 'unauthorized'], [403, 'unauthorized'], [404, 'unknown'], [422, 'rejected'], [302, 'rejected'], [429, 'unreachable'], [500, 'unreachable'],
            [['transition_id' => 'b7a1d2c3-5e6f-4a7b-8c9d-0e1f2a3b4c5d'] + $valid, 'invalid'],
            [['organization_id' => 'b7a1d2c3-5e6f-4a7b-8c9d-0e1f2a3b4c5d'] + $valid, 'invalid'],
            [['sequence' => '1'] + $valid, 'invalid'], [['sequence' => 1_000_000_001] + $valid, 'invalid'], [['state' => 'offen'] + $valid, 'invalid'],
            [$valid + ['personen' => 3], 'invalid'], [array_diff_key($valid, ['generated_at' => 1]), 'invalid'], [['generated_at' => 'heute Z'] + $valid, 'invalid'],
        ];
        foreach ($answers as [$answer, $error]) {
            $this->answer = $answer;
            $this->travel(1)->days();
            TransitionDelivery::send();
            $this->assertSame($error, $this->scope()->last_error);
            $this->assertNull($this->scope()->confirmed_sequence);
            $this->assertArrayHasKey($error, IdentTransitionClient::ERRORS);
        }
        $this->assertStringNotContainsString('Text der Antwort', (string) json_encode([DB::table('transition_scopes')->get(), DB::table('security_events')->get()]));
    }

    public function test_ohne_einrichtung_oder_mit_echten_daten_geht_nichts_hinaus(): void
    {
        $this->act('eroeffnen');
        foreach ([['url' => null], ['url' => 'http://ident.example'], ['token' => ' ']] as $missing) {
            config(['registry.ident_transitions' => $missing + ['enabled' => true, 'url' => 'https://ident.example', 'token' => 'fake-token-0001']]);
            $this->travel(1)->days();
            TransitionDelivery::send();
            $this->assertSame('not_configured', $this->scope()->last_error);
            // Ident kennt den Übertritt dadurch nicht
            $this->assertNull($this->scope()->reported_at);
            $this->assertSame('error', collect(IdentStatus::checks())->firstWhere('name', 'Übertritt')['status'] ?? null);
        }
        config(['registry.ident_transitions' => ['enabled' => true, 'url' => 'https://ident.example', 'token' => 'fake-token-0001']]);
        $this->travel(1)->days();
        foreach (['production', 'irgendwas'] as $environment) {
            $this->app['env'] = $environment;
            TransitionDelivery::send();
            TransitionDelivery::reconcile();
        }
        $this->app['env'] = 'testing';
        $this->assertCount(0, $this->requests);
    }

    public function test_holt_nach_dem_zurueckspielen_einer_sicherung_auf(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionDelivery::send();
        $this->addClass('6x');
        $this->addClass('6y');
        TransitionDelivery::send();
        // Registry zurückgespielt: kennt nur noch Nummer 1
        DB::table('transition_scopes')->update(['sequence' => 1, 'confirmed_sequence' => 1]);
        $this->assertSame(1, TransitionDelivery::reconcile()['differences']);
        $this->assertSame(['confirmed' => 1, 'failed' => 0], TransitionDelivery::send());
        $this->assertSame([4, 4], [$this->scope()->sequence, $this->ident[$scope->reference]['sequence']]);
        $this->assertSame(['differences' => 0, 'failed' => 0], TransitionDelivery::reconcile());

        // Ident zurückgespielt: kennt den Übertritt nicht mehr
        $this->ident = [];
        $this->assertSame(1, TransitionDelivery::reconcile()['differences']);
        $this->assertSame(['confirmed' => 1, 'failed' => 0], TransitionDelivery::send());
        $this->assertSame(1, DB::table('security_events')->where('action', 'transition.ident_differs')->count());
    }

    public function test_gleiche_nummer_mit_anderem_inhalt_wird_mit_hoeherer_neu_gemeldet(): void
    {
        $scope = $this->act('eroeffnen');
        $this->ident[$scope->reference] = ['classes' => []] + TransitionReporting::report($scope);
        $this->assertSame(['confirmed' => 0, 'failed' => 1], TransitionDelivery::send());
        $this->assertSame([1, 'outdated', 1], $this->lastAttempt());
        $this->travel(1)->minutes();
        $this->assertSame(['confirmed' => 1, 'failed' => 0], TransitionDelivery::send());
        $this->assertSame(2, $this->scope()->confirmed_sequence);
    }

    public function test_abschluss_in_ident_gilt(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionDelivery::send();
        $this->ident[$scope->reference]['state'] = 'closed';
        $this->ident[$scope->reference]['sequence'] = 7;
        $this->assertSame(1, TransitionDelivery::reconcile()['differences']);
        $this->assertSame([TransitionScope::CLOSED, 7, 7], [$this->scope()->state, $this->scope()->sequence, $this->scope()->confirmed_sequence]);
        $this->assertSame('open', $this->round->refresh()->status->value);
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page->where('ident_closed_first', true)->where('ident_closing_pending_since', null));
        $this->assertSame(0, TransitionReporting::pending()->count());
        $this->assertSame(['differences' => 0, 'failed' => 0], TransitionDelivery::reconcile());
        // der spätere Abschluss der Einschulung ändert daran nichts
        $this->act('abschliessen');
        $this->assertSame(0, TransitionReporting::pending()->count());
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page->where('ident_closed_first', false));
    }

    public function test_geloeschter_abgeschlossener_uebertritt_wird_nicht_neu_gemeldet(): void
    {
        $this->act('eroeffnen');
        TransitionDelivery::send();
        $this->act('abschliessen');
        TransitionDelivery::send();
        $this->ident = [];
        $this->assertSame(['differences' => 0, 'failed' => 0], TransitionDelivery::reconcile());
        $this->assertSame(['confirmed' => 0, 'failed' => 0], TransitionDelivery::send());
        $this->assertSame([], $this->ident);
    }

    public function test_bestehende_einschulungen_nimmt_erst_der_befehl_auf(): void
    {
        $this->round->forceFill(['status' => 'open'])->save();
        TransitionDelivery::send();
        $this->assertCount(0, $this->requests);
        config(['registry.ident_transitions.enabled' => false]);
        $this->artisan('registry:uebertritte-melden --erfassen')->assertFailed();
        config(['registry.ident_transitions.enabled' => true]);
        $this->artisan('registry:uebertritte-melden --erfassen')->assertSuccessful();
        $this->assertSame(1, $this->scope()->confirmed_sequence);
        $this->assertSame(0, TransitionDelivery::adopt());

        // wiedergeöffnete nie
        DB::table('transition_scopes')->delete();
        TransitionRound::query()->whereKey($this->round->id)->toBase()->update(['reopened_at' => now()]);
        $this->assertSame(0, TransitionDelivery::adopt());
    }

    public function test_von_hand_erledigen_erst_nach_12_monaten(): void
    {
        $this->act('eroeffnen');
        TransitionDelivery::send();
        $this->answer = 'down';
        $this->act('abschliessen');
        $command = 'registry:uebertritt-erledigen '.$this->round->id;
        $this->travelTo('2028-01-31 10:00:00');
        $this->artisan($command.' --in-ident-geprueft')->assertFailed();
        $this->travelTo('2028-02-01 10:00:00');
        $this->artisan($command)->assertFailed();
        $this->assertSame(1, TransitionReporting::pending()->count());
        $this->artisan($command.' --in-ident-geprueft')->assertSuccessful();
        $this->assertSame(0, TransitionReporting::pending()->count());
        $this->assertSame(1, DB::table('security_events')->where('action', 'transition.settled_by_hand')->count());
    }

    public function test_abschluss_waehrend_eines_scheiternden_versands_geht_sofort_hinaus(): void
    {
        $this->act('eroeffnen');
        $this->answer = 'down';
        DB::table('transition_scopes')->update(['attempts' => 9]);
        $this->during = fn () => $this->act('abschliessen');
        TransitionDelivery::send();
        $this->assertSame([0, null, null], $this->lastAttempt());
        $this->answer = null;
        $this->assertSame(['confirmed' => 1, 'failed' => 0], TransitionDelivery::send());
        $this->assertSame('closed', $this->ident[$this->scope()->reference]['state']);
    }

    public function test_verspaetete_bestaetigung_laesst_den_abschluss_ausstehen(): void
    {
        $this->act('eroeffnen');
        $this->during = fn () => $this->act('abschliessen');
        TransitionDelivery::send();
        $this->assertSame([1, 2], [$this->scope()->confirmed_sequence, $this->scope()->sequence]);
        TransitionDelivery::send();
        $this->assertSame(0, TransitionReporting::pending()->count());
    }

    public function test_nach_abschluss_in_ident_beginnt_die_frist_neu_und_nichts_wird_doppelt_gemeldet(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionDelivery::send();
        $this->travel(60)->days();
        $this->ident[$scope->reference]['state'] = 'closed';   // Nummer bleibt 1
        $this->assertSame(1, TransitionDelivery::reconcile()['differences']);
        $this->assertSame(['reports' => 0, 'scopes' => 0], TransitionReporting::prune());
        $this->travel(29)->days();
        $this->assertSame(['differences' => 0, 'failed' => 0], TransitionDelivery::reconcile());
        $this->assertSame(0, TransitionReporting::prune()['reports']);
        $this->travel(1)->days();
        $this->assertSame(1, TransitionReporting::prune()['reports']);
        $this->assertSame(1, DB::table('security_events')->where('action', 'transition.ident_differs')->count());
    }

    public function test_abgleich_wartet_bei_ausstehendem_stand_nicht_und_meldet_keine_abweichung(): void
    {
        $this->act('eroeffnen');
        TransitionDelivery::send();
        $this->answer = 'down';
        $this->act('abschliessen');
        TransitionDelivery::send();
        $this->answer = null;
        $this->artisan('registry:uebertritte-melden --abgleich')->expectsOutputToContain('Abweichungen: 0. Nicht prüfbar: 0.')->assertSuccessful();
        $this->assertSame(0, TransitionReporting::pending()->count());
        $this->assertSame(0, DB::table('security_events')->where('action', 'transition.ident_differs')->count());
    }

    public function test_aenderung_waehrend_des_abgleichs_ist_keine_abweichung(): void
    {
        $this->act('eroeffnen');
        TransitionDelivery::send();
        $this->during = function (): void {
            $this->addClass('6x');
            TransitionDelivery::send();
        };
        $this->assertSame(['differences' => 0, 'failed' => 0], TransitionDelivery::reconcile());
        $this->assertSame([2, 2], [$this->scope()->sequence, $this->scope()->confirmed_sequence]);
    }

    public function test_scheiternder_abgleich_ist_unter_system_sichtbar(): void
    {
        $this->act('eroeffnen');
        TransitionDelivery::send();
        $line = fn (): string => (string) (collect(IdentStatus::checks())->firstWhere('name', 'Übertritt')['text'] ?? '');
        foreach ([401 => 'lehnt das Dienst-Token ab', 503 => 'nicht erreichbar'] as $status => $text) {
            $this->answer = $status;
            $this->assertSame(['differences' => 0, 'failed' => 1], TransitionDelivery::reconcile());
            $this->assertStringContainsString($text, $line());
        }
        $this->answer = null;
        TransitionDelivery::reconcile();
        $this->assertStringNotContainsString('Ursache', $line());
    }

    public function test_bei_ausfall_wartet_nur_der_erste_von_mehreren_uebertritten(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionDelivery::send();
        $copy = (new TransitionScope)->forceFill(['reference' => 'b7a1d2c3-5e6f-4a7b-8c9d-0e1f2a3b4c5d', 'transition_round_id' => null] + collect($scope->getAttributes())->except('id')->all());
        $copy->save();
        TransitionScope::query()->toBase()->update(['reported_at' => now(), 'confirmed_sequence' => 1, 'confirmed_at' => now()]);
        $this->requests = [];
        $this->answer = 'down';
        $this->assertSame(['differences' => 0, 'failed' => 1], TransitionDelivery::reconcile());
        $this->assertCount(1, $this->requests);
        TransitionScope::query()->toBase()->update(['confirmed_sequence' => null]);
        $this->assertSame(['confirmed' => 0, 'failed' => 1], TransitionDelivery::send());
        $this->assertCount(2, $this->requests);
    }

    public function test_von_hand_erledigen_geht_auch_ohne_einschulung(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionDelivery::send();
        $this->answer = 'down';
        $this->act('abschliessen');
        DB::table('transition_scopes')->update(['transition_round_id' => null]);
        $this->travel(12)->months();
        $this->assertFalse(TransitionDelivery::settle('keine-uuid'));
        $this->assertFalse(TransitionDelivery::settle($this->round->id));
        $this->assertTrue(TransitionDelivery::settle($scope->id));
    }

    public function test_mit_mehreren_schulen_ist_die_schule_anzugeben(): void
    {
        $this->act('eroeffnen');
        $own = Organization::id();
        config(['registry.tenants' => ['a.example' => $own, 'b.example' => 'b7a1d2c3-5e6f-4a7b-8c9d-0e1f2a3b4c5d']]);
        $previous = Organization::current();
        Organization::set(null);
        try {
            $this->artisan('registry:uebertritte-melden --erfassen')->expectsOutputToContain('--organization=')->assertFailed();
            $this->artisan('registry:uebertritt-erledigen '.$this->round->id.' --in-ident-geprueft')->expectsOutputToContain('--organization=')->assertFailed();
            $this->artisan('registry:uebertritte-melden --organization=c7a1d2c3-5e6f-4a7b-8c9d-0e1f2a3b4c5d')->assertFailed();
            $this->artisan('registry:uebertritte-melden --organization=b7a1d2c3-5e6f-4a7b-8c9d-0e1f2a3b4c5d')->assertSuccessful();
            $this->assertCount(0, $this->requests);
            $this->artisan('registry:uebertritte-melden --organization='.$own)->assertSuccessful();
            $this->assertCount(1, $this->requests);
            Organization::callForEachTenant('registry:uebertritte-melden', true);
        } finally {
            Organization::set($previous);
        }
    }

    /** Nach dem Zurückspielen geht der unbestätigte offene Stand nicht hinaus und wird nicht neu nummeriert (Auflage 1516). */
    public function test_gesperrte_einschulung_meldet_erst_nach_dem_bestaetigen(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionDelivery::send();
        $reported = $this->ident[$scope->reference];
        // Ident kennt einen neueren Stand als die Sicherung; dazu steht hier eine Änderung aus
        $this->ident[$scope->reference]['sequence'] = 7;
        RestoreHold::hold();
        $this->requests = [];
        $this->assertSame(['differences' => 0, 'failed' => 0], TransitionDelivery::reconcile());
        $this->addClass('6y');
        $sequence = $this->scope()->sequence;
        TransitionDelivery::send();
        TransitionDelivery::reconcile();
        $this->assertSame(['GET'], array_values(array_unique(array_map(fn (Request $r): string => $r->method(), $this->requests))));
        $this->assertSame($sequence, $this->scope()->sequence);
        $this->assertSame($reported['classes'], $this->ident[$scope->reference]['classes']);

        RestoreHold::confirm($this->round->refresh());
        TransitionDelivery::send();
        $this->travel(5)->minutes();
        TransitionDelivery::send();
        $this->assertSame(8, $this->ident[$scope->reference]['sequence']);
        $this->assertCount(count($reported['classes']) + 1, $this->ident[$scope->reference]['classes']);
        $this->assertTrue($this->scope()->isConfirmed());
    }

    /** Den Abschluss, den Ident schon kennt, übernimmt der Abgleich auch während der Sperre, selbst wenn hier noch etwas aussteht. */
    public function test_gesperrte_einschulung_uebernimmt_den_abschluss_aus_ident(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionDelivery::send();
        $this->ident[$scope->reference]['state'] = 'closed';
        $this->ident[$scope->reference]['sequence'] = 5;
        $this->addClass('6y');
        RestoreHold::hold();
        $this->assertSame(1, TransitionDelivery::reconcile()['differences']);
        $this->assertSame(TransitionScope::CLOSED, $this->scope()->state);
        $this->assertTrue(TransitionReporting::closedInIdentOnly($this->round->refresh()));
    }

    /** Ein Abschluss geht trotz Sperre hinaus. */
    public function test_abschluss_geht_trotz_sperre_hinaus(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionDelivery::send();
        RestoreHold::hold();
        $this->act('abschliessen');
        TransitionDelivery::send();
        $this->assertSame('closed', $this->ident[$scope->reference]['state']);
    }
}
