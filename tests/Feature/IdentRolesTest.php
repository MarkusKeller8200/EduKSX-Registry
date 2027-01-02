<?php

namespace Tests\Feature;

use App\Access\AccessFunctions;
use App\Access\AccountAdministration;
use App\Access\AccountErasure;
use App\Access\AccountRights;
use App\Access\AssignmentApproval;
use App\Access\AuditHoldArea;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentRoles;
use App\Access\Ident\IdentStatus;
use App\Access\RoleModel;
use App\Auth\TwoFactor;
use App\Http\Middleware\RequireIdentLogin;
use App\Jobs\SendSecondTalkRequestNotice;
use App\Mail\SecondTalkRequestMail;
use App\Models\AccessLink;
use App\Models\MunicipalityDelivery;
use App\Models\PlacementDecision;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SecondTalkRequest;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClaim;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionLeadBinding;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionScopeClass;
use App\Models\TransitionScopeMunicipality;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Support\SchoolYear;
use App\Testing\TestMode;
use App\Transition\Access\TransitionDepartures;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Process\SecondTalkRequests;
use App\Transition\TransitionScopes;
use App\Transition\TransitionTokens;
use Database\Factories\UserFactory;
use DateTimeImmutable;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\ReleasedState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\EmergencyFixtures;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;
use Tests\WithIdent;

/** Rollen und zweiter Faktor aus EduKSX-Ident (#432, Pakete A und B). */
final class IdentRolesTest extends TestCase
{
    use EmergencyFixtures, RefreshDatabase, RoleModelFixtures, TransitionFixtures, WithIdent;

    private int $security = 0;

    private ?TransitionRound $transition = null;

