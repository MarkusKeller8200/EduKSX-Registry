<?php

namespace Tests\Feature;

use App\Access\Ident\IdentStatus;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Transition\TransitionReport;
use App\Transition\TransitionReporting;
use App\Transition\TransitionScopes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Stand des Übertritts für EduKSX-Ident, Schalter und Hinweis auf ausstehende Abschlüsse (#510 Paket 3, KONZEPT-IDENT UT2, UT3, UT8, UT13,
 * Auflagen 1509–1511). Alle Angaben sind erfunden.
 */
final class TransitionReportingTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const UUID4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 10:00:00');
        Mail::fake();
        Http::preventStrayRequests();
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027, 'links_valid_until_on' => '2027-06-30', 'status' => 'draft'])->save();
        $this->signIn('admin');
    }

    /** @param  array<string, mixed>  $more */
    private function act(string $action, array $more = []): void
    {
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/'.$action, ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version] + $more)
            ->assertSessionHasNoErrors();
        $this->round->refresh();
    }

    private function switchOn(): void
    {
        config([TransitionReporting::SWITCH.'.enabled' => true]);
    }

    private function scope(): TransitionScope
    {
        return TransitionScope::query()->where('transition_round_id', $this->round->id)->sole();
    }

    private function confirm(int $sequence): void
    {
        $this->scope()->forceFill(['confirmed_sequence' => $sequence])->save();
    }

    private function assertNotice(bool $pending): void
    {
        $this->get('/verwaltung/einschulungen/'.$this->round->id)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('round.ident_closing_pending', $pending));
    }

    /** @return array{name: string, status: string, text: string}|null */
    private function statusCheck(): ?array
    {
        return collect(IdentStatus::checks())->firstWhere('name', 'Meldung der Übertritte');
    }

    public function test_stand_enthaelt_nur_die_felder_nach_ut2(): void
    {
        $this->switchOn();
        $other = TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6x']);
        $this->act('eroeffnen');
        $scope = $this->scope();
        $report = TransitionReport::build($scope->id);

        $this->assertSame(['transition_id', 'organization_id', 'school_year', 'state', 'sequence', 'sending_organizations', 'classes', 'single_cases'], array_keys($report));
        $this->assertSame([$scope->reference, $scope->organization_id, 2027, 'open', 1, []],
            [$report['transition_id'], $report['organization_id'], $report['school_year'], $report['state'], $report['sequence'], $report['single_cases']]);
        $this->assertCount($this->round->classes()->count(), $report['classes']);
        $this->assertEqualsCanonicalizing(TransitionScopeMunicipality::query()->pluck('reference')->all(), $report['sending_organizations']);
        foreach ([$report['transition_id'], ...$report['classes'], ...$report['sending_organizations']] as $reference) {
            $this->assertMatchesRegularExpression(self::UUID4, $reference);
        }
        $sorted = $report['classes'];
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $report['classes']);

        // keine Bezeichnung, kein Name, keine interne ID
        $json = json_encode($report, JSON_THROW_ON_ERROR);
        $school = $this->class->school;
        foreach ([$this->round->id, $this->round->name, $scope->id, $this->class->id, $other->id, $school->id, $school->name, $school->municipality->id, $school->municipality->name] as $value) {
            $this->assertStringNotContainsString((string) $value, $json);
        }
    }

    public function test_stand_folgt_der_nummer(): void
    {
        $this->switchOn();
        $this->act('eroeffnen');
        $before = TransitionReport::build($this->scope()->id);
        $new = TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => '6x']);
        $after = TransitionReport::build($this->scope()->id);
        $this->assertSame([2, count($before['classes']) + 1], [$after['sequence'], count($after['classes'])]);
        $this->assertSame([], array_values(array_diff($before['classes'], $after['classes'])));

        $new->delete();
        $this->assertSame(array_replace($before, ['sequence' => 3]), TransitionReport::build($this->scope()->id));
    }

    public function test_ab_werk_aus_und_ohne_hinweis(): void
    {
        $this->assertFalse(TransitionReporting::enabled());
        $this->act('eroeffnen');
        $this->act('abschliessen');
        $this->assertNull($this->scope()->reporting_since);
        $this->assertThrows(fn () => TransitionReport::build($this->scope()->id), LogicException::class);
        $this->assertNotice(false);
        $this->assertNull($this->statusCheck());
    }

    /** @return array<string, array{string, string}> */
    public static function lockedEnvironments(): array
    {
        return [
            'Produktion' => ['production', 'Mit echten Daten gesperrt'],
            'unbekannte Umgebung' => ['irgendwas', 'Mit echten Daten gesperrt'],
            'Testumgebung, vor Paket 5' => ['staging', 'noch nicht fertig gebaut'],
        ];
    }

    #[DataProvider('lockedEnvironments')]
    public function test_schalter_wirkt_nur_in_tests(string $environment, string $reason): void
    {
        $this->switchOn();
        $this->assertTrue(TransitionReporting::enabled());
        $this->act('eroeffnen');
        $round = TransitionRound::factory()->create(['school_year_start' => 2028, 'status' => 'draft']);

        $this->app->detectEnvironment(fn (): string => $environment);
        try {
            $this->assertFalse(TransitionReporting::enabled());
            $this->assertStringContainsString($reason, implode(' ', TransitionReporting::problems()));
            $this->assertNull(TransitionScopes::open($round)->reporting_since);
            // die Sperre hängt nicht am Schalter: auch ein schon gemeldeter Übertritt ergibt mit echten Daten keinen Stand
            if ($environment !== 'staging') {
                $this->assertThrows(fn () => TransitionReport::build($this->scope()->id), LogicException::class);
            }
            $status = $this->statusCheck();
            $this->assertSame('warning', $status['status'] ?? null);
            $this->assertStringContainsString($reason, $status['text'] ?? '');
        } finally {
            $this->app->detectEnvironment(fn (): string => 'testing');
        }
    }

    public function test_hinweis_bis_ident_den_abschluss_bestaetigt(): void
    {
        $this->switchOn();
        $this->act('eroeffnen');
        $this->assertNotNull($this->scope()->reporting_since);
        $this->assertNotice(false);
        $this->assertSame('ok', $this->statusCheck()['status'] ?? null);
        $open = TransitionReport::build($this->scope()->id);

        // Abschluss gelingt ohne Ident; der letzte Stand bleibt vollständig
        $this->act('abschliessen');
        $this->assertTrue($this->round->isClosed());
        $this->assertSame(array_replace($open, ['state' => 'closed', 'sequence' => 2]), TransitionReport::build($this->scope()->id));
        $this->assertGreaterThan(0, TransitionScopeClass::query()->count());
        $this->assertNotice(true);
        $this->assertSame('warning', $this->statusCheck()['status'] ?? null);

        // eine ältere Bestätigung genügt nicht
        $this->confirm(1);
        $this->assertNotice(true);
        $this->confirm(2);
        $this->assertNotice(false);
        $this->assertSame('ok', $this->statusCheck()['status'] ?? null);
    }

    public function test_ausstehend_auch_nach_wiederoeffnen_und_ausschalten(): void
    {
        $this->switchOn();
        $this->act('eroeffnen');
        $this->act('abschliessen');
        $this->act('wieder-oeffnen', ['reason' => 'correction']);
        config([TransitionReporting::SWITCH.'.enabled' => false]);

        $this->assertTrue($this->round->isReopened());
        $this->assertNotice(true);
        $status = $this->statusCheck();
        $this->assertSame('warning', $status['status'] ?? null);
        $this->assertStringContainsString('steht noch aus: 1.', $status['text'] ?? '');
        $this->assertStringNotContainsString($this->round->name, $status['text'] ?? '');
    }

    public function test_nach_30_tagen_ein_fehler(): void
    {
        $this->switchOn();
        $this->act('eroeffnen');
        $this->act('abschliessen');
        $this->travel(29)->days();
        $this->assertSame('warning', $this->statusCheck()['status'] ?? null);
        $this->travel(1)->days();
        $this->assertSame('error', $this->statusCheck()['status'] ?? null);
    }

    public function test_ausstehend_auch_ohne_einschulung(): void
    {
        $this->switchOn();
        $this->act('eroeffnen');
        $this->act('abschliessen');
        $this->scope()->forceFill(['transition_round_id' => null])->save();
        $this->assertSame(['pending' => 1, 'overdue' => 0], TransitionReporting::counts());
    }
}
