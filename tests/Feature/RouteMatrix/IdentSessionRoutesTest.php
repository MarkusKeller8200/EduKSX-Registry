<?php

namespace Tests\Feature\RouteMatrix;

use App\Access\Ident\IdentRoles;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\TransitionScopes;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Testing\ReleasedState;
use EduKSX\Core\Testing\RouteMatrix;
use Illuminate\Support\Str;
use Tests\Concerns\IdentTransitionFake;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\WithIdent;

/**
 * Testmatrix: Routen, die es nur für Konten gibt, die ihre Rechte aus EduKSX-Ident bringen: Leitung einer Primarschulgemeinde und
 * Klassenlehrperson mit Konto. Die Konten melden sich je Anfrage über den Ersatz für Ident an.
 */
final class IdentSessionRoutesTest extends RouteMatrixCase
{
    use IdentTransitionFake, RoleModelFixtures, TransitionFixtures, WithIdent {
        WithIdent::setUp insteadof IdentTransitionFake;
    }

    /** @var array<string, array{subject: string, entries: list<array<string, mixed>>}> Token je Konto */
    private array $tokens = [];

    public function matrix(): RouteMatrix
    {
        $matrix = RouteMatrix::make(login: '/anmelden');
        foreach (['Leitung', 'Leitung, andere Gemeinde', 'Schulverwaltung ohne Vorschlagsrecht', 'Lehrperson 6a', 'Lehrperson 6b'] as $name) {
            $matrix->actor($name, fn () => $this->enterViaIdent($name));
        }
        $matrix->actor('Leitung mit Passwort', fn () => $this->enterAs((string) User::query()->where('email', 'leitung@gemeinde.example')->value('id')));

        $this->guard($matrix, ['POST /primar/einschulungen/{round}/klassen/{class}/lehrpersonen/{teacher}/vorschlag'],
            as: 'Leitung', tooLow: 'Schulverwaltung ohne Vorschlagsrecht', foreign: 'Leitung, andere Gemeinde');
        $this->guard($matrix, ['POST /primar/einschulungen/{round}/lehrpersonen/{teacher}/austritt'],
            as: 'Leitung', tooLow: 'Schulverwaltung ohne Vorschlagsrecht', foreign: 'Leitung, andere Gemeinde');
        $this->guard($matrix, ['GET /uebertritt/meine-angaben'], as: 'Lehrperson 6a', tooLow: 'Leitung');
        $this->guard($matrix, ['POST /uebertritt/klasse/wechseln' => ['data' => fn (): array => ['class_id' => $this->class->id], 'json' => true]], as: 'Lehrperson 6a', foreign: 'Lehrperson 6b',
            because: 'im Bereich gibt es nur die Klassenlehrperson, keine tiefere Rolle');
        $this->guard($matrix, ['POST /anmelden/ident/wechseln'], as: 'Leitung mit Passwort', tooLow: 'Leitung');

        return $matrix;
    }