    /** @var array<string, mixed>|null freigegebener Stand in Ident; null = alles freigegeben */
    private ?array $released = null;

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
            'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'complete' => true, 'released' => $this->released ?? ReleasedState::of(),
            'entries' => array_map(fn (array $entry): array => $entry + ['security_version' => $this->security, 'effective_at' => now()->utc()->format('Y-m-d\TH:i:s\Z')], $entries),
        ]));
    }

    /** Rolle der Registry im Token, wie Ident sie aus einer Funktion ableitet. */
    private function role(string $role, string $function, ?string $validFrom = null): void
    {
        $this->ident->roles = ['registry' => [[
            'role' => $role, 'scopes' => ['organization' => Organization::id()], 'inherited' => false, 'assignment' => (string) Str::uuid7(), 'source_role' => $function,
        ] + ($validFrom !== null ? ['valid_from' => $validFrom] : [])]];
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

    /** RO28: Was die Schule in Ident nicht freigegeben hat, gilt nicht und wird nicht angezeigt; der Entscheid nennt den Grund. */
    public function test_recht_erst_nach_der_freigabe_in_ident(): void
    {
        $this->rolesFromIdent();
        $before = config('eduksx.access');
        $before['roles']['school_head'] = array_values(array_diff($before['roles']['school_head'], ['transition_rounds.read']));
        $this->released = ReleasedState::of($before);
        $this->ident->version = 'freigabe-2';
        $this->synced();
        $user = $this->linked();
        $this->role('school_head', 'pedagogy.principal');
        $this->viaIdent();
        $this->get('/verwaltung/einschulungen')->assertForbidden();

        $this->assertFalse(RoleModel::shows($user, 'transition_rounds.read'));
        $this->assertFalse(RoleModel::map($user)['transition_rounds.read']);
        $this->assertContains(true, RoleModel::map($user));
        $this->assertFalse(RoleModel::unreleased($user));
        $this->assertStringContainsString('not_released', (string) json_encode(DB::table('security_events')->where('action', 'like', 'access.%')->get()));
        $this->assertStringContainsString('1 Recht einer Rolle', $this->rolesStatus()['text']);
        $this->assertSame('warning', $this->rolesStatus()['status']);

        $this->released = null;
        $this->synced();
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertTrue(RoleModel::shows($user, 'transition_rounds.read'));
        $this->assertSame('ok', $this->rolesStatus()['status']);
    }

    /** RO28: Ohne jede Freigabe erscheint nach der Anmeldung der Grund statt einer leeren Startseite. */
    public function test_ohne_freigabe_mit_hinweis(): void
    {
        $this->released = ['roles' => (object) []];
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('school_head', 'pedagogy.principal');
        $this->viaIdent();

        $this->get(route('login.target'))->assertRedirect(route('ident.required'));
        $this->assertNotContains(true, RoleModel::map($user));
        $this->get(route('ident.required'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('auth/ident-noetig')->where('reason', 'unreleased'));
        $this->post(route('ident.switch'))->assertNotFound();
        $this->get('/verwaltung/einschulungen')->assertForbidden();
    }

    /** RO28 FS4: Auch die zweite Person genehmigt erst nach der Freigabe in Ident; mit Rechten des Core braucht sie keinen Hinweis. */
    public function test_genehmigen_erst_nach_der_freigabe(): void
    {
        $this->released = ['roles' => (object) []];
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('approver', 'board.president');
        $this->viaIdent();
        $this->get('/konto/ident')->assertOk();

        $this->assertFalse(AccountRights::has($user, 'roles.confirm'));
        $this->assertSame(in_array(true, AuditHoldArea::links($user), true), ! RoleModel::unreleased($user));

        $this->released = null;
        $this->synced();
        $this->get('/konto/ident')->assertOk();
        $this->assertTrue(AccountRights::has($user, 'roles.confirm'));
    }

    /** Rechte der Plattform fehlen im Stand der Schule und zählen darum nicht als wartend. */
    public function test_plattformrechte_zaehlen_nicht_als_wartend(): void
    {
        $this->rolesFromIdent();
        $released = ReleasedState::of();
        unset($released['roles']->emergency);
        $this->released = $released;
        $this->synced();
        $this->assertSame('ok', $this->rolesStatus()['status']);
    }

    /** @return array{name: string, status: string, text: string} */
    private function rolesStatus(): array
    {
        return array_values(array_filter(IdentStatus::checks(), fn (array $check): bool => $check['name'] === 'Rollen und zweiter Faktor'))[0];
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
        $this->assertStringContainsString('mit zweitem Faktor nötig', json_encode($with, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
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

    /** #584: Aus einem Formular läuft die Bestätigung in einem neuen Tab, damit die Seite mit den Eingaben offen bleibt. */
    public function test_bestaetigung_bei_ident_in_neuem_tab(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('manager', 'administration.pupils_head');
        $this->viaIdent();
        $stepUp = route('eduksx.federation.step-up', ['provider' => IdentLogin::PROVIDER]);

        $this->delete('/konto/ident', [], ['X-Inertia' => 'true'])->assertStatus(423)
            ->assertJsonPath('step_up', 'ident')->assertJsonPath('url', '/bestaetigen/neuer-tab');
        // der eigene Code gilt auch im Fenster nicht
        $this->postJson('/bestaetigen', ['code' => $this->code($user)])->assertStatus(423)->assertJsonPath('step_up', 'ident');
        $this->assertFalse(session()->has(TwoFactor::SESSION_STEP_UP));
        $this->get('/bestaetigen/fertig')->assertInertia(fn (AssertableInertia $page) => $page->where('confirmed', false));

        $this->travel(1)->minutes();
        $this->synced();
        $this->get('/bestaetigen/neuer-tab')->assertRedirect($stepUp);
        $this->get($this->ident->authorize((string) $this->get($stepUp)->headers->get('Location')))->assertRedirect(route('step-up.done'));
        $this->get('/bestaetigen/fertig')->assertInertia(fn (AssertableInertia $page) => $page->component('bestaetigt')->where('confirmed', true));
        $this->getJson('/bestaetigen/stand')->assertNoContent();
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

    /** MX22, Auflage 1381: Nennt Ident den Tag, zählt nur er; fehlt er mit echten Daten, gilt die Frist als nicht erfüllt. */
    public function test_wartefrist_nach_dem_tag_aus_dem_token(): void
    {
        $this->rolesFromIdent();
        $approver = $this->linked();
        $requester = $this->account('org_admin');
        DB::table(Federation::TABLE)->update(['linked_at' => now()->subDays(20)]);
        $reason = function (?string $day) use ($approver, $requester): string {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $this->role('approver', 'board.president', $day);
            $this->viaIdent();
            $this->get('/konto/ident')->assertOk();

            return (string) AssignmentApproval::blockReason($approver, $requester->id);
        };

        $this->assertStringContainsString('weniger als 7 Tagen', $reason(now()->utc()->subDays(3)->toDateString()));
        $this->assertStringNotContainsString('weniger als 7 Tagen', $reason(now()->utc()->subDays(9)->toDateString()));
        $this->assertStringNotContainsString('weniger als 7 Tagen', $reason(null));
        $this->app['env'] = 'production';
        $this->assertStringContainsString('weniger als 7 Tagen', (string) AssignmentApproval::blockReason($approver, $requester->id));
        $this->app['env'] = 'testing';
        $this->assertStringNotContainsString('valid_from', (string) json_encode(DB::table('security_events')->get()));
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

    /** #508, GR11: Nur eine Funktion für den Halt öffnet nur dessen Seiten; das Konto bleibt offen, gilt sonst aber wie gesperrt. */
    public function test_nur_fuer_den_halt(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('audit_hold', 'governance.data_protection_officer');
        $this->viaIdent();
        $this->assertSame([true, false, today()->toDateString()], [$user->refresh()->isActive(), $user->isInUse(), $user->ident_hold_only_on?->toDateString()]);

        $holds = route('eduksx.access.holds');
        $this->get('/anmelden/ziel')->assertRedirect($holds);
        $this->assertSame(['audit_holds.open'], array_keys(array_filter(AuditHoldArea::links($user))));
        $this->get($holds)->assertRedirect(route('eduksx.federation.step-up', ['provider' => IdentLogin::PROVIDER]));
        $this->get('/konto/ident')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('holdOnlyOn', today()->toDateString()));
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! in_array('GET', $route->methods(), true) || ! in_array('auth', $route->gatherMiddleware(), true) || str_contains($route->uri(), '{')
                || in_array($name, ['eduksx.access.holds', 'login.target'], true) || Str::is(RequireIdentLogin::OPEN, $name)) {
                continue;
            }
            $response = $this->get($route->uri());
            $this->assertTrue(in_array($response->getStatusCode(), [403, 404], true) || $response->headers->get('Location') === $holds, $route->uri().' '.$response->getStatusCode());
        }
        $this->get("/admin/benutzer/{$user->id}")->assertRedirect($holds);
        $this->post('/admin/benutzer')->assertForbidden();
        $this->getJson('/verwaltung/einschulungen')->assertForbidden();

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->role('editor', 'administration.clerk');
        $this->viaIdent();
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertTrue($user->refresh()->isInUse());
    }

    /** #508, GR11: Fällt die letzte andere Funktion in der Sitzung weg, endet sie; danach gilt eine neue erst mit der nächsten Anmeldung. */
    public function test_nur_noch_halt_in_laufender_sitzung(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('editor', 'administration.clerk');
        $both = $this->ident->roles['registry'];
        $this->role('audit_hold', 'governance.data_protection_officer');
        $hold = $this->ident->roles;
        $this->ident->roles = ['registry' => [...$both, ...$hold['registry']]];
        $this->viaIdent();
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertNull($user->refresh()->ident_hold_only_on);

        $this->ident->roles = $hold;
        $this->travel(6)->minutes();
        $this->synced();
        $this->get('/verwaltung/einschulungen')->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertGuest();
        $this->assertFalse($user->refresh()->isInUse());
        $this->assertSame(1, DB::table('security_events')->where('action', 'session.role_ended')->count());

        $this->viaIdent();
        $this->get('/anmelden/ziel')->assertRedirect(route('eduksx.access.holds'));
        $this->ident->roles = ['registry' => [...$both, ...$hold['registry']]];
        $this->travel(6)->minutes();
        $this->synced();
        $this->get('/verwaltung/einschulungen')->assertRedirect(route('eduksx.access.holds'));
        $this->post('/abmelden');
        $this->ident->roles = $hold;
        $this->viaIdent();
        $this->get('/anmelden/ziel')->assertRedirect(route('eduksx.access.holds'));
        // inzwischen in einem anderen Browser mit weiterer Funktion angemeldet: Die alte Sitzung beendet die neue nicht
        DB::table('users')->where('id', $user->id)->update(['ident_hold_only_on' => null]);
        $this->app['auth']->forgetGuards();
        $this->get('/verwaltung/einschulungen')->assertRedirect(route('eduksx.access.holds'));
        $this->assertNull($user->refresh()->ident_hold_only_on);

        $this->post('/abmelden');
        $this->ident->roles = ['registry' => [...$both, ...$hold['registry']]];
        $this->viaIdent();
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertTrue($user->refresh()->isInUse());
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

    /** R3: Mit dem Passwort angemeldet erscheint der Grund; offen bleiben eigene Verknüpfung und Abmelden. */
    public function test_hinweis_statt_leerer_seiten(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked('pedagogy.principal');
        $this->login($user);

        $this->get('/verwaltung/einschulungen')->assertRedirect(route('ident.required'));
        $this->getJson('/verwaltung/einschulungen')->assertForbidden();
        $this->get('/hilfe')->assertOk();
        $this->get('/konto/ident')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('rolesFromIdent', true));
        $this->get(route('ident.required'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/ident-noetig')->where('reason', 'linked')->where('available', true));

        $this->post(route('ident.switch'))->assertRedirect(route('eduksx.federation.redirect', ['provider' => IdentLogin::PROVIDER]))
            ->assertSessionHas('inertia.clear_history', true);
        $this->assertGuest();
        $this->role('school_head', 'pedagogy.principal');
        $this->viaIdent();
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->get(route('ident.required'))->assertRedirect(route('login.target'));
        $this->post(route('ident.switch'))->assertNotFound();
    }

    public function test_hinweis_fehlt_ohne_ident_und_ohne_verknuepfung(): void
    {
        $user = $this->account();
        $this->login($user);
        $this->get(route('ident.required'))->assertRedirect(route('login.target'));
        $this->post(route('ident.switch'))->assertNotFound();
        $this->rolesFromIdent(led: false);
        $this->login($user);
        $this->assertNotSame(route('ident.required'), $this->get('/verwaltung/einschulungen')->headers->get('Location'));
    }

    /** R16: Funktionen verknüpfter Konten und nach der Zuordnung alle nur in Ident, auch neue Konten. */
    public function test_vergabe_nur_in_ident(): void
    {
        $this->rolesFromIdent(led: false);
        $actor = $this->account();
        $linked = $this->linked();
        $this->assertSame(IdentRoles::GRANTED_THERE, AccessFunctions::problem($linked, 'pedagogy.principal', null, 'GR 2026-1'));
        $this->assertNotSame(IdentRoles::GRANTED_THERE, AccessFunctions::problem($actor, 'pedagogy.principal', null, 'GR 2026-1'));
        $this->assertFalse(IdentRoles::leads());

        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        $this->assertSame(IdentRoles::GRANTED_THERE, AccessFunctions::problem($actor, 'pedagogy.principal', null, 'GR 2026-1'));
        $before = User::query()->count();
        try {
            app(AccountAdministration::class)->create($actor, 'Erfundene Person', 'neu@schule.example', 'reader');
            $this->fail('Konto angelegt');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('EduKSX-Ident', $e->getMessage());
        }
        $this->assertSame($before, User::query()->count());
    }

    /** Primar-Konto, verknüpft, mit Lieferauftrag in einem offenen Übertritt (#433, #510). */
    private function office(): User
    {
        $municipality = SendingMunicipality::factory()->create(['platform_id' => '019a0000-0000-7000-8000-00000000000a']);
        $user = User::factory()->withTwoFactor()->make(['email' => 'p.meier@beispielhausen.example', 'role' => User::PRIMARY_OFFICE]);
        $user->forceFill(['sending_municipality_id' => $municipality->id])->save();
        $this->linkIdent($user);
        $this->transition = $this->transition($municipality, SchoolYear::current() + 1);

        return $user;
    }

    /** Offener Übertritt mit dieser und einer zweiten Gemeinde. */
    private function transition(SendingMunicipality $municipality, int $year): TransitionRound
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => $year, 'submission_due_on' => now()->addWeek()->toDateString()]);
        foreach ([$municipality, SendingMunicipality::factory()->create()] as $sender) {
            (new MunicipalityDelivery)->forceFill(['organization_id' => Organization::id(), 'transition_round_id' => $round->id, 'sending_municipality_id' => $sender->id,
                'due_on' => now()->addWeek()->toDateString(), 'invited_at' => now()])->save();
        }
        TransitionScopes::open($round);

        return $round;
    }

    /**
     * Geltungsbereiche, wie Ident sie nach der Meldung führt (UT2): Kennung des Übertritts und der Gemeinde darin.
     *
     * @return array<string, string>
     */
    private function bound(?TransitionRound $round = null, bool $own = true): array
    {
        $round ??= $this->transition;
        $scope = TransitionScope::query()->where('transition_round_id', $round?->id)->sole();
        $ids = SendingMunicipality::query()->where('platform_id', '019a0000-0000-7000-8000-00000000000a')->pluck('id');

        return ['organization' => Organization::id(), 'transition' => $scope->reference, 'sending_organization' => (string) TransitionScopeMunicipality::query()
            ->where('transition_scope_id', $scope->id)->whereIn('sending_municipality_id', $ids, not: ! $own)->sole()->reference];
    }

    /** @param  array<string, string>  $scopes */
    private function primaryRole(array $scopes, ?string $until = null, string ...$roles): void
    {
        $until ??= AccessFunctions::schoolYearEnd()->addDay()->utc()->format('Y-m-d\TH:i:s\Z');
        $this->ident->roles = ['registry' => array_map(fn (string $role): array => ['role' => $role, 'scopes' => $scopes, 'inherited' => false, 'assignment' => (string) Str::uuid7(),
            'source_role' => 'transition.administration_head'] + ($until !== '' ? ['valid_until' => $until] : []), $roles ?: ['primary_office', 'primary_staff_manager', 'primary_proposer'])];
    }

    /** #433 P1, P2, P6: Anmeldung über Ident, Rechte nur in der eigenen Gemeinde. */
    public function test_primar_konto_mit_funktion_fuer_die_eigene_gemeinde(): void
    {
        $this->rolesFromIdent();
        $user = $this->office();
        $this->primaryRole($this->bound());

        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->get(route('login.target'))->assertRedirect(route('primar.index'));

        $this->get('/primar')->assertOk();
        $this->get('/primar/gemeinde')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('can_manage', false)->where('people.0.ident', false));
        // Personen der Gemeinde verwaltet nie eine Rolle aus Ident (Auflage 1544), auch mit frischem zweitem Faktor nicht
        $this->assertFalse(Gate::forUser($user)->allows('primary_staff.manage'));
        $this->assertFalse(AccountRights::isPrimaryAdministrator($user));
        $this->assertTrue(Gate::forUser($user)->allows('primary_deliveries.write'));
        $this->assertSame(['primary_deliveries.write', 'transition_proposals.write'], array_keys(array_filter(RoleModel::map($user))));
        $this->get('/verwaltung/einschulungen')->assertForbidden();
        // mit dem Passwort angemeldet gilt nichts davon
        $this->flushSession();
        $this->login($user);
        $this->get('/primar')->assertRedirect(route('ident.required'));
        $this->assertNotContains(true, RoleModel::map($user));
    }

    /** Auflage 1544: Die Personenverwaltung aus Ident gibt es nie; das ist kein Fehler der Zuweisung und darum kein Hinweis. */
    public function test_eigene_rechte_der_leitung_ohne_hinweis(): void
    {
        $this->rolesFromIdent();
        $this->office();
        $this->primaryRole($this->bound());
        $this->viaIdent();
        $this->get('/konto/rechte')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('misfit', false)
            ->where('data.roles', fn (mixed $roles): bool => collect($roles)->pluck('name')->sort()->values()->all() === ['Schulverwaltung Primarschule', 'Zugänge vorschlagen']));
    }

    /**
     * #510 Paket 6e: Die Leitung schlägt vor, immer mit derselben Antwort, und erkennt nie, was daraus wurde (Auflagen 1537, 2119).
     */
    public function test_leitung_schlaegt_einen_zugang_vor(): void
    {
        $this->rolesFromIdent();
        $user = $this->office();
        $round = $this->transition;
        $this->assertNotNull($round);
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $user->sending_municipality_id]);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => '6a']);
        [$first, $second] = [$this->ownTeacher($round, $user, $class, 'a.blum@beispielhausen.example'), $this->ownTeacher($round, $user, $class, 'b.kern@beispielhausen.example')];
        TransitionScopes::sync($round->id);
        config(['registry.ident_transitions' => ['enabled' => true, 'access' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0002', 'assign_token' => 'fake-token-0003']]);
        $delivery = MunicipalityDelivery::query()->where('transition_round_id', $round->id)->where('sending_municipality_id', $user->sending_municipality_id)->sole();
        $page = "/primar/einschulungen/{$round->id}/klassen";
        $propose = fn (TransitionTeacher $teacher) => $this->post("{$page}/{$class->id}/lehrpersonen/{$teacher->id}/vorschlag");

        // Rolle ohne Bindung: nichts
        $this->primaryRole($this->bound());
        $this->viaIdent();
        $this->get($page)->assertRedirect(route('ident.required'));
        $propose($first)->assertRedirect(route('ident.required'));
        $lead = new TransitionLeadBinding;
        $lead->forceFill(['transition_scope_municipality_id' => TransitionScopeMunicipality::query()->where('sending_municipality_id', $user->sending_municipality_id)->sole()->id,
            'assignment_id' => (string) Str::uuid(), 'user_id' => $user->id, 'ends_on' => now()->addMonth()->toDateString()])->save();

        // erst nach dem Abschluss der Lieferung
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('proposing', 'after_completion'));
        $propose($first)->assertSessionHasErrors('proposal');
        $delivery->forceFill(['delivered_at' => now(), 'completed_at' => now()])->save();
        $answer = $propose($first)->assertSessionHasNoErrors()->getSession()->get('status');
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('proposing', 'open')->where('schools.0.classes.0.teachers', fn (mixed $rows): bool => collect($rows)->pluck('proposed', 'id')->all() == [$first->id => true, $second->id => false]));
        $this->assertDatabaseCount('transition_assignment_proposals', 1);
        // nochmals: gleiche Antwort, kein zweiter
        $this->assertSame($answer, $propose($first)->getSession()->get('status'));
        $this->assertDatabaseCount('transition_assignment_proposals', 1);

        // schon ein Link oder weiterverfolgt: gleiche Antwort, für die Leitung offen
        AccessLink::query()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $second->id, 'token_hash' => str_repeat('b', 64), 'expires_at' => now()->addMonth()]);
        $this->assertSame($answer, $propose($second)->getSession()->get('status'));
        $claim = new TransitionClaim;
        $claim->forceFill(['transition_scope_id' => TransitionScope::query()->sole()->id, 'claim_id' => (string) Str::uuid()])->save();
        $row = TransitionAssignmentProposal::query()->where('transition_teacher_id', $first->id)->sole();
        $row->forceFill(['state' => TransitionAssignmentProposal::PURSUED, 'transition_claim_id' => $claim->id, 'codes_sent' => 1])->save();
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('schools.0.classes.0.teachers', fn (mixed $rows): bool => collect($rows)->pluck('proposed', 'id')->all() == [$first->id => false, $second->id => true]
            && collect($rows)->every(fn (array $r): bool => $r['invited_on'] === null && $r['detachable'] === false))
            ->where('teachers', fn (mixed $rows): bool => collect($rows)->every(fn (array $r): bool => $r['invited'] === false && $r['email_fixed'] && ! $r['deletable'])));
        $this->assertSame($answer, $propose($first)->getSession()->get('status'));
        $this->assertNotNull($row->refresh()->proposed_again_at);

        // Lieferung wieder offen: für beide dieselbe Sperre mit demselben Text
        $delivery->forceFill(['completed_at' => null])->save();
        $texts = [];
        foreach ([$first, $second] as $teacher) {
            $texts[] = $this->delete("{$page}/{$class->id}/lehrpersonen/{$teacher->id}")->assertSessionHasErrors('teacher')->getSession()->get('errors')->first('teacher');
            $texts[] = $this->put("/primar/einschulungen/{$round->id}/lehrpersonen/{$teacher->id}", ['given_name' => 'A', 'family_name' => 'B', 'email' => $teacher->id.'@beispielhausen.example'])
                ->assertSessionHasErrors('email')->getSession()->get('errors')->first('email');
        }
        // auch die Versionsnummer verrät keinen Link (Auflage 2124)
        $stamp = null;
        $this->get($page)->assertInertia(function (AssertableInertia $p) use (&$stamp): void {
            $stamp = $p->toArray()['props']['teachers'][0];
        });
        TransitionTeacher::query()->whereKey($stamp['id'])->update(['lock_version' => 9]);
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('teachers.0.lock_version', $stamp['lock_version']));
        $change = ['given_name' => 'Neu', 'family_name' => $stamp['family_name'], 'lock_version' => $stamp['lock_version']];
        $this->put("/primar/einschulungen/{$round->id}/lehrpersonen/{$stamp['id']}", $change)->assertSessionHasNoErrors();
        $this->put("/primar/einschulungen/{$round->id}/lehrpersonen/{$stamp['id']}", $change)->assertSessionHasErrors();
        TransitionClass::query()->whereKey($class->id)->update(['lock_version' => 7]);
        $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('schools.0.classes.0.lock_version', 0));
        $texts[] = $this->put("{$page}/{$class->id}", ['name' => '6b', 'school_id' => $school->id, 'lock_version' => 1])->assertSessionHasErrors('class')->getSession()->get('errors')->first('class');
        $texts[] = $this->delete("{$page}/{$class->id}")->assertSessionHasErrors('class')->getSession()->get('errors')->first('class');
        $this->assertCount(1, array_unique($texts));
        $delivery->forceFill(['completed_at' => now()])->save();

        // Auflage 2119: gesperrt oder abgelaufen gibt nichts, bei jeder Anfrage geprüft
        foreach ([['held_at' => now()], ['held_at' => null, 'ends_on' => now()->subDay()->toDateString()], ['ends_on' => now()->addMonth()->toDateString(), 'user_id' => null]] as $change) {
            $lead->forceFill($change)->save();
            // samt der Liste der Gemeinde, obwohl das Token noch gilt (Auflage 2144)
            $this->get($page)->assertRedirect(route('ident.required'));
            $propose($first)->assertRedirect(route('ident.required'));
        }
    }

    /** #1045: Die Leitung meldet einen Austritt; weder Antwort noch Seite verrät, ob es einen Zugang gab (Auflage 2655). */
    public function test_leitung_meldet_einen_austritt(): void
    {
        $this->rolesFromIdent();
        $user = $this->office();
        $round = $this->transition;
        $this->assertNotNull($round);
        $school = SendingSchool::factory()->create(['sending_municipality_id' => $user->sending_municipality_id]);
        $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => '6a']);
        $teachers = array_map(fn (string $name): TransitionTeacher => $this->ownTeacher($round, $user, $class, $name.'@beispielhausen.example'), ['ohne', 'link', 'zugang']);
        TransitionScopes::sync($round->id);
        config(['registry.ident_transitions' => ['enabled' => true, 'access' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0002', 'assign_token' => 'fake-token-0003']]);
        AccessLink::query()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teachers[1]->id, 'token_hash' => str_repeat('b', 64), 'expires_at' => now()->addMonth()]);
        $binding = new TransitionAssignmentBinding;
        $binding->forceFill(['transition_scope_class_id' => TransitionScopeClass::query()->where('transition_class_id', $class->id)->sole()->id, 'transition_class_id' => $class->id,
            'transition_teacher_id' => $teachers[2]->id, 'assignment_id' => (string) Str::uuid(), 'ends_on' => now()->addMonth()->toDateString()])->save();
        $url = fn (TransitionTeacher $teacher): string => "/primar/einschulungen/{$round->id}/lehrpersonen/{$teacher->id}/austritt";

        $this->primaryRole($this->bound());
        $this->viaIdent();
        $this->post($url($teachers[0]))->assertRedirect(route('ident.required'));   // Rolle ohne Bindung
        $this->assertNull($teachers[0]->refresh()->departed_at);
        $lead = new TransitionLeadBinding;
        $lead->forceFill(['transition_scope_municipality_id' => TransitionScopeMunicipality::query()->where('sending_municipality_id', $user->sending_municipality_id)->sole()->id,
            'assignment_id' => (string) Str::uuid(), 'user_id' => $user->id, 'ends_on' => now()->addMonth()->toDateString()])->save();
        $this->withSession([StepUp::SESSION => now()->getTimestamp()]);

        // Lehrperson einer anderen Gemeinde
        $foreign = TransitionTeacher::factory()->create(['transition_round_id' => $round->id, 'sending_municipality_id' => SendingMunicipality::factory()->create()->id]);
        $this->post($url($foreign))->assertNotFound();

        $rows = function () use ($round): array {
            $seen = [];
            $this->get("/primar/einschulungen/{$round->id}/klassen")->assertInertia(function (AssertableInertia $p) use (&$seen): void {
                foreach ($p->toArray()['props']['schools'][0]['classes'][0]['teachers'] as $row) {
                    $seen[$row['id']] = array_diff_key($row, ['id' => 0, 'name' => 0]);
                }
            });

            return $seen;
        };
        $this->assertCount(1, array_unique($rows(), SORT_REGULAR));
        foreach ($teachers as $teacher) {
            $this->assertSame(TransitionDepartures::REPORTED, $this->post($url($teacher))->assertSessionHasNoErrors()->getSession()->get('status'));
        }
        $this->post($url($teachers[0]))->assertSessionHas('status', TransitionDepartures::REPORTED);   // nochmals: gleiche Antwort
        $this->assertCount(1, array_unique($rows(), SORT_REGULAR));
        $this->assertTrue($rows()[$teachers[2]->id]['departed']);
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
        $this->assertSame(0, AccessLink::query()->whereNull('revoked_at')->count());
        $log = (string) json_encode(DB::table('security_events')->where('action', 'transition_access.departure_reported')->get());
        $this->assertStringNotContainsString('beispielhausen', $log);

        // löschen und neu erfassen hebt die Meldung nicht auf
        TransitionClassTeacher::query()->where('transition_teacher_id', $teachers[0]->id)->delete();
        $this->delete("/primar/einschulungen/{$round->id}/lehrpersonen/{$teachers[0]->id}")->assertSessionHasErrors('teacher');
        $this->assertModelExists($teachers[0]);

        MunicipalityDelivery::query()->where('transition_round_id', $round->id)->update(['delivered_at' => now(), 'completed_at' => now()]);
        $this->post("/primar/einschulungen/{$round->id}/klassen/{$class->id}/lehrpersonen/{$teachers[1]->id}/vorschlag")->assertSessionHasErrors('proposal');
    }

    private function ownTeacher(TransitionRound $round, User $user, TransitionClass $class, string $email): TransitionTeacher
    {
        $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $round->id, 'sending_municipality_id' => $user->sending_municipality_id, 'email' => $email]);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id]);

        return $teacher;
    }

    /** #530: Die Übersicht zeigt nur Rollen, die zum Konto passen, mit der Herkunft EduKSX-Ident. */
    public function test_eigene_rechte_ueber_ident(): void
    {
        $this->rolesFromIdent();
        $this->office();   // Gemeinde und Übertritt für die unpassende Rolle
        $this->ident->subject = 'verwaltung-0001';
        $this->linkIdent($this->account(), 'verwaltung-0001');
        $this->role('secretariat', 'administration.pupils');
        $this->ident->roles['registry'][] = ['role' => 'primary_office', 'scopes' => $this->bound(), 'inherited' => false, 'assignment' => (string) Str::uuid7(),
            'source_role' => 'transition.administration', 'valid_until' => now()->addMonth()->utc()->format('Y-m-d\TH:i:s\Z')];
        $this->viaIdent();
        $this->get('/konto/rechte')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('misfit', true)
            ->has('data.roles', 1)->where('data.roles.0.name', 'Sekretariat')->where('data.roles.0.origin', 'ident')->where('data.roles.0.valid_until', null));

        // ohne unpassende Rolle kein Hinweis
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->role('secretariat', 'administration.pupils');
        $this->viaIdent();
        $this->get('/konto/rechte')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('misfit', false)->has('data.roles', 1));
    }

    /** Auflage 1532: Bei späterem Stichtag der Registry bleibt der 31. Juli das Ende einer Zuweisung (UT8). */
    public function test_spaeterer_stichtag_verlaengert_keine_zuweisung(): void
    {
        config(['registry.school_year.cutoff' => '08-15']);
        $this->office();
        $round = $this->transition;
        $this->assertNotNull($round);
        $round->forceFill(['access_ends_on' => null])->save();
        $municipality = SendingMunicipality::query()->where('platform_id', '019a0000-0000-7000-8000-00000000000a')->sole();
        $this->assertSame($round->school_year_start.'-08-15', $round->accessEndsAt()->toDateString());

        $until = fn (string $day): ?TransitionRound => TransitionTokens::round($this->bound(), $municipality, new DateTimeImmutable($round->school_year_start.$day));
        $this->assertNull($until('-08-14T22:00:00Z'));
        $this->assertNull($until('-07-31T22:00:01Z'));
        $this->assertSame($round->id, $until('-07-31T22:00:00Z')?->id);   // Mitternacht nach dem 31. Juli in Zürich
    }

    /** #433 P2, P4, P5: Fremde, fehlende oder schulweite Gemeinde, falsche Funktion und zu spätes Ende geben keine Rechte. */
    #[DataProvider('misfits')]
    public function test_primar_konto_ohne_passende_funktion(string $case, ?string $until, string ...$roles): void
    {
        $this->rolesFromIdent();
        $user = $this->office();
        $own = $this->bound();
        $this->primaryRole(match ($case) {
            'fremd' => $this->bound(own: false),
            'schulweit' => ['organization' => Organization::id()],
            'ohne Übertritt' => array_diff_key($own, ['transition' => 1]),
            'Kennung der Plattform' => ['sending_organization' => '019a0000-0000-7000-8000-00000000000a'] + $own,
            'unbekannter Übertritt' => ['transition' => (string) Str::uuid()] + $own,
            'nur eine Klasse' => $own + ['transition_class' => (string) Str::uuid()],
            default => $own,
        }, $until, ...$roles);
        $this->viaIdent();
        $this->assertAuthenticatedAs($user);

        $this->get(route('login.target'))->assertRedirect(route('ident.required'));
        $this->get(route('ident.required'))->assertInertia(fn (AssertableInertia $page) => $page->where('reason', 'municipality'));
        $this->assertNotContains(true, RoleModel::map($user));
        $this->assertFalse(Gate::forUser($user)->allows('primary_deliveries.write'));
        $this->assertFalse(Gate::forUser($user)->allows('transition_students.read_personal'));
        $this->assertFalse(RoleModel::allowsRecords($user, 'transition_students.read_protected', [(string) Str::uuid7()]));
        $this->assertFalse(Gate::forUser($user)->allows('roles.confirm'));
        $this->assertFalse(AccountRights::isSchoolHead($user));
        $this->get(route('login.target'));
        $log = DB::table('security_events')->where('action', 'login.municipality_mismatch')->pluck('details');
        $this->assertCount(1, $log);
        $this->assertStringNotContainsString('019a0000', (string) $log[0]);
    }

    /** @return array<string, list<string|null>> */
    public static function misfits(): array
    {
        return [
            'fremde Gemeinde' => ['fremd', null],
            'schulweit' => ['schulweit', null],
            'ohne Übertritt' => ['ohne Übertritt', null],
            'Kennung der Plattform' => ['Kennung der Plattform', null],
            'unbekannter Übertritt' => ['unbekannter Übertritt', null],
            'nur eine Klasse' => ['nur eine Klasse', null],
            'zu spät' => ['eigen', '2099-07-31T22:00:00Z'],
            'unbefristet' => ['eigen', ''],
            'Abgebende Lehrperson' => ['eigen', null, 'transition_teacher'],
            'nur Personen verwalten' => ['eigen', null, 'primary_staff_manager'],
            'Funktionen der Sek' => ['eigen', null, 'school_head', 'manager', 'approver'],
        ];
    }

    /** Der Wechsel zur Testperson nimmt die Rollen weg, nicht das Kennzeichen für eine Abmeldung durch Ident (#434). */
    public function test_testperson_endet_mit_der_abmeldung_bei_ident(): void
    {
        config(['eduksx.federation.backchannel_logout' => true]);
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->viaIdent();
        $this->assertAuthenticatedAs($user);
        $mark = session(FederatedSessions::SESSION);
        $this->assertIsArray($mark);
        config(['registry.test_mode.enabled' => true, 'registry.test_mode.testers' => [$user->email], 'app.url' => 'http://localhost']);
        TestMode::markInstance(true);
        TestMode::personas();

        $this->post('/testmodus/person/'.User::query()->where('is_test_persona', true)->firstOrFail()->id)->assertRedirect();

        $this->assertNotSame($user->id, auth()->id());
        $this->assertSame($mark, session(FederatedSessions::SESSION));
        $this->assertNull(session(Federation::SESSION_PROVIDER));
    }

    /** Nach dem Archivieren der Gemeinde und bei einem Konto der Sek gelten die Primar-Funktionen nie. */
    public function test_primar_funktion_ohne_gemeinde(): void
    {
        $this->rolesFromIdent();
        $user = $this->office();
        $this->primaryRole($this->bound());
        $this->viaIdent();
        $this->get('/primar')->assertOk();
        // die Kennung der Plattform zählt nicht mehr, nur jene im Übertritt (UT2)
        SendingMunicipality::query()->whereKey($user->sending_municipality_id)->update(['platform_id' => null]);
        $this->get('/primar')->assertOk();
        SendingMunicipality::query()->update(['archived_at' => now()]);
        $this->get('/primar')->assertRedirect(route('ident.required'));
        $this->flushSession();
        auth()->logout();
        $user->delete();

        $staff = $this->linked();
        $this->primaryRole(['organization' => Organization::id()]);
        $this->viaIdent();
        $this->assertAuthenticatedAs($staff);
        $this->get('/primar')->assertForbidden();
        $this->assertNotContains(true, RoleModel::map($staff));
    }

    /** KONZEPT-IDENT UT8, #510: Das Token gilt nur für den offenen Übertritt, den es nennt. */
    public function test_token_gilt_nur_fuer_den_genannten_uebertritt(): void
    {
        $this->rolesFromIdent();
        $user = $this->office();
        $named = $this->transition;
        $this->assertNotNull($named);
        $other = $this->transition(SendingMunicipality::query()->whereKey($user->sending_municipality_id)->sole(), SchoolYear::current() + 2);
        $this->primaryRole($this->bound());
        $this->viaIdent();

        $this->get('/primar')->assertOk();
        $this->assertSame([$named->id], MunicipalityDeliveries::grantedTo($user)->pluck('transition_round_id')->all());
        $this->get('/primar/einschulungen/'.$named->id.'/kinder')->assertOk();
        $this->get('/primar/einschulungen/'.$other->id.'/kinder')->assertNotFound();
        $this->post('/primar/einschulungen/'.$other->id.'/schulhaeuser', ['name' => 'Schulhaus Muster'])->assertNotFound();
        // ausserhalb der eigenen Sitzung über Ident ist nichts bekannt
        $this->flushSession();
        $this->login($user);
        $this->assertNull(MunicipalityDeliveries::openFor($user, $named));
    }

    /** Dasselbe Token gibt nach dem Abschluss, nach dem Wiederöffnen und nach dem Abschluss allein in Ident keine Rechte mehr. */
    #[DataProvider('endings')]
    public function test_altes_token_nach_dem_ende_des_uebertritts(string $ending): void
    {
        $this->rolesFromIdent();
        $user = $this->office();
        $this->primaryRole($this->bound());
        $this->viaIdent();
        $this->get('/primar')->assertOk();
        $round = $this->transition;
        $this->assertNotNull($round);
        if ($ending === 'nur in Ident') {
            TransitionScopes::closeScope(TransitionScope::query()->sole());
        } elseif ($ending === 'Gemeinde entfernt') {
            MunicipalityDelivery::query()->where('sending_municipality_id', $user->sending_municipality_id)->delete();
            TransitionScopes::sync($round->id);
        } elseif ($ending === 'Enddatum') {
            $round->forceFill(['access_ends_on' => now()->toDateString()])->save();
        } else {
            TransitionScopes::close($round);
            $round->forceFill($ending === 'abgeschlossen' ? ['status' => 'closed', 'closed_at' => now()] : ['reopened_at' => now()])->save();
        }

        $this->get('/primar')->assertRedirect(route('ident.required'));
        $this->assertNotContains(true, RoleModel::map($user));
        $this->assertNull(MunicipalityDeliveries::openFor($user, $round->refresh()));
        $this->post('/primar/einschulungen/'.$round->id.'/schulhaeuser', ['name' => 'Schulhaus Muster'])->assertRedirect(route('ident.required'));
        $this->assertSame(0, SendingSchool::query()->count());
    }

    /** @return array<string, list<string>> */
    public static function endings(): array
    {
        return ['abgeschlossen' => ['abgeschlossen'], 'wiedergeöffnet' => ['wiedergeöffnet'], 'nur in Ident' => ['nur in Ident'],
            'Gemeinde entfernt' => ['Gemeinde entfernt'], 'Enddatum' => ['Enddatum']];
    }

    /** Auflage 1405: Nennt das Token zwei Gemeinden, gilt nur die eigene, auch bei einer Prüfung mit Geltungsbereich. */
    public function test_token_mit_zwei_gemeinden_gibt_nur_die_eigene(): void
    {
        $this->rolesFromIdent();
        $user = $this->office();
        $this->primaryRole($this->bound());
        $own = $this->ident->roles['registry'];
        $this->primaryRole($this->bound(own: false));
        $this->ident->roles = ['registry' => [...$own, ...$this->ident->roles['registry']]];
        $this->viaIdent();
        $this->get('/primar')->assertOk();

        $this->assertTrue(Gate::forUser($user)->allows('primary_deliveries.write'));
        $this->assertFalse(Gate::forUser($user)->allows('primary_deliveries.write', [array_map(fn (string $id): array => [$id], $this->bound(own: false))]));
    }

    /** Ein veralteter Sperrstand sperrt nur die heiklen Rechte; die Gemeinde passt trotzdem. */
    public function test_primar_konto_bei_veraltetem_sperrstand(): void
    {
        $this->rolesFromIdent();
        $user = $this->office();
        $this->primaryRole($this->bound());
        $this->viaIdent();
        DB::table('access_states')->where('source', AccessState::IDENT)->update(['synced_at' => now()->utc()->subMinutes(5)]);

        $this->get(route('login.target'))->assertRedirect(route('primar.index'));
        $this->get('/primar')->assertOk();
        $this->assertTrue(RoleModel::shows($user, 'primary_deliveries.write'));
        $this->assertSame([], RoleModel::identRoles($user));
        $this->assertFalse(DB::table('security_events')->where('action', 'login.municipality_mismatch')->exists());
    }

    /** Auflage 1403: Abgelehnt nennt das Protokoll den Datensatz und den wahren Grund, mit und ohne unpassenden Eintrag. */
    public function test_abgelehnter_zugriff_nennt_datensatz_und_grund(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('reader', 'administration.pupils');
        $this->viaIdent();
        $last = fn (): array => (array) json_decode((string) DB::table('security_events')->where('details', 'like', '%read_protected%')->orderByDesc('id')->value('details'), true);
        $this->get('/verwaltung/einschulungen')->assertOk();
        $record = (string) Str::uuid7();
        $this->assertFalse(RoleModel::allowsRecords($user, 'transition_students.read_protected', [$record]));
        $this->assertStringContainsString($record, (string) json_encode($last()));

        // der einzige Eintrag mit dem Recht passt nicht zum Konto
        $this->flushSession();
        auth()->logout();
        DB::table('identity_links')->where('account_id', $user->id)->delete();
        $primary = $this->office();
        $this->primaryRole($this->bound(), null, 'manager');
        $this->viaIdent();
        $this->assertAuthenticatedAs($primary);
        $this->get('/primar')->assertRedirect(route('ident.required'));
        Cache::flush();   // sonst zählt der Core gleiche Ablehnungen nur
        $other = (string) Str::uuid7();
        $this->assertFalse(RoleModel::allowsRecords($primary, 'transition_students.read_protected', [$other]));
        $this->assertStringContainsString($other, (string) json_encode($last()));
    }

    /** R21: Das Notfallkonto wirkt gerade dann, wenn Ident ausfällt, und erhält auch neben Ident nur sein eigenes Recht. */
    public function test_notfallkonto_bei_ausfall_von_ident(): void
    {
        $this->rolesFromIdent();
        config(['eduksx.federation.emergency_contacts' => 'betrieb@schule.example,aufsicht@schule.example']);
        $store = fn (): User => $this->emergency(1);
        $user = $store();
        $shows = function (User $user, string $status): void {
            $this->login($user);
            $this->get('/notfall')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('notfall')
                ->where('allowed', true)->where('checks.1.status', $status));
            $this->assertNotContains(true, RoleModel::map($user));
        };
        $shows($user, 'ok');
        $this->travel(1)->days();   // Sperrstand veraltet
        $this->flushSession();
        $this->assertTrue(AccessState::isStale(Organization::id(), AccessState::IDENT));
        $user = $store();
        $shows($user, 'error');
        config([IdentRoles::SWITCH.'.url' => null]);
        $shows($user, 'error');
    }

    /** Auflage 1384: Lücken und ein veralteter Stand sind unter «System» sichtbar. */
    public function test_stand_unter_system(): void
    {
        $status = fn (): ?array => array_values(array_filter(IdentStatus::checks(), fn (array $check): bool => $check['name'] === 'Rollen und zweiter Faktor'))[0] ?? null;
        $this->assertNull($status());
        $this->rolesFromIdent(led: false);
        $this->assertSame('warning', $status()['status']);
        IdentTransitions::lead(Organization::id());
        $this->assertSame('error', $status()['status']);
        $this->synced();
        DB::table('access_states')->where('source', AccessState::IDENT)->update(['released' => null]);
        $this->assertStringContainsString('Kein freigegebener Stand', $status()['text']);
        $this->synced();
        $this->assertSame('ok', $status()['status']);
        config([IdentRoles::SWITCH.'.token' => null]);
        $this->assertSame('error', $status()['status']);
        $this->assertStringContainsString('ohne Wirkung', $status()['text']);
    }

    /** Auflage 1384: Bei einer Lücke in der Umgebung gelten für verknüpfte Konten nicht wieder die lokalen Rollen. */
    public function test_kein_stiller_rueckfall(): void
    {
        $this->switchOn();
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => null]]);
        IdentRoles::apply();
        $linked = $this->linked('pedagogy.principal');
        $local = $this->account('pedagogy.principal');

        $this->assertTrue(IdentRoles::broken());
        $this->assertFalse(RoleModel::shows($linked, 'transition_rounds.read'));
        $this->assertTrue(RoleModel::shows($local, 'transition_rounds.read'));
    }

    /** Auch die Rechteverwaltung des Core, die Vergabe und die Startseite folgen der Lücke. */
    public function test_luecke_sperrt_rechteverwaltung_und_vergabe(): void
    {
        $this->rolesFromIdent(led: false);
        $linked = $this->linked('org_admin');
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        config(['eduksx.access_state.ident_url' => null, IdentRoles::SWITCH.'.token' => null]);

        $this->assertTrue(IdentRoles::broken());
        $this->assertNotContains(true, AuditHoldArea::links($linked));
        $this->assertFalse(AccountRights::has($linked, 'roles.confirm'));
        $this->assertSame(IdentRoles::GRANTED_THERE, AccessFunctions::problem($this->account(), 'pedagogy.principal', null, 'GR 2026-1'));
        $this->artisan('registry:konto-anlegen', ['email' => 'neu@schule.example', '--rolle' => 'reader'])->assertFailed();

        $this->login($linked);
        $this->get('/verwaltung/einschulungen')->assertRedirect(route('ident.required'));
        $this->get(route('ident.required'))->assertInertia(fn (AssertableInertia $page) => $page->where('reason', 'setup')->where('available', false));
        $this->post(route('ident.switch'))->assertNotFound();
    }

    /** Ohne Zuordnung der Schule ginge die Anmeldung über Ident nicht: kein Knopf, die Sitzung bleibt. */
    public function test_hinweis_ohne_zuordnung_der_schule(): void
    {
        $this->rolesFromIdent(led: false);
        $this->login($this->linked());

        $this->get(route('ident.required'))->assertInertia(fn (AssertableInertia $page) => $page->where('reason', 'linked')->where('available', false));
        $this->post(route('ident.switch'))->assertNotFound();
        $this->assertAuthenticated();
    }

    /** Dasselbe ohne Rollenmodell: auch nicht die bisherige Rolle am Konto. */
    public function test_kein_rueckfall_auf_die_bisherige_rolle(): void
    {
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001']]);
        IdentRoles::apply();
        $linked = User::factory()->role('editor')->withTwoFactor()->create();
        $this->linkIdent($linked);
        $local = User::factory()->role('editor')->withTwoFactor()->create();

        $this->assertFalse(RoleModel::shows($linked, 'transition_rounds.read'));
        $this->assertTrue(RoleModel::shows($local, 'transition_rounds.read'));

        // auch ohne jede Angabe zu Ident
        config(['eduksx.federation.providers.'.IdentLogin::PROVIDER => null]);
        $this->assertFalse(RoleModel::shows($linked, 'transition_rounds.read'));
    }

    /** Mit echten Daten bleibt der Schalter ohne Wirkung, solange Auflagen offen sind. */
    public function test_mit_echten_daten_gesperrt(): void
    {
        $this->switchOn();
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001']]);
        $before = app()->environment();
        app()->detectEnvironment(fn (): string => 'production');
        try {
            IdentRoles::apply();
            $this->assertFalse(IdentRoles::enabled());
            $this->assertStringContainsString('echten Daten', implode(' ', IdentRoles::problems()));
        } finally {
            app()->detectEnvironment(fn (): string => $before);
        }
    }

    /** Auflage 1384: Den Entzug meldet Ident nur, solange die Rollen von dort kommen. */
    public function test_entzug_wird_abonniert(): void
    {
        $this->assertNotContains(AccessState::EVENT, config('eduksx.manifest.events_consumed'));
        $this->rolesFromIdent(led: false);
        $this->assertContains(AccessState::EVENT, config('eduksx.manifest.events_consumed'));

        IdentRoles::apply();   // wie beim Start mit zwischengespeicherter Konfiguration
        $this->assertCount(1, array_keys(config('eduksx.manifest.events_consumed'), AccessState::EVENT, true));
    }

    /** Auflage 1319: Ein veralteter Stand sperrt den Export auch in der laufenden Sitzung. */
    public function test_veralteter_stand_sperrt_export(): void
    {
        $this->createClassWithStudents();
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('manager', 'administration.pupils_head');
        $this->viaIdent();
        $this->get('/verwaltung/einschulungen')->assertOk();
        $this->assertTrue(RoleModel::shows($user, 'transition_students.export_special_details'));

        $export = route('verwaltung.runden.export', ['round' => $this->round->id]);
        $this->assertNotSame(403, $this->get($export)->getStatusCode());   // erst nach frischer Bestätigung

        DB::table('access_states')->where('source', AccessState::IDENT)->update(['synced_at' => now()->utc()->subMinutes(5)]);

        $this->get($export)->assertForbidden();
        $this->assertFalse(RoleModel::shows($user, 'transition_students.export_special_details'));
        $this->assertFalse(RoleModel::allowsRecords($user, 'student_origins.export_protected', [$this->student->id]));
    }

    /** Auflage 1320: Die Sperre aus Ident gilt auch für das letzte Konto mit Benutzerverwaltung. */
    public function test_sperre_trifft_auch_das_letzte_konto(): void
    {
        $this->rolesFromIdent();
        $user = $this->linked();
        $this->role('account_manager', 'org_admin');
        $this->viaIdent();
        $this->get(route('admin.benutzer.index'))->assertOk();
        $this->assertTrue(RoleModel::shows($user, 'users.manage'));

        $this->synced([['kind' => 'account', 'effect' => 'locked', 'id' => $this->ident->subject]]);

        $this->assertNotSame(200, $this->get(route('admin.benutzer.index'))->getStatusCode());
        $this->assertFalse(RoleModel::shows($user, 'users.manage'));
    }

    /** Auflage 1380: Die Person sieht selbst, welche ihrer Funktionen ruhen. */
    public function test_ruhende_funktionen_auf_der_eigenen_seite(): void
    {
        $this->travelTo(now()->setTime(0, 30));   // kurz nach Mitternacht ist in UTC noch der Vortag
        $this->rolesFromIdent(led: false);
        $user = $this->linked('pedagogy.principal');
        $this->artisan('eduksx:zuweisungen-pruefen');
        $this->login($user);

        $this->get('/konto/ident')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('dormant', 1)
            ->where('dormant.0.label', AccessFunctions::label('pedagogy.principal'))->where('dormant.0.since', now()->format('Y-m-d')));
    }

    /** Auflage 1386: An wen die Mitteilung geht, wenn Rollen nur Ident kennt; nie doppelt. */
    public function test_auswahl_der_adresse_der_schulleitung(): void
    {
        $this->createClassWithStudents();
        $this->rolesFromIdent(led: false);
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id]);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'draft', 'division' => 'B', 'parent_consent' => 'disagreed']);
        $sentTo = function (string $address): array {
            config(['registry.accounts.school_head_email' => $address]);
            SecondTalkRequest::query()->toBase()->delete();
            Queue::fake();
            app(SecondTalkRequests::class)->submit($this->student, 'Bitte melden', 0);

            return Queue::pushed(SendSecondTalkRequestNotice::class)->map(fn (SendSecondTalkRequestNotice $job): ?string => $job->userId)->values()->all();
        };
        $this->assertSame([null], $sentTo('schulleitung@schule.example'));
        $this->assertSame([], $sentTo(''));

        $house = SecondarySchoolHouse::factory()->create();
        $head = fn (User $user): bool => (new SecondarySchoolHouseHead)->forceFill(['secondary_school_house_id' => $house->id, 'user_id' => $user->id])->save();
        $this->student->loadMissing('transitionClass');
        (new SecondaryHouseRule)->forceFill(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->student->transitionClass->sending_school_id,
            'secondary_school_house_id' => $house->id])->save();
        $linked = $this->linked();
        $head($linked);
        $this->assertSame([$linked->id, null], $sentTo('schulleitung@schule.example'));
        $this->assertSame([$linked->id], $sentTo($linked->email));

        $local = $this->account('pedagogy.principal');
        $head($local);
        $this->assertEqualsCanonicalizing([$linked->id, $local->id], $sentTo('schulleitung@schule.example'));
    }

    /** Auflage 1386: Der Auftrag ohne Konto geht an die Adresse der Schulleitung. */
    public function test_mitteilung_an_adresse_der_schulleitung(): void
    {
        $this->createClassWithStudents();
        $this->rolesFromIdent();
        config(['registry.accounts.school_head_email' => 'schulleitung@schule.example']);
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'division' => 'B', 'parent_consent' => 'disagreed']);
        $request = new SecondTalkRequest;
        $request->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'requested_at' => now(), 'message' => 'Bitte melden', 'lock_version' => 1])->save();

        (new SendSecondTalkRequestNotice($request->id, Organization::id(), null))->handle();

        Mail::assertSent(SecondTalkRequestMail::class, fn (SecondTalkRequestMail $mail): bool => $mail->hasTo('schulleitung@schule.example'));
    }
}
