<?php

namespace Tests\Feature;

use App\Access\AccessFunctions;
use App\Access\AccountAdministration;
use App\Access\AccountErasure;
use App\Access\AccountRights;
use App\Access\AssignmentApproval;
use App\Access\AuditHoldArea;
use App\Access\EmergencyAccounts;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentRoles;
use App\Access\Ident\IdentStatus;
use App\Access\RoleModel;
use App\Auth\TwoFactor;
use App\Jobs\SendSecondTalkRequestNotice;
use App\Mail\SecondTalkRequestMail;
use App\Models\PlacementDecision;
use App\Models\SecondaryHouseRule;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SecondTalkRequest;
use App\Models\TransitionForm;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Process\SecondTalkRequests;
use Database\Factories\UserFactory;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\Federation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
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

        $this->post(route('ident.switch'))->assertRedirect(route('eduksx.federation.redirect', ['provider' => IdentLogin::PROVIDER]));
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

    /** R21: Das Notfallkonto wirkt gerade dann, wenn Ident ausfällt, und erhält auch neben Ident nur sein eigenes Recht. */
    public function test_notfallkonto_bei_ausfall_von_ident(): void
    {
        $this->rolesFromIdent();
        config(['registry.emergency_notice' => 'betrieb@schule.example,aufsicht@schule.example']);
        $store = fn (): User => EmergencyAccounts::store(1, ['login' => EmergencyAccounts::loginName(1), 'password' => 'Ein-langes-Passwort-1-xyz', 'secret' => Totp::secret(), 'step' => 1], '2026-432');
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
        $this->assertTrue(RoleModel::shows($user, 'transition_students.export_ahv_sensitive'));

        $export = route('verwaltung.runden.export', ['round' => $this->round->id]);
        $this->assertNotSame(403, $this->get($export)->getStatusCode());   // erst nach frischer Bestätigung

        DB::table('access_states')->where('source', AccessState::IDENT)->update(['synced_at' => now()->utc()->subMinutes(5)]);

        $this->get($export)->assertForbidden();
        $this->assertFalse(RoleModel::shows($user, 'transition_students.export_ahv_sensitive'));
        $this->assertFalse(RoleModel::allowsRecords($user, 'transition_students.export_protected', [$this->student->id]));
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
        $request = new SecondTalkRequest;
        $request->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'requested_at' => now(), 'message' => 'Bitte melden', 'lock_version' => 1])->save();

        (new SendSecondTalkRequestNotice($request->id, Organization::id(), null))->handle();

        Mail::assertSent(SecondTalkRequestMail::class, fn (SecondTalkRequestMail $mail): bool => $mail->hasTo('schulleitung@schule.example'));
    }
}