    protected function scene(): void
    {
        $this->fakeTransitions();
        $this->switchOn();
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001']]);
        app(Settings::class)->set([RegistrySettings::PRIVACY_URL => 'https://schule.example/datenschutz'], null);
        IdentRoles::apply();
        $this->ident->organization = Organization::id();
        $this->ident->mfa = true;
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        $this->assertTrue(AccessState::applyState(['organization_id' => Organization::id(), 'module' => 'registry', 'security_version' => 1, 'configuration_version' => $this->ident->version,
            'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'complete' => true, 'released' => ReleasedState::of(), 'entries' => []]));

        $own = $this->class->school->municipality;
        $foreign = $this->foreignStudent->transitionClass->school->municipality;
        $this->teacher->forceFill(['sending_municipality_id' => $own->id])->save();
        $this->assertNotSame($own->id, $foreign->id);
        foreach ([$own, $foreign] as $municipality) {
            (new MunicipalityDelivery)->forceFill(['organization_id' => Organization::id(), 'transition_round_id' => $this->round->id, 'sending_municipality_id' => $municipality->id,
                'due_on' => '2027-02-10', 'invited_at' => now(), 'delivered_at' => now(), 'completed_at' => now()])->save();
        }
        TransitionScopes::sync($this->round->id);
        $this->prepareLead('Leitung', $own, 'leitung@gemeinde.example', ['primary_office', 'primary_proposer']);
        $this->prepareLead('Leitung, andere Gemeinde', $foreign, 'leitung@nachbar.example', ['primary_office', 'primary_proposer']);
        $this->prepareLead('Schulverwaltung ohne Vorschlagsrecht', $own, 'sekretariat@gemeinde.example', ['primary_office']);

        $other = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'email' => 'klp.6b@schule.example', 'family_name' => 'Nachbar', 'given_name' => 'Nils']);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $this->foreignStudent->transition_class_id, 'transition_teacher_id' => $other->id]);
        $this->prepareTeacher('Lehrperson 6a', $this->class->id, $this->teacher->id, 'klara@gemeinde.example');
        $this->prepareTeacher('Lehrperson 6b', (string) $this->foreignStudent->transition_class_id, $other->id, 'nils@nachbar.example');
        $this->values = ['round' => $this->round->id, 'class' => $this->class->id, 'teacher' => $this->teacher->id];
    }

    /** @param  list<string>  $roles */
    private function prepareLead(string $name, SendingMunicipality $municipality, string $email, array $roles): void
    {
        $user = User::factory()->withTwoFactor()->create(['email' => $email, 'role' => User::PRIMARY_OFFICE, 'sending_municipality_id' => $municipality->id]);
        $this->linkIdent($user, 'fake-sub-'.$user->id);
        $row = TransitionScopeMunicipality::query()->where('sending_municipality_id', $municipality->id)->sole();
        $binding = new TransitionLeadBinding;
        $binding->forceFill(['transition_scope_municipality_id' => $row->id, 'assignment_id' => (string) Str::uuid(), 'user_id' => $user->id, 'ends_on' => '2027-06-30'])->save();
        $this->tokens[$name] = ['subject' => 'fake-sub-'.$user->id, 'entries' => array_map(fn (string $role): array => $this->entry($role, ['sending_organization' => $row->reference], $binding->assignment_id, 'transition.administration_head'), $roles)];
    }

    private function prepareTeacher(string $name, string $class, string $teacher, string $email): void
    {
        $user = User::factory()->role(User::TRANSITION_TEACHER)->create(['email' => $email, 'ident_only_at' => now()]);
        $this->linkIdent($user, 'fake-sub-'.$user->id);
        $row = TransitionScopeClass::query()->where('transition_class_id', $class)->sole();
        $binding = new TransitionAssignmentBinding;
        $binding->forceFill(['transition_scope_class_id' => $row->id, 'transition_class_id' => $class, 'transition_teacher_id' => $teacher, 'assignment_id' => (string) Str::uuid(),
            'user_id' => $user->id, 'ends_on' => '2027-06-30'])->save();
        $this->tokens[$name] = ['subject' => 'fake-sub-'.$user->id, 'entries' => [$this->entry('transition_teacher', ['transition_class' => $row->reference], $binding->assignment_id, 'transition.teacher')]];
    }

    /**
     * @param  array<string, string>  $scope
     * @return array<string, mixed> Rolle im Token, wie Ident sie aus einer Funktion ableitet
     */
    private function entry(string $role, array $scope, string $assignment, string $function): array
    {
        return ['role' => $role, 'scopes' => ['organization' => Organization::id(), 'transition' => $this->scope()->reference] + $scope, 'inherited' => false, 'assignment' => $assignment,
            'source_role' => $function, 'valid_until' => '2027-06-30T22:00:00Z'];
    }

    private function enterViaIdent(string $name): void
    {
        $this->ident->subject = $this->tokens[$name]['subject'];
        $this->ident->authTime = null;
        $this->ident->roles = ['registry' => $this->tokens[$name]['entries']];
        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->assertAuthenticated();
        $this->withSession([StepUp::SESSION => now()->getTimestamp()]);   // zweiter Faktor eben bestätigt
    }
}
