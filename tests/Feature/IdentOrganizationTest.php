<?php

namespace Tests\Feature;

use App\Models\SendingMunicipality;
use App\Support\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Organisation der abgebenden Schulgemeinde aus der Liste von EduKSX-Ident wählen (#1045, KONZEPT-IDENT UT17, IA17). */
final class IdentOrganizationTest extends TestCase
{
    use RefreshDatabase;

    private const LISTED = '3f2b8c1a-5d4e-4f60-8a7b-9c0d1e2f3a4b';

    private SendingMunicipality $municipality;

    private mixed $body = null;

    private int $status = 200;

    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->municipality = SendingMunicipality::factory()->create();
        config(['registry.ident_transitions' => ['enabled' => true, 'access' => true, 'url' => 'https://ident.example/', 'token' => 'fake-token-0001', 'assign_token' => 'fake-token-0002', 'organizations_token' => 'fake-token-0003']]);
        $this->body = ['organization_id' => Organization::id(), 'generated_at' => '2027-01-02T03:00:00Z', 'organizations' => [['id' => self::LISTED, 'name' => 'Primarschule Beispielhausen']]];
        Http::preventStrayRequests();
        Http::fake(['https://ident.example/api/v1/transition-organizations' => fn () => $this->down ? throw new ConnectionException('weg') : Http::response($this->body, $this->status)]);
        $this->signIn('admin');
    }

    private function url(string $part): string
    {
        return "/verwaltung/schulen/{$this->municipality->id}/{$part}";
    }

    /** @param  array<string, mixed>  $data */
    private function choose(array $data): mixed
    {
        return $this->put($this->url('ident-organisation'), $data + ['lock_version' => $this->municipality->refresh()->lock_version]);
    }

    public function test_waehlen_aus_der_liste_speichert_nur_die_kennung(): void
    {
        // PHP kennt \uXXXX in Mustern nicht
        $schema = str_replace('\\\\u00', '\\\\x', (string) file_get_contents(base_path('tests/Fixtures/spec/transition-organizations.schema.json')));
        $this->assertTrue((new Validator)->validate(json_decode((string) json_encode($this->body)), $schema)->isValid());

        // die Seite allein ruft nichts ab
        $this->get("/verwaltung/schulen/{$this->municipality->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('ident_organization', ['state' => 'none', 'available' => true]));
        Http::assertNothingSent();
        $this->getJson($this->url('ident-organisationen'))->assertOk()->assertExactJson(['organizations' => [['id' => self::LISTED, 'name' => 'Primarschule Beispielhausen']], 'current' => null])
            ->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer fake-token-0003'));

        $this->choose(['choice' => 'listed', 'organization' => self::LISTED])->assertSessionHasNoErrors();
        $this->assertSame(self::LISTED, $this->municipality->refresh()->ident_organization_id);
        $log = DB::table('security_events')->where('action', 'municipality.ident_organization_changed')->sole();
        $this->assertStringNotContainsString(self::LISTED, (string) $log->details);

        // nicht mehr in der Liste: nicht neu wählbar, die Wahl gilt weiter
        $this->body['organizations'] = [];
        $this->getJson($this->url('ident-organisationen'))->assertExactJson(['organizations' => [], 'current' => null]);
        $this->choose(['choice' => 'listed', 'organization' => self::LISTED])->assertSessionHasErrors('organization');
        $this->assertSame(self::LISTED, $this->municipality->refresh()->ident_organization_id);

        $this->choose(['choice' => 'none'])->assertSessionHasNoErrors();
        $this->assertNull($this->municipality->refresh()->ident_organization_id);
    }

    public function test_eigene_organisation_ohne_abruf(): void
    {
        config(['registry.ident_transitions.organizations_token' => null]);
        $this->choose(['choice' => 'own', 'organization' => self::LISTED])->assertSessionHasNoErrors();
        $this->assertSame(Organization::id(), $this->municipality->refresh()->ident_organization_id);
        Http::assertNothingSent();
        $this->get("/verwaltung/schulen/{$this->municipality->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('ident_organization', ['state' => 'own', 'available' => false]));
    }

    /** @return array<string, array{\Closure(self): mixed}> */
    public static function failures(): array
    {
        $row = ['id' => self::LISTED, 'name' => 'A'];

        return [
            'Ausfall' => [fn (self $t): bool => $t->down = true],
            'zu viele Abrufe' => [fn (self $t): int => $t->status = 429],
            'Liste zu lang' => [fn (self $t): int => $t->status = 503],
            'Token abgelehnt' => [fn (self $t): int => $t->status = 403],
            'keine Liste' => [fn (self $t): string => $t->body = 'x'],
            'andere Schule' => [fn (self $t): string => $t->body['organization_id'] = self::LISTED],
            'Zusatzangabe' => [fn (self $t): array => $t->body['organizations'] = [$row + ['email' => 'a@b.example']]],
            'Adresse als Name' => [fn (self $t): array => $t->body['organizations'] = [['id' => self::LISTED, 'name' => 'a@b.example']]],
            'doppelt' => [fn (self $t): array => $t->body['organizations'] = [$row, $row]],
            'Token der Zuweisungen' => [fn (self $t): mixed => config(['registry.ident_transitions.organizations_token' => 'fake-token-0002'])],
        ];
    }

    #[DataProvider('failures')]
    public function test_ausfall_ist_nie_eine_leere_liste(\Closure $failure): void
    {
        $this->municipality->forceFill(['ident_organization_id' => Organization::id()])->save();
        $failure($this);
        $answer = $this->getJson($this->url('ident-organisationen'))->assertOk()->json();
        $this->assertSame(['error'], array_keys($answer));
        $this->choose(['choice' => 'listed', 'organization' => self::LISTED])->assertSessionHasErrors('organization');
        $this->assertSame(Organization::id(), $this->municipality->refresh()->ident_organization_id);
    }

    public function test_ohne_schalter_nichts(): void
    {
        config(['registry.ident_transitions.access' => false]);
        $this->get("/verwaltung/schulen/{$this->municipality->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('ident_organization', null));
        $this->getJson($this->url('ident-organisationen'))->assertNotFound();
        $this->choose(['choice' => 'own'])->assertNotFound();
    }
}
