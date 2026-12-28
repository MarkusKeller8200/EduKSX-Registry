<?php

namespace Tests\Feature;

use App\Access\Ident\IdentStatus;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Support\Organization;
use App\Transition\Access\IdentAccessClient;
use App\Transition\Access\TransitionCodes;
use App\Transition\RestoreHold;
use App\Transition\TransitionScopes;
use Carbon\CarbonImmutable;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Codes und Zuweisungen bei EduKSX-Ident (#510 Paket 6d, KONZEPT-IDENT IA13, UT14, UT16) gegen einen Ersatz, der sich nach den Schemas verhält.
 * Mit echtem Ident ist nichts erprobt. Alle Angaben sind erfunden.
 */
final class TransitionCodesTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    /** @var array<string, string> Stand der Codes im Ersatz */
    private array $claims = [];

    /** @var list<array<string, mixed>> */
    private array $assignments = [];

    /** @var array<string, mixed>|int|'down'|'lost'|null Antwort statt des üblichen Verhaltens */
    private array|int|string|null $answer = null;

    private string $redeemUrl = 'https://ident.example/uebertritt/einloesen';

    /** @var list<Request> */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 10:00:00');
        Mail::fake();
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027, 'links_valid_until_on' => '2027-06-30', 'status' => 'open'])->save();
        $scope = TransitionScopes::open($this->round->refresh());
        $scope->forceFill(['reported_at' => now(), 'confirmed_sequence' => $scope->sequence, 'confirmed_at' => now()])->save();
        config(['registry.ident_transitions' => ['enabled' => true, 'access' => true, 'url' => 'https://ident.example/', 'token' => 'fake-token-0001', 'assign_token' => 'fake-token-0002']]);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->respond($request));
    }

    private function scope(): TransitionScope
    {
        return TransitionScope::query()->sole();
    }

    private function respond(Request $request): mixed
    {
        $this->requests[] = $request;
        if ($this->answer === 'down') {
            throw new ConnectionException('nicht erreichbar');
        }
        $path = Str::after($request->url(), $this->scope()->reference);
        if ($request->method() === 'POST' && $path === '/claims') {
            $this->valid('transition-claims-request', $request->body());
            foreach ($request->data()['claims'] as $claim) {
                $this->claims[$claim['claim_id']] = 'open';
            }
        }
        if ($this->answer === 'lost') {
            throw new ConnectionException('Antwort verloren');
        }
        if (is_int($this->answer)) {
            return Http::response(['detail' => 'Text der Antwort'], $this->answer);
        }
        if (is_array($this->answer)) {
            return Http::response($this->answer, $path === '/assignments' && $request->method() === 'POST' ? 202 : 200);
        }
        $head = ['transition_id' => $this->scope()->reference, 'organization_id' => Organization::id()];
        if ($request->method() === 'DELETE') {
            $id = basename($path);
            $known = isset($this->claims[$id]) || in_array($id, array_column($this->assignments, 'assignment_id'), true);
            unset($this->claims[$id]);
            $this->assignments = array_values(array_filter($this->assignments, fn (array $a): bool => $a['assignment_id'] !== $id));

            return Http::response('', $known ? 204 : 404);
        }
        if ($path === '/claims') {
            $body = $head + ['generated_at' => '2027-02-01T09:00:00Z', 'redeem_url' => $this->redeemUrl,
                'claims' => array_map(fn (string $id): array => ['claim_id' => $id, 'state' => $this->claims[$id]], array_keys($this->claims))];
            $this->valid('transition-claims', (string) json_encode($body));

            return Http::response($body);
        }
        if ($request->method() === 'GET') {
            $body = $head + ['generated_at' => '2027-02-01T09:00:00Z', 'assignments' => $this->assignments];
            $this->valid('transition-assignment-list', (string) json_encode($body));

            return Http::response($body);
        }
        $this->valid('transition-assignments-request', $request->body());

        return Http::response($this->transfer($request->data()['nonce']), 202);
    }

    /** @return array<string, mixed> */
    private function transfer(string $nonce, string $url = 'https://ident.example/uebertritt/bestaetigen'): array
    {
        $id = '7c6b5a49-3827-4615-a504-f3e2d1c0b9a8';
        $body = ['transfer_id' => $id, 'transition_id' => $this->scope()->reference, 'organization_id' => Organization::id(), 'nonce' => $nonce,
            'state' => 'awaiting_confirmation', 'received' => 1, 'expires_at' => now()->addMinutes(10)->utc()->format('Y-m-d\TH:i:s\Z'), 'confirmation_url' => $url.'?transfer='.$id];
        $this->valid('transition-assignments', (string) json_encode($body));

        return $body;
    }

    private function valid(string $schema, string $json): void
    {
        // Kopien aus EduKSX-Architektur, spec/v2
        $result = (new Validator)->validate(json_decode($json), (string) file_get_contents(base_path("tests/Fixtures/spec/{$schema}.schema.json")));
        $this->assertTrue($result->isValid(), $schema.': '.$json);
    }

    private function claim(): TransitionClaim
    {
        $claim = new TransitionClaim;
        $claim->forceFill(['transition_scope_id' => $this->scope()->id, 'claim_id' => (string) Str::uuid()])->save();
        $this->claims[$claim->claim_id] = 'open';

        return $claim;
    }

    private function lead(): TransitionLeadBinding
    {
        $lead = new TransitionLeadBinding;
        $municipality = TransitionScopeMunicipality::query()->where('sending_municipality_id', $this->class->sending_municipality_id)->sole();
        $lead->forceFill(['transition_scope_municipality_id' => $municipality->id, 'assignment_id' => (string) Str::uuid(), 'ends_on' => '2027-06-30'])->save();
        $this->assignments[] = ['assignment_id' => $lead->assignment_id, 'claim_id' => (string) Str::uuid(), 'function_role' => 'transition.administration_head',
            'scope' => ['sending_organization' => $municipality->reference], 'valid_until' => '2027-06-30'];

        return $lead;
    }

    /** @return array<string, string> */
    private function teacherKeys(): array
    {
        $class = TransitionScopeClass::query()->where('transition_class_id', $this->class->id)->sole();

        return ['transition_scope_class_id' => $class->id, 'transition_class_id' => $this->class->id,
            'transition_teacher_id' => TransitionClassTeacher::query()->where('transition_class_id', $this->class->id)->firstOrFail()->transition_teacher_id];
    }

    private function binding(): TransitionAssignmentBinding
    {
        $binding = new TransitionAssignmentBinding;
        $binding->forceFill($this->teacherKeys() + ['assignment_id' => (string) Str::uuid(), 'ends_on' => '2027-06-30'])->save();
        $this->assignments[] = ['assignment_id' => $binding->assignment_id, 'claim_id' => (string) Str::uuid(), 'function_role' => 'transition.teacher',
            'scope' => ['transition_class' => TransitionScopeClass::query()->findOrFail($binding->transition_scope_class_id)->reference], 'valid_until' => '2027-06-30'];

        return $binding;
    }

    public function test_code_hinterlegen_mit_eigenem_token_und_nur_als_hashwert(): void
    {
        $answer = TransitionCodes::deposit($this->scope(), now()->addDays(14));
        $this->assertIsArray($answer);
        $this->assertMatchesRegularExpression('~^https://ident\.example/uebertritt/einloesen#[A-Za-z0-9_-]{43}$~', $answer['url']);
        $code = Str::after($answer['url'], '#');
        $request = $this->requests[0];
        $this->assertSame(['Bearer fake-token-0002'], $request->header('Authorization'));
        $sent = $request->data()['claims'][0];
        $this->assertSame(['claim_id' => $answer['claim']->claim_id, 'claim_hash' => hash('sha256', $code)], array_diff_key($sent, ['expires_at' => 1]));
        // nie später als 14 Tage, auch bei leicht abweichenden Uhren
        $this->assertLessThan(now()->addDays(14)->utc()->format('Y-m-d\TH:i:s\Z'), $sent['expires_at']);
        $this->assertStringNotContainsString($code, $request->body());
        $this->assertStringNotContainsString($code, (string) json_encode([DB::table('transition_claims')->get(), DB::table('security_events')->get()]));

        // ein früheres Ende des Vorschlags gilt
        TransitionCodes::deposit($this->scope(), CarbonImmutable::parse('2027-02-03T10:00:00Z'));
        $this->assertSame('2027-02-03T10:00:00Z', $this->requests[1]->data()['claims'][0]['expires_at']);
    }

    /** Antwort verloren: Der Code bleibt vorgemerkt, geht nie hinaus und wird bei Ident gelöscht; die Kennung kommt nie wieder. */
    public function test_verlorene_antwort_laesst_keinen_code_zurueck(): void
    {
        $this->answer = 'lost';
        $this->assertSame('unreachable', TransitionCodes::deposit($this->scope(), now()->addDays(14)));
        $this->assertCount(1, $this->claims);
        $this->answer = null;
        // erst nach der Wartezeit: Die Anfrage kann noch unterwegs sein
        $this->assertSame(['done' => 0, 'failed' => 0], TransitionCodes::cleanUp());
        $this->travel(6)->minutes();
        $this->assertSame(['done' => 1, 'failed' => 0], TransitionCodes::cleanUp());
        $this->assertSame([], $this->claims);
        $this->assertDatabaseCount('transition_claims', 0);
    }

    /** Ein laufender Aufruf und ein Code mit Vorschlag gelten nicht als verwaist. */
    public function test_loescht_nur_verwaiste_codes(): void
    {
        TransitionCodes::deposit($this->scope(), now()->addDays(14));
        $proposal = new TransitionAssignmentProposal;
        $proposal->forceFill($this->teacherKeys() + ['transition_lead_binding_id' => $this->lead()->id, 'state' => TransitionAssignmentProposal::PURSUED,
            'transition_claim_id' => $this->claim()->id, 'codes_sent' => 1, 'expires_at' => now()->addDays(14)])->save();
        $this->assertSame(['done' => 0, 'failed' => 0], TransitionCodes::cleanUp());
        $proposal->delete();
        $this->assertSame(['done' => 1, 'failed' => 0], TransitionCodes::cleanUp());
        $this->travel(6)->minutes();
        $this->artisan('registry:uebertritte-melden')->expectsOutputToContain('Codes und Zugänge bei EduKSX-Ident beendet: 1. Weiter ausstehend: 0.')->assertSuccessful();
        $this->assertSame([], $this->claims);
    }

    public function test_ausfall_wird_mit_wachsendem_abstand_wiederholt(): void
    {
        $claim = $this->claim();
        $this->claim();
        $this->answer = 429;
        $this->assertSame(['done' => 0, 'failed' => 1], TransitionCodes::cleanUp());
        $line = collect(IdentStatus::checks())->firstWhere('name', 'Zugänge im Übertritt');
        $this->assertSame('warning', $line['status'] ?? null);
        $this->assertStringContainsString('zu löschen sind: 1.', $line['text'] ?? '');
        $this->answer = null;
        $this->assertSame(['done' => 1, 'failed' => 0], TransitionCodes::cleanUp());
        $this->travel(2)->minutes();
        $this->assertSame(['done' => 1, 'failed' => 0], TransitionCodes::cleanUp());
        $this->assertDatabaseMissing('transition_claims', ['id' => $claim->id]);
        $this->assertSame('ok', collect(IdentStatus::checks())->firstWhere('name', 'Zugänge im Übertritt')['status'] ?? null);
    }

    /** 404 heisst auch «Schule nicht zugeordnet»: Der Auftrag bleibt, bis die Liste ohne die Kennung kommt. */
    public function test_404_allein_gilt_nicht_als_geloescht(): void
    {
        $this->claim();
        $this->answer = 404;
        $this->assertSame(['done' => 0, 'failed' => 1], TransitionCodes::cleanUp());
        $this->assertDatabaseCount('transition_claims', 1);
    }

    public function test_vorgemerkte_zuweisung_wird_beendet(): void
    {
        $binding = $this->binding();
        $this->claim()->forceFill(['assignment_id' => $binding->assignment_id])->save();
        $this->assertSame(['done' => 1, 'failed' => 0], TransitionCodes::cleanUp());
        $this->assertStringEndsWith('/assignments/'.$binding->assignment_id, $this->requests[0]->url());
        $this->assertSame([], $this->assignments);
        // unbekannt gilt als beendet
        $this->claim()->forceFill(['assignment_id' => (string) Str::uuid()])->save();
        $this->assertSame(['done' => 1, 'failed' => 0], TransitionCodes::cleanUp());
    }

    /** Auflagen 1516, 1539: Was nur Ident kennt, wird gelöscht; was Ident nicht mehr führt, endet und lebt nie auf. */
    public function test_abgleich(): void
    {
        $this->claims[$lost = (string) Str::uuid()] = 'redeemed';
        $kept = $this->claim();
        $lead = $this->lead();
        $binding = $this->binding();
        $this->travel(1)->minutes();
        $this->artisan('registry:uebertritte-melden --abgleich');
        $this->assertArrayNotHasKey($lost, $this->claims);   // vorgemerkt und im selben Lauf gelöscht
        $this->assertModelExists($lead);
        $this->assertModelExists($binding);
        $this->assertDatabaseMissing('transition_claims', ['id' => $kept->id]);   // verwaist

        $this->assignments[1]['valid_until'] = '2027-05-31';
        TransitionCodes::reconcile();
        $this->assertSame('2027-05-31', $binding->refresh()->ends_on->toDateString());
        $this->assertDatabaseHas('security_events', ['action' => 'transition_access.teacher_shortened']);
        $this->assignments[1]['valid_until'] = '2027-06-30';
        TransitionCodes::reconcile();
        $this->assertSame('2027-05-31', $binding->refresh()->ends_on->toDateString(), 'ein späteres Ende gilt nie');

        $before = $this->assignments;
        $this->assignments[1]['scope'] = ['transition_class' => (string) Str::uuid()];
        unset($this->assignments[0]);
        $this->assignments = array_values($this->assignments);
        $this->assertSame(['lost' => 0, 'ended' => 2, 'failed' => 0], TransitionCodes::reconcile());
        $this->assertSame(1, $this->scope()->access_unknown);
        $this->assertStringContainsString('nur EduKSX-Ident kennt: 1', $this->line()['text']);
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
        $this->assertDatabaseCount('transition_lead_bindings', 0);
        $this->assertSame(['ident', 'ident'], DB::table('security_events')->whereIn('action', ['transition_access.lead_ended', 'transition_access.teacher_ended'])->pluck('details')
            ->map(fn (string $d): string => json_decode($d, true)['cause'])->all());
        $this->assignments = $before;
        TransitionCodes::reconcile();
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
    }

    public function test_ausfall_oder_ungueltige_antwort_beendet_keinen_zugang(): void
    {
        $this->binding();
        $this->travel(1)->minutes();
        $foreign = ['transition_id' => (string) Str::uuid(), 'organization_id' => Organization::id(), 'generated_at' => '2027-02-01T09:00:00Z', 'assignments' => []];
        foreach (['down', 401, 404, 500, [], $foreign] as $answer) {
            $this->answer = $answer;
            $this->assertSame(['lost' => 0, 'ended' => 0, 'failed' => 1], TransitionCodes::reconcile());
            $this->assertSame('error', $this->line()['status']);
        }
        $this->assertNull($this->scope()->access_checked_at);
        $this->assertDatabaseCount('transition_assignment_bindings', 1);
        // eine Bindung, die nach der Anfrage entstand, bleibt
        $this->answer = null;
        $this->assertSame(0, TransitionCodes::compare($this->scope(), [], CarbonImmutable::now()->subMinutes(5)));
        $this->assertSame(1, TransitionCodes::compare($this->scope(), [], CarbonImmutable::now()));
    }

    /** Adressen nur vom eingetragenen Ident, nach dem Zerlegen verglichen (UT16). */
    #[DataProvider('addresses')]
    public function test_fremde_adresse_geht_nie_hinaus(string $url, bool $trusted): void
    {
        $this->assertSame($trusted, IdentAccessClient::trusted($url));
        $this->assertSame($trusted, IdentAccessClient::trusted($url.'?transfer=1', 'transfer=1'));
        $this->assertFalse(IdentAccessClient::trusted($url.'?transfer=2', 'transfer=1'));
        $this->assertFalse(IdentAccessClient::trusted($url.'?transfer=1'));
        $this->assertFalse(IdentAccessClient::trusted($url.'#teil'));
    }

    /** @return array<string, array{string, bool}> */
    public static function addresses(): array
    {
        return [
            'eingetragen' => ['https://ident.example/uebertritt', true],
            'gleicher Port' => ['https://IDENT.example:443/uebertritt', true],
            'anderer Host' => ['https://ident.example.boese.example/uebertritt', false],
            'anderer Port' => ['https://ident.example:8443/uebertritt', false],
            'ohne TLS' => ['http://ident.example/uebertritt', false],
            'Benutzerteil' => ['https://ident.example@boese.example/uebertritt', false],
            'Benutzerteil, gleicher Host' => ['https://a:b@ident.example/uebertritt', false],
            'Rückstrich' => ['https://boese.example\\@ident.example/uebertritt', false],
            'ohne Pfad' => ['https://ident.example', false],
        ];
    }

    public function test_code_ohne_vertraute_einloeseseite_wird_verworfen(): void
    {
        $this->redeemUrl = 'https://boese.example/uebertritt/einloesen';
        $this->assertSame('invalid', TransitionCodes::deposit($this->scope(), now()->addDays(14)));
        $this->assertStringNotContainsString('boese', (string) json_encode(DB::table('security_events')->get()));
        $this->travel(6)->minutes();
        TransitionCodes::cleanUp();
        $this->assertSame([], $this->claims);
    }

    public function test_uebergabe(): void
    {
        $assignment = ['claim_id' => (string) Str::uuid(), 'function_role' => 'transition.teacher', 'scope' => ['transition_class' => (string) Str::uuid()],
            'sending_organization' => (string) Str::uuid(), 'valid_until' => '2027-06-30'];
        $nonce = (string) Str::uuid();
        $answer = IdentAccessClient::handOver($this->scope(), $nonce, $assignment);
        $this->assertIsArray($answer);
        $this->assertSame('https://ident.example/uebertritt/bestaetigen?transfer='.$answer['transfer_id'], $answer['confirmation_url']);
        $this->answer = $this->transfer($nonce, 'https://boese.example/uebertritt/bestaetigen');
        $this->assertSame('invalid', IdentAccessClient::handOver($this->scope(), $nonce, $assignment));
        $this->answer = $this->transfer('anderer-einmalwert');
        $this->assertSame('invalid', IdentAccessClient::handOver($this->scope(), $nonce, $assignment));
        $this->answer = 409;
        $this->assertSame('conflict', IdentAccessClient::handOver($this->scope(), $nonce, $assignment));
    }

    /** Prüfwert aus EduKSX-Architektur, spec/README SP23. */
    public function test_pruefkennzeichen(): void
    {
        $this->assertSame('WCQC-E4D6', TransitionCodes::mark('b7a1d2c3-5e6f-4a7b-8c9d-0e1f2a3b4c5d', '6e1d0c9b-8a7f-4e6d-9c5b-4a3f2e1d0c9b'));
        $this->assertSame('U5X2-5XGW', TransitionCodes::mark('B7A1D2C3-5E6F-4A7B-8C9D-0E1F2A3B4C5D', '5a4b3c2d-1e0f-4a9b-8c7d-6e5f4a3b2c1d'));
    }

    /** Schalter, eigenes Token, echte Daten und Stand des Übertritts: Fehlt etwas, geht nichts hinaus. */
    public function test_ohne_voraussetzung_geht_nichts_hinaus(): void
    {
        $this->claim();
        $blocked = function (): void {
            $this->assertSame('not_configured', TransitionCodes::deposit($this->scope()->load('round'), now()->addDays(14)));
        };
        foreach ([['access' => false], ['enabled' => false], ['assign_token' => ''], ['assign_token' => 'fake-token-0001'], ['url' => 'http://ident.example']] as $change) {
            $config = config('registry.ident_transitions');
            config(['registry.ident_transitions' => $change + $config]);
            $blocked();
            config(['registry.ident_transitions' => $config]);
        }
        $scope = $this->scope();
        foreach ([['confirmed_sequence' => null], ['state' => 'closed', 'closed_at' => now()]] as $change) {
            $before = array_intersect_key($scope->getAttributes(), $change);
            TransitionScope::query()->toBase()->update($change);
            $blocked();
            TransitionScope::query()->toBase()->update($before);
        }
        foreach (['reopened_at', 'restored_at'] as $column) {
            $this->round->forceFill([$column => now()])->saveQuietly();
            $blocked();
            $this->round->forceFill([$column => null])->saveQuietly();
        }
        $this->app->detectEnvironment(fn (): string => 'production');
        $blocked();
        $this->assertSame(['done' => 0, 'failed' => 0], TransitionCodes::cleanUp());
        $this->assertSame(['lost' => 0, 'ended' => 0, 'failed' => 0], TransitionCodes::reconcile());
        // auch nicht am Schalter vorbei (Auflage 1510)
        $scope = $this->scope();
        foreach ([
            IdentAccessClient::claims($scope), IdentAccessClient::assignments($scope), IdentAccessClient::deleteClaim($scope, (string) Str::uuid()),
            IdentAccessClient::endAssignment($scope, (string) Str::uuid()), IdentAccessClient::deposit($scope, (string) Str::uuid(), str_repeat('a', 64), CarbonImmutable::now()),
            IdentAccessClient::handOver($scope, (string) Str::uuid(), ['claim_id' => '', 'function_role' => '', 'scope' => [], 'sending_organization' => '', 'valid_until' => '']),
        ] as $answer) {
            $this->assertSame('blocked', $answer);
        }
        $this->assertSame([], $this->requests);
    }

    /** Ausgeschaltet: Die Zeile bleibt, bis Ident keinen Code mehr kennen kann, auch ohne gescheiterten Versuch. */
    public function test_nach_dem_ausschalten_sichtbar_was_noch_aussteht(): void
    {
        $this->claim();
        $this->assertSame('ok', $this->line()['status']);
        config(['registry.ident_transitions.access' => false]);
        $this->assertStringContainsString('zu löschen sind: 1.', $this->line()['text']);
        TransitionCodes::cleanUp();
        $this->assertNull(collect(IdentStatus::checks())->firstWhere('name', 'Zugänge im Übertritt'));
    }

    /** Auflage 1516: Vor dem Bestätigen des Standes nach einer Sicherung ist Ident abgeglichen. */
    public function test_stand_bestaetigen_erst_nach_dem_abgleich(): void
    {
        $this->signIn('admin');
        RestoreHold::hold();
        $this->claims[(string) Str::uuid()] = 'open';
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/stand-bestaetigen';
        $data = fn (): array => ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version];
        $this->answer = 'down';
        $this->post($url, $data())->assertSessionHasErrors('restored');
        $this->assertTrue($this->round->refresh()->isHeld());
        // 404 nach einer bestätigten Meldung: abgeschlossen oder nicht zugeordnet, also nicht abgeglichen
        $this->answer = 404;
        $this->post($url, $data())->assertSessionHasErrors('restored');
        // auch nach dem Ausschalten: Ident kann noch Codes kennen
        config(['registry.ident_transitions.access' => false]);
        $this->answer = 'down';
        $this->post($url, $data())->assertSessionHasErrors('restored');
        $this->answer = null;
        $stale = clone $this->round->refresh();
        RestoreHold::hold();
        try {
            RestoreHold::confirm($stale);
            $this->fail('Eine neue Sperre bleibt.');
        } catch (StaleModel) {
            $this->assertTrue($this->round->refresh()->isHeld());
        }
        $this->post($url, $data())->assertSessionHasNoErrors();
        $this->assertFalse($this->round->refresh()->isHeld());
        $this->assertSame(1, TransitionCodes::orphans()->count());
    }

    /** @return array{status: string, text: string} */
    private function line(): array
    {
        $line = collect(IdentStatus::checks())->firstWhere('name', 'Zugänge im Übertritt');
        $this->assertNotNull($line);

        return ['status' => $line['status'], 'text' => $line['text']];
    }
}
