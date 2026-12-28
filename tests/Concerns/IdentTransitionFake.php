<?php

namespace Tests\Concerns;

use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionClaim;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Support\Organization;
use App\Transition\TransitionScopes;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Opis\JsonSchema\Validator;

/**
 * Ersatz für die Schnittstelle von EduKSX-Ident zum Übertritt (#510, IA13): offener, bestätigter Übertritt, Codes und Zuweisungen, geprüft gegen
 * die Schemas. Zusammen mit {@see TransitionFixtures}.
 */
trait IdentTransitionFake
{
    /** @var array<string, string> Stand der Codes im Ersatz */
    protected array $claims = [];

    /** @var list<array<string, mixed>> */
    protected array $assignments = [];

    /** @var array<string, mixed>|int|'down'|'lost'|null Antwort statt des üblichen Verhaltens */
    protected array|int|string|null $answer = null;

    protected string $redeemUrl = 'https://ident.example/uebertritt/einloesen';

    /** @var list<Request> */
    protected array $requests = [];

    /** Was gleichzeitig geschieht, während ein Code hinterlegt wird */
    protected ?\Closure $onDeposit = null;

    /** Was gleichzeitig geschieht, während eine Übergabe läuft */
    protected ?\Closure $onTransfer = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeTransitions();
    }

    protected function fakeTransitions(): void
    {
        $this->travelTo('2027-02-01 10:00:00');
        Mail::fake();
        $this->createClassWithStudents();
        $this->round->forceFill(['school_year_start' => 2027, 'links_valid_until_on' => '2027-06-30', 'status' => 'open'])->save();
        $scope = TransitionScopes::open($this->round->refresh());
        $scope->forceFill(['reported_at' => now(), 'confirmed_sequence' => $scope->sequence, 'confirmed_at' => now()])->save();
        config(['registry.ident_transitions' => ['enabled' => true, 'access' => true, 'url' => 'https://ident.example/', 'token' => 'fake-token-0001', 'assign_token' => 'fake-token-0002']]);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => str_starts_with($request->url(), 'https://ident.example/') ? $this->respond($request) : null);
    }

    protected function scope(): TransitionScope
    {
        return TransitionScope::query()->sole();
    }

    protected function respond(Request $request): mixed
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
            if ($this->onDeposit !== null) {
                ($this->onDeposit)();
            }
        }
        if ($request->method() === 'POST' && $path === '/assignments' && $this->onTransfer !== null) {
            ($this->onTransfer)();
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
    protected function transfer(string $nonce, string $url = 'https://ident.example/uebertritt/bestaetigen'): array
    {
        $id = '7c6b5a49-3827-4615-a504-f3e2d1c0b9a8';
        $body = ['transfer_id' => $id, 'transition_id' => $this->scope()->reference, 'organization_id' => Organization::id(), 'nonce' => $nonce,
            'state' => 'awaiting_confirmation', 'received' => 1, 'expires_at' => now()->addMinutes(10)->utc()->format('Y-m-d\TH:i:s\Z'), 'confirmation_url' => $url.'?transfer='.$id];
        $this->valid('transition-assignments', (string) json_encode($body));

        return $body;
    }

    protected function valid(string $schema, string $json): void
    {
        // Kopien aus EduKSX-Architektur, spec/v2
        $result = (new Validator)->validate(json_decode($json), (string) file_get_contents(base_path("tests/Fixtures/spec/{$schema}.schema.json")));
        $this->assertTrue($result->isValid(), $schema.': '.$json);
    }

    protected function claim(): TransitionClaim
    {
        $claim = new TransitionClaim;
        $claim->forceFill(['transition_scope_id' => $this->scope()->id, 'claim_id' => (string) Str::uuid()])->save();
        $this->claims[$claim->claim_id] = 'open';

        return $claim;
    }

    protected function lead(): TransitionLeadBinding
    {
        $lead = new TransitionLeadBinding;
        $municipality = TransitionScopeMunicipality::query()->where('sending_municipality_id', $this->class->sending_municipality_id)->sole();
        $lead->forceFill(['transition_scope_municipality_id' => $municipality->id, 'assignment_id' => (string) Str::uuid(), 'ends_on' => '2027-06-30'])->save();
        $this->assignments[] = ['assignment_id' => $lead->assignment_id, 'claim_id' => (string) Str::uuid(), 'function_role' => 'transition.administration_head',
            'scope' => ['sending_organization' => $municipality->reference], 'valid_until' => '2027-06-30'];

        return $lead;
    }

    /** @return array<string, string> */
    protected function teacherKeys(): array
    {
        $class = TransitionScopeClass::query()->where('transition_class_id', $this->class->id)->sole();

        return ['transition_scope_class_id' => $class->id, 'transition_class_id' => $this->class->id,
            'transition_teacher_id' => TransitionClassTeacher::query()->where('transition_class_id', $this->class->id)->firstOrFail()->transition_teacher_id];
    }

    protected function binding(): TransitionAssignmentBinding
    {
        $binding = new TransitionAssignmentBinding;
        $binding->forceFill($this->teacherKeys() + ['assignment_id' => (string) Str::uuid(), 'ends_on' => '2027-06-30'])->save();
        $this->assignments[] = ['assignment_id' => $binding->assignment_id, 'claim_id' => (string) Str::uuid(), 'function_role' => 'transition.teacher',
            'scope' => ['transition_class' => TransitionScopeClass::query()->findOrFail($binding->transition_scope_class_id)->reference], 'valid_until' => '2027-06-30'];

        return $binding;
    }
}
