<?php

namespace Tests\Feature;

use App\Access\Ident\IdentStatus;
use App\Models\TransitionClass;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Support\Organization;
use App\Transition\TransitionReporting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Opis\JsonSchema\Validator;
use Tests\Concerns\ConfirmsPlanning;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Meldung zum Übertritt an EduKSX-Ident (#510 Paket 3, KONZEPT-IDENT UT2, UT3, UT8, Auflagen 1509–1512): Inhalt nach Schema, ausstehender
 * Stand, Schalter und Sperre, Löschung. Versand: TransitionDeliveryTest. Alle Angaben sind erfunden.
 */
final class TransitionReportingTest extends TestCase
{
    use ConfirmsPlanning, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 10:00:00');
        Mail::fake();
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027, 'links_valid_until_on' => '2027-06-30', 'status' => 'draft'])->save();
        $this->signIn('admin');
        config(['registry.ident_transitions' => ['enabled' => true, 'url' => 'https://ident.example', 'token' => 'fake-token-0001']]);
    }

    /** @param  array<string, mixed>  $more */
    private function act(string $action, array $more = []): TransitionScope
    {
        if ($action === 'eroeffnen') {
            $this->confirmPlanning($this->round->refresh());
        }
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/'.$action, ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version] + $more)
            ->assertSessionHasNoErrors();
        $this->round->refresh();

        return $this->scope();
    }

    private function scope(): TransitionScope
    {
        return TransitionScope::query()->where('transition_round_id', $this->round->id)->sole();
    }

    private function assertMatchesSchema(TransitionScope $scope): void
    {
        // Kopie von spec/v2/transition-report.schema.json aus EduKSX-Architektur (PR 431)
        $schema = (string) file_get_contents(base_path('tests/Fixtures/spec/transition-report.schema.json'));
        $json = (string) json_encode(TransitionReporting::report($scope));
        $this->assertTrue((new Validator)->validate(json_decode($json), $schema)->isValid(), $json);
        foreach ([$this->round->name, $this->round->id, $this->class->id, $this->class->name, $this->class->sending_municipality_id, $scope->id] as $internal) {
            $this->assertStringNotContainsString(json_encode((string) $internal), $json);
        }
    }

    /** @return array{status: string, text: string}|null */
    private function systemLine(): ?array
    {
        $line = collect(IdentStatus::checks())->firstWhere('name', 'Übertritt');

        return $line === null ? null : ['status' => $line['status'], 'text' => $line['text']];
    }

    public function test_meldung_nach_schema_und_ohne_interne_angaben(): void
    {
        $scope = $this->act('eroeffnen');
        $this->assertMatchesSchema($scope);
        $report = TransitionReporting::report($scope);
        $this->assertSame([2027, 'open', 1], [$report['school_year'], $report['state'], $report['sequence']]);
        $this->assertCount($this->round->classes()->count(), $report['classes']);
        $this->assertSame([], $report['single_cases']);
    }

    public function test_ausstehend_bis_ident_die_aktuelle_nummer_bestaetigt(): void
    {
        $scope = $this->act('eroeffnen');
        $this->assertSame(1, TransitionReporting::pending()->count());
        // ohne Versuch gibt es keine Bestätigung
        TransitionReporting::confirm($scope, 1);
        $this->assertNull($scope->confirmed_sequence);
        TransitionReporting::prepare($scope);
        TransitionReporting::confirm($scope, 1);
        $this->assertSame(0, TransitionReporting::pending()->count());
        $this->assertSame('ok', $this->systemLine()['status'] ?? null);

        TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6x']);
        $this->assertSame(1, TransitionReporting::pending()->count());
        // verspätete ältere und unmögliche höhere Nummer ändern nichts
        foreach ([1, 99] as $sequence) {
            TransitionReporting::confirm($scope, $sequence);
            $this->assertSame(1, $scope->confirmed_sequence);
        }
        TransitionReporting::confirm($scope, 2);
        $this->assertSame(0, TransitionReporting::pending()->count());
    }

    public function test_ausstehender_abschluss_wird_angezeigt_auch_nach_dem_ausschalten(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionReporting::prepare($scope);
        $before = TransitionReporting::references($scope);
        $scope = $this->act('abschliessen');
        $this->assertSame(0, TransitionScopeClass::query()->count());
        $this->assertSame($before, $scope->final_report);
        $this->assertMatchesSchema($scope);
        config(['registry.ident_transitions.enabled' => false]);

        $url = '/verwaltung/einschulungen/'.$this->round->id;
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('ident_closing_pending_since', '2027-02-01'));
        $this->assertSame('warning', $this->systemLine()['status'] ?? null);

        // Wiederöffnen und geänderte Klassen ändern die Meldung nicht (UT8)
        $report = TransitionReporting::report($scope);
        $this->act('wieder-oeffnen', ['reason' => 'correction']);
        $this->class->forceFill(['name' => '6z'])->save();
        TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6x']);
        $this->assertSame($report, TransitionReporting::report($this->scope()));
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('ident_closing_pending_since', '2027-02-01'));

        $this->travel(TransitionReporting::OVERDUE_DAYS)->days();
        $this->assertSame('error', $this->systemLine()['status'] ?? null);
        TransitionReporting::confirm($scope, $scope->sequence);
        $this->assertNull(TransitionReporting::closingPendingSince($this->round));
        $this->assertNull($this->systemLine());
    }

    public function test_nie_gemeldeter_abschluss_steht_nicht_aus(): void
    {
        $this->act('eroeffnen');
        $scope = $this->act('abschliessen');
        $this->assertNull($scope->final_report);
        $this->assertSame(0, TransitionReporting::pending()->count());
        $this->assertNull(TransitionReporting::closingPendingSince($this->round));
        $this->assertNull(TransitionReporting::prepare($scope));
        $this->assertNull($scope->refresh()->reported_at);
        // ohne Einschulung wird er gleich gelöscht
        DB::table('transition_scopes')->update(['transition_round_id' => null]);
        $this->assertSame(['reports' => 0, 'scopes' => 1], TransitionReporting::prune());
    }

    public function test_meldung_nimmt_den_aktuellen_stand_statt_des_geladenen(): void
    {
        $stale = $this->act('eroeffnen');
        TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6x']);
        $report = TransitionReporting::prepare($stale);
        $this->assertSame([2, $this->round->classes()->count()], [$report['sequence'] ?? null, count($report['classes'] ?? [])]);
        $this->act('abschliessen');
        $closed = TransitionReporting::prepare($stale);
        $this->assertSame(['closed', 3, $report['classes'] ?? null], [$closed['state'] ?? null, $closed['sequence'] ?? null, $closed['classes'] ?? []]);
    }

    public function test_gemeldeter_uebertritt_ohne_einschulung_wird_abgeschlossen(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionReporting::prepare($scope);
        DB::table('transition_scopes')->update(['transition_round_id' => null]);
        $this->assertSame(['reports' => 0, 'scopes' => 0], TransitionReporting::prune());
        $scope->refresh();
        $this->assertSame([TransitionScope::CLOSED, 2], [$scope->state, $scope->sequence]);
        $this->assertSame(1, TransitionReporting::pending()->count());
        // eine andere Schule sieht und löscht davon nichts
        Organization::run((string) Str::uuid7(), function (): void {
            $this->assertSame(0, TransitionReporting::pending()->count());
            $this->assertSame(['reports' => 0, 'scopes' => 0], TransitionReporting::prune());
        });
    }

    public function test_mit_echten_daten_gesperrt(): void
    {
        $this->act('eroeffnen');
        $this->assertTrue(TransitionReporting::active());
        // Produktion und unbekannte Umgebung sperren; auf dev und test lässt sich die Meldung einschalten (Auflagen 1510, 1511)
        foreach (['production', 'irgendwas'] as $environment) {
            $this->app['env'] = $environment;
            $this->assertFalse(TransitionReporting::active(), $environment);
            $this->assertSame(0, TransitionReporting::pending()->count());
            $this->assertStringContainsString('echten Daten', (string) (TransitionReporting::check()['text'] ?? ''));
        }
        foreach (['local', 'staging', 'testing'] as $environment) {
            $this->app['env'] = $environment;
            $this->assertTrue(TransitionReporting::active(), $environment);
        }
        config(['registry.ident_transitions.enabled' => false]);
        $this->assertFalse(TransitionReporting::active());
        $this->assertNull(TransitionReporting::check());
    }

    public function test_loescht_30_tage_nach_der_bestaetigung(): void
    {
        $scope = $this->act('eroeffnen');
        TransitionReporting::prepare($scope);
        $scope = $this->act('abschliessen');
        $this->travel(100)->days();
        // unbestätigt bleibt der Stand
        $this->assertSame(['reports' => 0, 'scopes' => 0], TransitionReporting::prune());
        TransitionReporting::confirm($scope, $scope->sequence);
        $this->travel(29)->days();
        $this->assertSame(['reports' => 0, 'scopes' => 0], TransitionReporting::prune());
        $this->travel(1)->days();
        $this->artisan('registry:uebertritte-aufraeumen')->assertSuccessful();
        $this->assertNull($this->scope()->final_report);
        // mit dem Ende der Einschulung geht auch der Übertritt
        DB::table('transition_scopes')->update(['transition_round_id' => null]);
        $this->assertSame(['reports' => 0, 'scopes' => 1], TransitionReporting::prune());
    }
}
