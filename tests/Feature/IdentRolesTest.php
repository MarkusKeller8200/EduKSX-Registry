<?php

namespace Tests\Feature;

use App\Access\AccountErasure;
use App\Access\AccountRights;
use App\Access\AssignmentApproval;
use App\Access\AuditHoldArea;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentRoles;
use App\Access\RoleModel;
use App\Auth\TwoFactor;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Process\SecondTalkRequests;
use Database\Factories\UserFactory;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Federation\Federation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;
use Tests\WithIdent;

/** Rollen und zweiter Faktor aus EduKSX-Ident (#432, Pakete A und B). */
final class IdentRolesTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures, TransitionFixtures, WithIdent;

    private int $security = 0;

    /** Rollenmodell und Ident ein; die Schule ist zugeordnet und der Sperrstand frisch. */
    private function rolesFromIdent(bool $led = true): void
    {
        Mail::fake();
        $this->switchOn();
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001']]);
        $this->assertSame([], IdentRoles::problems());
        IdentRoles::apply();
        $this->ident->organization = Organization::id();
        $this->ident->mfa = true;
        if ($led) {
            IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
            $this->synced();
        }
    }

    /** @param list<array<string, mixed>> $entries */
    private function synced(array $entries = []): void
    {
        $this->assertTrue(AccessState::applyState([
            'organization_id' => Organization::id(), 'module' => 'registry', 'security_version' => ++$this->security, 'configuration_version' => $this->ident->version,
            'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'complete' => true,
            'entries' => array_map(fn (array $entry): array => $entry + ['security_version' => $this->security, 'effective_at' => now()->utc()->format('Y-m-d\TH:i:s\Z')], $entries),
        ]));
    }

    /** Rolle der Registry im Token, wie Ident sie aus einer Funktion ableitet. */
    private function role(string $role, string $function): void
    {
        $this->ident->roles = ['registry' => [[
            'role' => $role, 'scopes' => ['organization' => Organization::id()], 'inherited' => false, 'assignment' => (string) Str::uuid7(), 'source_role' => $function,
        ]]];
    }

    private function linked(string ...$functions): User
    {
        $user = $this->account(...$functions);
        $this->linkIdent($user);

        return $user;
    }

    public function test_ab_werk_aus_und_nur_vollstaendig_einschaltbar(): void
    {
        $this->assertFalse(IdentRoles::enabled());
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => '', 'token' => null]]);
        IdentRoles::apply();

        $this->assertFalse(IdentRoles::enabled());
        $this->assertCount(3, IdentRoles::problems());
        $this->assertSame('generic', config('eduksx.federation.providers.ident.kind'));
    }

    public function test_anmeldung_mit_rolle_aus_dem_token_ohne_eigenen_code(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('school_head', 'pedagogy.principal');

        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->get(route('login.target'))->assertRedirect(route('verwaltung.runden.index'));

        $this->assertAuthenticatedAs($user);
        $this->assertFalse(session()->has(TwoFactor::SESSION_CONFIRMED));
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertTrue(RoleModel::shows($user, 'transition_rounds.read'));
        $this->assertTrue(AccountRights::isSchoolHead($user));
        $this->assertSame('Rollen in EduKSX-Ident', AccountRights::label($user));
        // nichts davon steht am Konto
        $this->assertDatabaseMissing('access_assignments', ['subject' => $user->id]);
    }

    /** R1, R2: Nie beide Quellen, und kein Rückfall auf lokale Rollen. */
    public function test_ueber_ident_gelten_nie_die_lokalen_rollen(): void
    {
        $this->rolesFromIdent();
        $this->linked('pedagogy.principal');
        $this->viaIdent();
        $this->assertAuthenticated();

        $this->get('/verwaltung/einschulungen')->assertForbidden();
        $this->assertFalse(RoleModel::shows(User::query()->sole(), 'transition_rounds.read'));
    }

    /** R3: Das verknüpfte Konto hat mit dem Passwort angemeldet keine Rechte, ein anderes behält seine. */
    public function test_lokal_angemeldet(): void
    {
        $this->rolesFromIdent();
        $linked = $this->linked('pedagogy.principal');
        $this->login($linked);
        $this->assertFalse(in_array(true, RoleModel::map($linked), true));
        $this->assertTrue($linked->isProtectedAccount());
        $this->assertFalse($this->account()->isProtectedAccount());
    }

    /** R9: Ohne belegten Faktor weder Anmeldung noch Unterschied, ob ein Konto besteht. */
    public function test_ohne_belegten_faktor_abgewiesen(): void
    {
        $this->rolesFromIdent();
        $this->ident->mfa = false;
        $this->role('school_head', 'pedagogy.principal');

        $without = $this->viaIdent()->assertRedirect('/anmelden')->getSession()->get(Federation::FAILURE);
        $this->linked();
        $with = $this->viaIdent()->assertRedirect('/anmelden')->getSession()->get(Federation::FAILURE);

        $this->assertNotNull($with);
        $this->assertSame($without, $with);
        $this->assertGuest();
    }

    /** Ohne Zuordnung der Schule keine Anmeldung: Sie ordnete sie sonst selbst zu. */
    public function test_ohne_zuordnung_abgewiesen(): void
    {
        $this->rolesFromIdent(led: false);
        $this->linked();
        $this->role('school_head', 'pedagogy.principal');

        $this->viaIdent()->assertRedirect('/anmelden');

        $this->assertGuest();
        $this->assertNull(IdentTransitions::ledSince(Organization::id()));
    }

    /** R5: Das Token muss die Schule dieser Instanz nennen. */
    public function test_andere_schule_abgewiesen(): void
    {
        $this->rolesFromIdent();
        $this->linked();
        $this->role('school_head', 'pedagogy.principal');
        $this->ident->organization = (string) Str::uuid7();

        $this->viaIdent()->assertRedirect('/anmelden');

        $this->assertGuest();
    }

    /** R2: Bei veraltetem Sperrstand sind sensible Rechte verweigert, normale gelten weiter. */
    public function test_veralteter_sperrstand(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('school_head', 'pedagogy.principal');
        $this->viaIdent();
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertTrue(RoleModel::shows($user, 'placement_decisions.read_sensitive'));

        DB::table('access_states')->where('source', AccessState::IDENT)->update(['synced_at' => now()->utc()->subMinutes(5)]);
        $this->get('/verwaltung/einschulungen')->assertOk();

        $this->assertFalse(RoleModel::shows($user, 'placement_decisions.read_sensitive'));
        $this->assertTrue(RoleModel::shows($user, 'transition_rounds.read'));
    }

    /** R10: Frisch ist nur eine neue Bestätigung bei Ident, nie die Anmeldung und nie der eigene Code. */
    public function test_frische_bestaetigung_bei_ident(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('manager', 'administration.pupils_head');
        $this->viaIdent();
        $stepUp = route('eduksx.federation.step-up', ['provider' => IdentLogin::PROVIDER]);

        $this->get('/bestaetigen')->assertRedirect($stepUp);
        $this->post('/bestaetigen', ['code' => $this->code($user)])->assertRedirect($stepUp);
        $this->assertFalse(session()->has(TwoFactor::SESSION_STEP_UP));

        $this->travel(1)->minutes();
        $this->synced();
        $this->get($this->ident->authorize((string) $this->get($stepUp)->headers->get('Location')))->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(session()->has(StepUp::SESSION));
        $this->assertSame(0, (int) session(TwoFactor::SESSION_CONFIRMED));
        $this->delete('/konto/ident')->assertRedirect();   // verlangt die frische Bestätigung
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    /** Verknüpfen meldet nicht an: Erst die neue Anmeldung bringt Rollen und Faktor. */
    public function test_verknuepfen_fuehrt_zur_anmeldung_bei_ident(): void
    {
        $this->rolesFromIdent();
        $user = $this->account();
        $this->role('school_head', 'pedagogy.principal');
        $this->viaIdent()->assertRedirect('/anmelden/extern/verknuepfen');

        $this->post('/anmelden/extern/verknuepfen', ['login' => $user->email, 'password' => UserFactory::PASSWORD, 'code' => $this->code($user)])
            ->assertRedirect(route('eduksx.federation.redirect', ['provider' => IdentLogin::PROVIDER]));
        $this->assertGuest();
        $this->viaIdent();
        $this->assertAuthenticatedAs($user);
    }

    /** R15: Zuordnen lässt sich jedes verknüpfte Konto der Verwaltung Sek; ein Recht folgt daraus nicht. */
    public function test_schulleitung_waehlbar_ohne_recht(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->account();

        $this->assertSame([$user->id], AccountRights::schoolHeads()->pluck('id')->all());
        $this->assertFalse(AccountRights::isSchoolHead($user));
        $this->assertFalse(AccountRights::has($user, 'second_talks.write'));
    }

    /** R14, R16: Die zweite Person bestätigt mit dem Recht aus dem Token; die Wartefrist zählt ab der Verknüpfung (1381). */
    public function test_zweite_person_mit_recht_aus_dem_token(): void
    {
        $this->rolesFromIdent();
        $approver = $this->linked();
        $requester = $this->account();
        $this->linkIdent($requester, 'ident-antrag-0002');
        $this->role('approver', 'board.president');
        $this->viaIdent();
        $this->get('/konto/ident')->assertOk();

        $this->assertTrue(AccountRights::has($approver, 'roles.confirm'));
        $this->assertStringContainsString('weniger als 7 Tagen', (string) AssignmentApproval::blockReason($approver, $requester->id));

        DB::table(Federation::TABLE)->update(['linked_at' => now()->subDays(8)]);
        $this->assertNull(AssignmentApproval::blockReason($approver, $requester->id));

        // bekannte Sperre der antragstellenden Person aus Ident (R11)
        $this->synced([['kind' => 'account', 'effect' => 'locked', 'id' => 'ident-antrag-0002']]);
        $this->assertFalse(AccountRights::stillHas($requester, false));
        $this->assertStringContainsString('nicht mehr berechtigt', (string) AssignmentApproval::blockReason($approver, $requester->id));
    }

    /** Ohne das Recht im Token hilft auch eine lokale Zuweisung nicht. */
    public function test_zweite_person_nie_mit_lokalem_recht(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked('board.president');
        $this->role('school_head', 'pedagogy.principal');
        $this->viaIdent();
        $this->get('/konto/ident')->assertOk();

        $this->assertFalse(AccountRights::has($user, 'roles.confirm'));
    }

    /** R6: Massgebend ist die Rolle der Registry, nicht die Funktion, aus der Ident sie ableitet (Auflage 718). */
    public function test_schulleitung_mit_anderer_funktion(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('school_head', 'administration.pupils_head');
        $this->viaIdent();
        $this->get('/verwaltung/einschulungen')->assertOk();

        $this->assertTrue(AccountRights::isSchoolHead($user));
    }

    /** R17: Der Menüpunkt für den Halt folgt dem Token. */
    public function test_halt_mit_recht_aus_dem_token(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('reader', 'governance.data_protection_officer');
        $this->viaIdent();

        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertTrue(AuditHoldArea::links($user)['audit_holds.open']);
        $this->get(route('eduksx.access.holds'))->assertRedirect(route('eduksx.federation.step-up', ['provider' => IdentLogin::PROVIDER]));   // erst nach frischer Bestätigung
    }

    /** Nach dem Lösen sind die Rechte in Ident unbekannt: löschen weiterhin nur zu zweit (Auflage 1382). */
    public function test_geloestes_konto_braucht_zweite_person(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->assertTrue(AccountErasure::needsSecondPerson($user));

        $this->assertTrue(IdentLinks::dissolve($user, via: 'test'));

        $this->assertFalse($user->refresh()->isProtectedAccount());
        $this->assertTrue(AccountErasure::needsSecondPerson($user));
    }

    /** R11: Eine Sperre im Sperrstand wirkt in der laufenden Sitzung. */
    public function test_sperre_waehrend_der_sitzung(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('school_head', 'pedagogy.principal');
        $this->viaIdent();
        $this->get('/verwaltung/einschulungen')->assertOk();

        $this->synced([['kind' => 'account', 'effect' => 'locked', 'id' => $this->ident->subject]]);

        $this->assertNotSame(200, $this->get('/verwaltung/einschulungen')->getStatusCode());
        $this->assertFalse(RoleModel::shows($user, 'transition_rounds.read'));
    }

    /** R15: Eine verknüpfte, zuständige Schulleitung erhält die Mitteilung auch ohne eigene Sitzung, gesperrt nicht. */
    public function test_mitteilung_an_verknuepfte_schulleitung(): void
    {
        $this->createClassWithStudents();
        $this->rolesFromIdent();
        $head = $this->linked();
        $house = SecondarySchoolHouse::factory()->create();
        (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $head->id])->save();
        $this->student->loadMissing('transitionClass');
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->student->transitionClass->sending_school_id,
            'secondary_school_house_id' => $house->id])->save();

        $this->assertSame([$head->id], SecondTalkRequests::recipients($this->student)->pluck('id')->all());
        $this->assertFalse(SecondTalkRequests::visibleTo($head, $this->student));
        $this->assertTrue(SecondTalkRequests::notifies($head, $this->student));

        $this->synced([['kind' => 'account', 'effect' => 'locked', 'id' => $this->ident->subject]]);
        $this->assertFalse(SecondTalkRequests::notifies($head, $this->student));
    }
}
