<?php

namespace Tests\Feature;

use App\Access\AccessRegister;
use App\Auth\TwoFactor;
use App\Models\AccessLink;
use App\Models\ParentAccess;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionScopeClass;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Transition\GuardianAuthority;
use App\Transition\RoundLock;
use App\Transition\TransitionScopes;
use EduKSX\Core\Access\Abilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Benutzerverwaltung: Register «Klassenlehrpersonen» und «Eltern» (#1051). Nur erfundene Daten. */
final class AccessRegisterTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const TEACHERS = '/admin/benutzer/klassenlehrpersonen';

    private const PARENTS = '/admin/benutzer/eltern';

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000ff';

    private AccessLink $link;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.parents.enabled' => true]);
        $this->createClassWithStudents();
        $this->inviteTeacher();
        $this->link = AccessLink::query()->sole();
    }

    private function asRole(string $role = 'admin', int $minutes = 0): User
    {
        $user = User::factory()->role($role)->withTwoFactor()->create();
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes($minutes)->getTimestamp()]);

        return $user;
    }

    /** @param array<string, mixed> $changes */
    private function parentAccess(string $name, array $changes = [], ?TransitionStudent $student = null): ParentAccess
    {
        $student ??= $this->student;
        $position = TransitionGuardian::query()->where('transition_student_id', $student->id)->count() + 1;
        $guardian = TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => $position, 'last_name' => $name, 'first_name' => 'Erika', 'email' => strtolower($name).'@familie.example']);
        $access = new ParentAccess;
        $access->forceFill(['transition_student_id' => $student->id, 'transition_guardian_id' => $guardian->id, ...$changes])->save();

        return $access;
    }

    /**
     * @param  array<string, mixed>  $search
     * @return list<array<string, mixed>>
     */
    private function people(string $url, array $search = []): array
    {
        return ($search === [] ? $this->get($url) : $this->post($url, $search))->assertOk()->viewData('page')['props']['people'];
    }

    /** @return array<string, array{string}> */
    public static function otherRoles(): array
    {
        return ['Sekretariat' => ['secretariat'], 'Bearbeiten' => ['editor'], 'Schulleitung' => ['school_head'], 'Lesen' => ['reader'], 'Sonderpädagogik' => ['special_needs']];
    }

    #[DataProvider('otherRoles')]
    public function test_nur_die_administration(string $role): void
    {
        $this->asRole($role);
        foreach ([self::TEACHERS, self::PARENTS] as $url) {
            $this->assertContains($this->get($url)->getStatusCode(), [403, 404]);
            $this->assertContains($this->post($url)->getStatusCode(), [403, 404]);
        }
        $this->post(self::TEACHERS."/{$this->link->id}/widerrufen");
        $this->assertNull($this->link->refresh()->revoked_at);
        $this->assertDatabaseMissing('security_events', ['action' => 'accounts.directory_viewed']);
    }

    public function test_klassenlehrpersonen_mit_zustand_ohne_notiz(): void
    {
        $this->teacher->forceFill(['note' => 'ERFUNDENE-NOTIZ'])->save();
        $this->asRole();
        $response = $this->get(self::TEACHERS)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertDontSee('ERFUNDENE-NOTIZ')->assertDontSee('Bärtschi');
        $this->assertSame([[
            'id' => $this->link->id, 'name' => 'Klara Lehrperson', 'email' => 'klp.6a@example.org', 'class_name' => '6a', 'school' => $this->class->school->name, 'round' => $this->round->name,
            'via' => 'link', 'state' => 'usable', 'href' => "/verwaltung/klassen/{$this->class->id}", 'can_unlock' => false, 'can_revoke' => true,
        ]], $response->viewData('page')['props']['people']);
        $this->get("/verwaltung/klassen/{$this->class->id}")->assertOk();

        $this->link->forceFill(['last_used_at' => now()])->save();
        $this->assertSame('usable', $this->people(self::TEACHERS)[0]['state']);
        $this->link->forceFill(['expires_at' => now()->subDay()])->save();
        $this->assertSame('unusable', $this->people(self::TEACHERS)[0]['state']);
        $this->round->forceFill(['status' => 'closed'])->save();
        $this->assertSame([], $this->people(self::TEACHERS));
    }

    public function test_nur_der_neueste_link_zaehlt(): void
    {
        $this->travel(1)->minutes();
        $this->inviteTeacher();
        $this->asRole();
        $people = $this->people(self::TEACHERS);
        $this->assertCount(1, $people);
        $this->assertNotSame($this->link->id, $people[0]['id']);
        $this->assertSame('usable', $people[0]['state']);
    }

    public function test_entsperren_und_widerrufen_mit_frischem_faktor(): void
    {
        $this->link->forceFill(['locked_at' => now(), 'failed_code_attempts' => 5])->save();
        $this->asRole(minutes: 90);
        $this->post(self::TEACHERS."/{$this->link->id}/entsperren");
        $this->assertNotNull($this->link->refresh()->locked_at);

        $this->asRole();
        $this->assertSame(['locked', true], [$this->people(self::TEACHERS)[0]['state'], $this->people(self::TEACHERS)[0]['can_unlock']]);
        $this->post(self::TEACHERS."/{$this->link->id}/entsperren", ['q' => 'niemand'])->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->url(self::TEACHERS)->where('filters.q', 'niemand')->has('people', 0));
        $this->assertNull($this->link->refresh()->locked_at);
        $this->post(self::TEACHERS."/{$this->link->id}/widerrufen")->assertOk();
        $this->assertNotNull($this->link->refresh()->revoked_at);
        $this->assertSame(['revoked', false, false], array_values(array_intersect_key($this->people(self::TEACHERS)[0], array_flip(['state', 'can_unlock', 'can_revoke']))));
        $this->assertDatabaseHas('security_events', ['action' => 'invitation.revoked']);
        $this->assertDatabaseHas('security_events', ['action' => 'invitation.unlocked']);
    }

    public function test_eltern_ohne_kind_klasse_schulhaus_und_adresse(): void
    {
        $access = $this->parentAccess('Elternteil');
        $this->asRole();
        $response = $this->get(self::PARENTS)->assertOk();
        $this->assertSame([[
            'id' => $access->id, 'name' => 'Erika Elternteil', 'round' => $this->round->name, 'state' => 'unusable',
            'href' => "/verwaltung/einschulungen/{$this->round->id}/elternzugaenge#zugang-{$access->id}",
        ]], $response->viewData('page')['props']['people']);
        foreach (['Bärtschi', 'Zoë', $this->student->id, $access->transition_guardian_id, 'elternteil@familie.example', $this->class->school->name] as $secret) {
            $response->assertDontSee($secret);
        }
        $this->get("/verwaltung/einschulungen/{$this->round->id}/elternzugaenge")->assertOk()->assertSee($access->id);
    }

    public function test_wer_sich_nicht_anmelden_darf_fehlt_auch_in_der_anzahl(): void
    {
        $this->parentAccess('Sichtbar', ['locked_at' => now()]);
        $this->parentAccess('Widerrufen', ['revoked_at' => now()]);
        $this->parentAccess('Vermerk', ['no_access_at' => now()], $this->foreignStudent);
        $none = $this->parentAccess('Ohnesorge', [], $this->foreignStudent);
        DB::table('transition_guardians')->where('id', $none->transition_guardian_id)->update(['authority' => GuardianAuthority::None->value]);
        $left = TransitionStudent::factory()->create(['transition_class_id' => $this->class->id, 'family_name' => 'Weg', 'given_name' => 'Kim']);
        $this->parentAccess('Nichteintretend', [], $left);
        DB::table('transition_students')->where('id', $left->id)->update(['not_entering_at' => now()]);
        $this->asRole();
        $this->assertSame(['Erika Sichtbar' => 'locked', 'Erika Widerrufen' => 'revoked'], array_column($this->people(self::PARENTS), 'state', 'name'));
        $this->assertSame([], $this->people(self::PARENTS, ['q' => 'Vermerk']));
        $this->get(self::PARENTS)->assertInertia(fn (AssertableInertia $page) => $page->where('pagination.total', 2));
        $this->round->forceFill(['reopened_at' => now()])->save();
        $this->assertSame([], $this->people(self::PARENTS));
    }

    public function test_eltern_nur_mit_schalter_und_frischem_faktor(): void
    {
        $this->asRole(minutes: 90);
        $this->get(self::PARENTS)->assertRedirect();
        $this->get(self::TEACHERS)->assertOk();
        $this->asRole(minutes: 30);
        $this->get(self::PARENTS)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('parentRegister', true));
        config(['registry.parents.enabled' => false]);
        $this->get(self::PARENTS)->assertNotFound();
        $this->get(self::TEACHERS)->assertInertia(fn (AssertableInertia $page) => $page->where('parentRegister', false));
    }

    public function test_suche_filter_seiten_und_protokoll(): void
    {
        $this->parentAccess('Müller', ['locked_at' => now()]);
        $this->parentAccess('Zweite');
        $this->asRole();
        $this->assertSame(['Erika Müller'], array_column($this->people(self::PARENTS, ['q' => 'mueller ERIKA']), 'name'));
        $this->assertSame(['Erika Zweite'], array_column($this->people(self::PARENTS, ['state' => 'unusable']), 'name'));
        $this->assertCount(2, $this->people(self::PARENTS, ['round' => $this->round->id]));
        $this->assertSame([], $this->people(self::PARENTS, ['round' => '00000000-0000-7000-8000-000000000000']));
        // ein Name in der Adresse wirkt nicht
        $this->get(self::PARENTS.'?q=mueller')->assertInertia(fn (AssertableInertia $page) => $page->where('filters.q', '')->has('people', 2));
        $this->assertCount(1, $this->people(self::TEACHERS, ['q' => 'klp.6a@example.org']));
        $this->assertSame([], $this->people(self::TEACHERS, ['q' => 'niemand']));
        $details = DB::table('security_events')->where('action', 'accounts.directory_viewed')->pluck('details')->implode(' ');
        $this->assertStringContainsString('parents', $details);
        foreach (['ueller', 'niemand', 'example.org'] as $text) {
            $this->assertStringNotContainsString($text, $details);
        }
        $this->post(self::PARENTS, ['page' => 99])->assertInertia(fn (AssertableInertia $page) => $page->where('pagination', ['current_page' => 1, 'last_page' => 1, 'total' => 2]));
        $this->assertGreaterThan(1, AccessRegister::PER_PAGE);
    }

    /** Rolle «Administration» ohne einzelne Rechte */
    private function adminWithout(string ...$rights): void
    {
        config(['eduksx.access.roles.admin' => array_values(array_diff(Abilities::roles()['admin'], $rights))]);
        $this->asRole();
    }

    /** Zugang über EduKSX-Ident für eine zweite Lehrperson in der Klasse 6b */
    private function bindIdent(): TransitionAssignmentBinding
    {
        $class = TransitionClass::query()->where('name', '6b')->sole();
        $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'family_name' => 'Identperson', 'given_name' => 'Ivo', 'email' => 'ivo@schule.example']);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id]);
        TransitionScopes::open($this->round->refresh());
        $binding = new TransitionAssignmentBinding;
        $binding->forceFill([
            'transition_scope_class_id' => TransitionScopeClass::query()->where('transition_class_id', $class->id)->sole()->id,
            'transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id, 'assignment_id' => (string) Str::uuid(), 'ends_on' => now()->addMonth()->toDateString(),
        ])->save();

        return $binding;
    }

    public function test_zugaenge_ueber_ident_mit_zustand_und_ohne_aktionen(): void
    {
        config(['registry.ident_transitions' => ['enabled' => true, 'access' => true, 'url' => 'https://ident.example/', 'token' => 'fake-token-0001', 'assign_token' => 'fake-token-0002']]);
        $binding = $this->bindIdent();
        $this->asRole();
        $this->get(self::TEACHERS)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('identHidden', false)->where('pagination.total', 2));
        $row = fn (): array => array_column($this->people(self::TEACHERS), null, 'via')['ident'];
        $this->assertSame([
            'id' => $binding->id, 'name' => 'Ivo Identperson', 'email' => 'ivo@schule.example', 'class_name' => '6b', 'school' => $binding->transitionClass->school->name, 'round' => $this->round->name,
            'via' => 'ident', 'state' => 'usable', 'href' => '/verwaltung/uebertritt-zugaenge', 'can_unlock' => false, 'can_revoke' => false,
        ], $row());
        $this->get('/verwaltung/uebertritt-zugaenge')->assertOk();

        $binding->forceFill(['user_id' => User::factory()->role('reader')->create()->id])->save();
        $this->assertSame('usable', $row()['state']);
        config(['registry.ident_transitions.access' => false]);
        $this->assertSame('unusable', $row()['state'], 'Anmeldung über Ident ausgeschaltet');
        config(['registry.ident_transitions.access' => true]);
        $binding->forceFill(['held_at' => now()])->save();
        $this->assertSame('unusable', $row()['state']);
        $binding->forceFill(['held_at' => null, 'ends_on' => now()->subDay()->toDateString()])->save();
        $this->assertSame('unusable', $row()['state']);

        // eine Bindung ist kein Link: Die Aktionen greifen nicht
        $this->post(self::TEACHERS."/{$binding->id}/widerrufen")->assertNotFound();
        $this->assertDatabaseCount('transition_assignment_bindings', 1);
    }

    public function test_nach_dem_wechsel_zu_ident_fehlt_der_widerrufene_link(): void
    {
        $binding = $this->bindIdent();
        $this->link->forceFill(['transition_class_id' => $binding->transition_class_id, 'transition_teacher_id' => $binding->transition_teacher_id])->save();
        $this->asRole();
        $this->assertCount(2, $this->people(self::TEACHERS), 'offener Link bleibt sichtbar');
        $this->link->forceFill(['revoked_at' => now()])->save();
        $this->assertSame(['ident'], array_column($this->people(self::TEACHERS), 'via'));
        // ohne das Recht verriete die Lücke den Zugang über Ident
        $this->adminWithout('transition_assignments.grant');
        $this->assertSame(['link'], array_column($this->people(self::TEACHERS), 'via'));
    }

    public function test_umlaute_in_beiden_schreibweisen(): void
    {
        $this->parentAccess('Müller');
        $this->asRole();
        foreach (['Müller', 'mueller', 'muller'] as $q) {
            $this->assertCount(1, $this->people(self::PARENTS, ['q' => $q]), $q);
        }
    }

    public function test_anzahl_abfragen_waechst_nicht_mit_den_zugaengen(): void
    {
        $this->parentAccess('Erste');
        $this->asRole();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->people(self::PARENTS);

            return count(DB::getQueryLog());
        };
        $count();
        $before = $count();
        foreach (range(1, 5) as $i) {
            $this->parentAccess("Weitere{$i}", student: TransitionStudent::factory()->create(['transition_round_id' => $this->round->id, 'transition_class_id' => $this->class->id]));
        }
        $this->assertSame($before, $count());
    }

    public function test_zugaenge_ueber_ident_fehlen_ohne_recht_auch_in_suche_und_anzahl(): void
    {
        $this->bindIdent();
        $this->adminWithout('transition_assignments.grant');
        $this->get(self::TEACHERS)->assertOk()->assertDontSee('Identperson')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('identHidden', true)->where('pagination.total', 1)->where('people.0.via', 'link'));
        $this->post(self::TEACHERS, ['q' => 'Identperson'])->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('pagination.total', 0)->has('people', 0));
    }

    public function test_jedes_register_verlangt_auch_das_recht_der_bisherigen_seite(): void
    {
        $this->adminWithout('invitations.write');
        $this->get(self::TEACHERS)->assertForbidden();
        $this->post(self::TEACHERS."/{$this->link->id}/widerrufen")->assertForbidden();
        $this->assertNull($this->link->refresh()->revoked_at);
        $this->get(self::PARENTS)->assertOk();

        $this->adminWithout('parent_access.write');
        $this->get(self::PARENTS)->assertForbidden();

        $this->adminWithout('users.manage');
        $this->get(self::TEACHERS)->assertForbidden();
        $this->get(self::PARENTS)->assertForbidden();
    }

    public function test_geschuetzte_kontaktangaben_nur_mit_dem_recht_dazu(): void
    {
        $this->parentAccess('Geschützt');
        DB::table('transition_students')->where('id', $this->student->id)->update(['contact_protected_at' => now()]);
        $this->asRole();
        $this->assertCount(1, $this->people(self::PARENTS));
        $this->adminWithout('transition_rounds.write');
        $this->get(self::PARENTS)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('pagination.total', 0)->has('people', 0));
    }

    public function test_kein_zugriff_auf_eine_andere_organisation(): void
    {
        [$link, $round] = Organization::run(self::OTHER_ORGANIZATION, function (): array {
            $round = TransitionRound::factory()->open()->create(['name' => 'Fremde Einschulung', 'school_year_start' => (int) now()->year + 1]);
            $class = TransitionClass::factory()->create(['transition_round_id' => $round->id, 'name' => '6z']);
            $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $round->id, 'family_name' => 'Fremdschule', 'given_name' => 'Frida', 'email' => 'frida@fremd.example']);
            TransitionClassTeacher::factory()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id]);
            $link = AccessLink::factory()->create(['transition_class_id' => $class->id, 'transition_teacher_id' => $teacher->id]);
            $link->forceFill(['locked_at' => now()])->save();
            $this->parentAccess('Fremdeltern', [], TransitionStudent::factory()->create(['transition_class_id' => $class->id, 'family_name' => 'Fremdkind', 'given_name' => 'Kim']));

            return [$link, $round];
        });
        $this->asRole();
        $this->assertSame([$this->link->id], array_column($this->people(self::TEACHERS), 'id'));
        $this->assertSame([], $this->people(self::PARENTS));
        $this->assertSame([], $this->people(self::TEACHERS, ['q' => 'Fremdschule']));
        $this->assertSame([], $this->people(self::TEACHERS, ['round' => $round->id]));
        $this->get(self::TEACHERS)->assertDontSee('Fremde Einschulung');
        $this->post(self::TEACHERS."/{$link->id}/entsperren")->assertNotFound();
        $this->post(self::TEACHERS."/{$link->id}/widerrufen")->assertNotFound();
        $row = DB::table('access_links')->where('id', $link->id)->sole();
        $this->assertNotNull($row->locked_at);
        $this->assertNull($row->revoked_at);
    }

    public function test_abgeschlossene_einschulung_weist_aktionen_ab(): void
    {
        $this->link->forceFill(['locked_at' => now()])->save();
        $this->round->forceFill(['status' => 'closed'])->save();
        $this->asRole();
        foreach (['widerrufen', 'entsperren'] as $action) {
            $this->post(self::TEACHERS."/{$this->link->id}/{$action}")->assertSessionHasErrors(['link' => RoundLock::MESSAGE]);
        }
        $this->link->refresh();
        $this->assertNull($this->link->revoked_at);
        $this->assertNotNull($this->link->locked_at);
        $this->assertDatabaseMissing('security_events', ['action' => 'invitation.revoked']);
        $this->assertDatabaseMissing('security_events', ['action' => 'invitation.unlocked']);
    }

    /** Nach dem Zurückspielen einer Sicherung geht nichts hinaus; ein Zugang lässt sich trotzdem schliessen. */
    public function test_widerruf_bei_nach_einer_sicherung_gesperrter_einschulung(): void
    {
        $this->round->forceFill(['restored_at' => now()])->save();
        $this->asRole();
        $this->assertSame('unusable', $this->people(self::TEACHERS)[0]['state']);
        $this->post(self::TEACHERS."/{$this->link->id}/widerrufen")->assertOk()->assertSessionHasNoErrors();
        $this->assertNotNull($this->link->refresh()->revoked_at);
    }

    public function test_ohne_protokoll_keine_liste(): void
    {
        $this->parentAccess('Elternteil');
        $this->asRole();
        config(['app.debug' => false]);   // Fehlerseite wie im Betrieb
        Schema::rename('security_events', 'security_events_weg');
        try {
            // eine Seite ohne diesen Eintrag geht weiter: Der Abbruch kommt vom Nachweis der Liste
            $this->get('/admin/benutzer')->assertOk();
            foreach ([self::TEACHERS, self::PARENTS] as $url) {
                $this->get($url)->assertServerError()->assertDontSee('Klara Lehrperson')->assertDontSee('Erika Elternteil');
                $this->post($url, ['q' => 'erika'])->assertServerError()->assertDontSee('Erika Elternteil');
            }
        } finally {
            Schema::rename('security_events_weg', 'security_events');
        }
        // Gegenprobe: mit Protokoll steht die Liste wieder da
        $this->assertCount(1, $this->people(self::PARENTS));
    }

    public function test_ohne_anmeldung_kein_zugang(): void
    {
        foreach ([self::TEACHERS, self::PARENTS] as $url) {
            $this->get($url)->assertRedirect('/anmelden');
            $this->post($url, ['q' => 'klara'])->assertRedirect('/anmelden');
        }
        foreach (['widerrufen', 'entsperren'] as $action) {
            $this->post(self::TEACHERS."/{$this->link->id}/{$action}")->assertRedirect('/anmelden');
        }
        $this->assertNull($this->link->refresh()->revoked_at);
        $this->assertDatabaseMissing('security_events', ['action' => 'accounts.directory_viewed']);
    }

    public function test_seiten_zu_fuenfzig_geordnet_nach_namen(): void
    {
        foreach (range(1, AccessRegister::PER_PAGE) as $i) {
            $teacher = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'family_name' => sprintf('Person%02d', $i), 'given_name' => 'Pia', 'email' => "pia{$i}@schule.example"]);
            AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $teacher->id]);
        }
        $this->asRole();
        $first = $this->people(self::TEACHERS);
        $this->assertCount(AccessRegister::PER_PAGE, $first);
        $this->assertSame(['Klara Lehrperson', 'Pia Person01'], array_slice(array_column($first, 'name'), 0, 2));
        $this->post(self::TEACHERS, ['page' => 2])->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pagination', ['current_page' => 2, 'last_page' => 2, 'total' => 51])->has('people', 1)->where('people.0.name', 'Pia Person50'));
        $details = json_decode((string) DB::table('security_events')->where('action', 'accounts.directory_viewed')->orderByDesc('id')->value('details'), true);
        $this->assertEquals(['register' => 'teachers', 'searched' => false, 'page' => 2, 'total' => 51, 'state' => null, 'round_id' => null], $details);
    }

    public function test_ungueltige_suche_und_schutz_des_verlaufs(): void
    {
        $this->asRole();
        foreach ([self::TEACHERS, self::PARENTS] as $url) {
            $this->post($url, ['q' => str_repeat('a', 101), 'state' => 'unbekannt', 'round' => 'keine-uuid', 'page' => 0])->assertSessionHasErrors(['q', 'state', 'round', 'page']);
            $response = $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertTrue($response->viewData('page')['encryptHistory'] ?? false);
        }
    }

    public function test_suche_und_aktionen_sind_gedrosselt(): void
    {
        $this->asRole();
        for ($i = 0; $i < 60; $i++) {
            $this->post(self::TEACHERS, ['q' => 'x'])->assertOk();
        }
        $this->post(self::TEACHERS, ['q' => 'x'])->assertTooManyRequests();

        $this->asRole();
        for ($i = 0; $i < 30; $i++) {
            $this->post(self::TEACHERS."/{$this->link->id}/entsperren")->assertOk();
        }
        $this->post(self::TEACHERS."/{$this->link->id}/entsperren")->assertTooManyRequests();
    }
}
