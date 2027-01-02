<?php

namespace Tests\Feature;

use App\Access\Ident\IdentAbsence;
use App\Access\Ident\IdentAccounts;
use App\Access\Ident\IdentRoles;
use App\Access\RoleModel;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionClass;
use App\Models\TransitionGuardian;
use App\Models\TransitionScopeClass;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Access\TeacherAccounts;
use App\Transition\Access\TransitionSession;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\TransitionFormService;
use App\Transition\TransitionScopes;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Access\ProcessingRestricted;
use EduKSX\Core\Access\ProcessingRestrictionLifted;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Testing\ReleasedState;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IdentTransitionFake;
use Tests\Concerns\RoleModelFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;
use Tests\WithIdent;

/** Konto und Anmeldung der abgebenden Klassenlehrperson über EduKSX-Ident (#510 Paket 6g). */
final class TransitionTeacherAccountTest extends TestCase
{
    use IdentTransitionFake, RefreshDatabase, RoleModelFixtures, TransitionFixtures, WithIdent {
        WithIdent::setUp as private setUpIdent;
        WithIdent::setUp insteadof IdentTransitionFake;
    }

    private const EMAIL = 'klara.lehrperson@gemeinde.example';

    private const HOME = '/uebertritt/uebersicht';

    private int $security = 0;

    protected function setUp(): void
    {
        $this->setUpIdent();
        $this->fakeTransitions();
        $this->switchOn();
        config([IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001']]);
        app(Settings::class)->set([RegistrySettings::PRIVACY_URL => 'https://schule.example/datenschutz']);
        IdentRoles::apply();
        $this->ident->organization = Organization::id();
        $this->ident->mfa = true;
        $this->ident->extraClaims = ['email' => self::EMAIL, 'email_verified' => true, 'name' => 'Klara Lehrperson'];
        IdentTransitions::lead(Organization::id(), null, count(IdentTransitions::withoutIdent(Organization::id())));
        $this->fresh();
    }

    /** Frischer Sperrstand aus Ident */
    private function fresh(): void
    {
        $this->assertTrue(AccessState::applyState(['organization_id' => Organization::id(), 'module' => 'registry', 'security_version' => ++$this->security,
            'configuration_version' => $this->ident->version, 'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'complete' => true, 'released' => ReleasedState::of(), 'entries' => []]));
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array<string, mixed> Eintrag im Token zu dieser Bindung
     */
    private function entry(TransitionAssignmentBinding $binding, array $change = []): array
    {
        return $change + ['role' => 'transition_teacher', 'scopes' => ['organization' => Organization::id(), 'transition' => $this->scope()->reference,
            'transition_class' => TransitionScopeClass::query()->findOrFail($binding->transition_scope_class_id)->reference],
            'inherited' => false, 'assignment' => $binding->assignment_id, 'source_role' => 'transition.teacher', 'valid_until' => '2027-06-30T22:00:00Z'];
    }

    /** @param list<array<string, mixed>> $entries */
    private function token(array $entries): void
    {
        $this->ident->authTime = null;
        $this->ident->roles = ['registry' => $entries];
    }

    /** Erste Anmeldung mit Hinweisseite, bis zum Startziel */
    private function firstLogin(TransitionAssignmentBinding $binding): User
    {
        $this->token([$this->entry($binding)]);
        $this->viaIdent()->assertRedirect(route('eduksx.federation.account'));
        $this->assertSame(0, User::query()->where('email', self::EMAIL)->count());
        $this->confirmNotice();

        return User::query()->where('email', self::EMAIL)->sole();
    }

    private function confirmNotice(): TestResponse
    {
        $response = $this->post(route('eduksx.federation.account.confirm'));
        $response->assertRedirectContains('fake');

        return $this->get($this->ident->authorize((string) $response->headers->get('Location')));
    }

    private function signOut(): void
    {
        Auth::guard('web')->logout();
        $this->flushSession();
        Auth::forgetGuards();
    }

    private function secondBinding(): TransitionAssignmentBinding
    {
        $class = TransitionClass::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id, 'name' => 'Zz 6b']);
        $class->teachers()->attach($this->teacher->id, ['organization_id' => Organization::id(), 'id' => (string) Str::uuid7()]);
        TransitionScopes::sync($this->round->id);
        $binding = new TransitionAssignmentBinding;
        $binding->forceFill(['transition_scope_class_id' => TransitionScopeClass::query()->where('transition_class_id', $class->id)->sole()->id, 'transition_class_id' => $class->id,
            'transition_teacher_id' => $this->teacher->id, 'assignment_id' => (string) Str::uuid(), 'ends_on' => '2027-06-30'])->save();

        return $binding;
    }

    public function test_erste_anmeldung_bis_zur_eigenen_klasse(): void
    {
        $binding = $this->binding();
        $user = $this->firstLogin($binding);
        $this->assertSame([User::TRANSITION_TEACHER, true, null], [$user->role, $user->isIdentOnly(), $binding->refresh()->user_id]);
        $this->get(route('login.target'))->assertRedirect(route('uebertritt.class'));
        $this->assertSame($user->id, $binding->refresh()->user_id);
        $this->get(self::HOME)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('uebertritt/uebersicht')
            ->where('teacher.account', true)->where('teacher.classes.0.id', $this->class->id)->has('teacher.classes', 1)->where('auth.user.name', 'Klara Lehrperson'));
        $log = DB::table('security_events')->where('action', 'transition_access.teacher_linked')->sole();
        $this->assertStringNotContainsString('Lehrperson', (string) json_encode($log));

        // zweite Anmeldung: Ident hat die Kennung der Zuweisung ausgetauscht, Konto und Klasse genügen
        $this->signOut();
        $this->token([$this->entry($binding, ['assignment' => (string) Str::uuid7()])]);
        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->get(route('login.target'))->assertRedirect(route('uebertritt.class'));
        $this->get(self::HOME)->assertOk();
        $this->assertSame(1, User::query()->where('role', User::TRANSITION_TEACHER)->count());
    }

    public function test_handelnde_person_ist_das_konto(): void
    {
        $user = $this->firstLogin($this->binding());
        $student = $this->student;
        $this->get(self::HOME)->assertOk();
        $this->put('/uebertritt/zuteilung/'.$student->id, ['division' => 'A', 'lock_version' => 0]);
        $this->get('/uebertritt/kinder/'.$student->id)->assertOk();
        $this->assertTrue(DB::table('security_events')->where('actor_id', $user->id)->where('action', 'like', 'placement_decisions.%')->exists());
        $this->assertFalse(DB::table('security_events')->where('actor_type', 'access_link')->exists());
    }

    /** @return array<string, array{\Closure(self, TransitionAssignmentBinding): (array<string, mixed>|null)}> */
    public static function withoutAccount(): array
    {
        return [
            'keine Bindung wartet' => [function (self $t, TransitionAssignmentBinding $b): null {
                $b->forceFill(['user_id' => User::factory()->create()->id])->save();

                return null;
            }],
            'Bindung nach dem Zurückspielen gesperrt' => [function (self $t, TransitionAssignmentBinding $b): null {
                $b->forceFill(['held_at' => now()])->save();

                return null;
            }],
            'ausgeschaltet' => [function (): null {
                config(['registry.ident_transitions.access' => false]);

                return null;
            }],
            'ohne Datenschutzhinweis' => [function (): null {
                app(Settings::class)->set([RegistrySettings::PRIVACY_URL => null]);

                return null;
            }],
            'andere Rolle dazu' => [fn (): array => ['role' => 'reader', 'scopes' => ['organization' => Organization::id()], 'inherited' => false, 'assignment' => (string) Str::uuid7(), 'source_role' => 'administration.pupils']],
        ];
    }

    /** @param \Closure(self, TransitionAssignmentBinding): (array<string, mixed>|null) $prepare */
    #[DataProvider('withoutAccount')]
    public function test_ohne_wartende_bindung_kein_konto(\Closure $prepare): void
    {
        $binding = $this->binding();
        $before = User::query()->count();
        $extra = $prepare($this, $binding);
        $this->token(array_values(array_filter([$this->entry($binding), $extra])));
        $this->viaIdent()->assertRedirect(route('eduksx.federation.link'));
        $this->assertSame(0, User::query()->where('role', User::TRANSITION_TEACHER)->count());
        $this->assertLessThanOrEqual($before + 1, User::query()->count());
    }

    /** @return array<string, array{\Closure(self): array<string, mixed>}> */
    public static function foreignTokens(): array
    {
        return [
            'andere Zuweisung' => [fn (): array => ['assignment' => (string) Str::uuid7()]],
            'andere Klasse' => [fn (self $t): array => ['scopes' => ['organization' => Organization::id(), 'transition' => $t->scope()->reference, 'transition_class' => (string) Str::uuid()]]],
            'anderer Übertritt' => [fn (self $t): array => ['scopes' => ['organization' => Organization::id(), 'transition' => (string) Str::uuid(),
                'transition_class' => TransitionScopeClass::query()->where('transition_class_id', $t->class->id)->sole()->reference]]],
            'ohne Klasse' => [fn (self $t): array => ['scopes' => ['organization' => Organization::id(), 'transition' => $t->scope()->reference]]],
            'über das Ende hinaus' => [fn (): array => ['valid_until' => '2027-12-31T23:00:00Z']],
        ];
    }

    /** @param \Closure(self): array<string, mixed> $change */
    #[DataProvider('foreignTokens')]
    public function test_unpassendes_token_hinterlaesst_nichts(\Closure $change): void
    {
        $binding = $this->binding();
        $this->token([$this->entry($binding, $change($this))]);
        $this->viaIdent()->assertRedirect(route('eduksx.federation.account'));
        $this->confirmNotice();
        $this->get(route('login.target'))->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertGuest();
        $this->assertSame([0, null], [User::query()->where('email', self::EMAIL)->count(), $binding->refresh()->user_id]);
        $this->assertDatabaseCount('identity_links', 0);
    }

    /** @return array<string, array{\Closure(self, TransitionAssignmentBinding): void}> */
    public static function endings(): array
    {
        return [
            'beendet' => [fn (self $t, TransitionAssignmentBinding $b) => $b->delete()],
            'gesperrt' => [fn (self $t, TransitionAssignmentBinding $b) => $b->forceFill(['held_at' => now()])->save()],
            'abgelaufen' => [fn (self $t, TransitionAssignmentBinding $b) => $b->forceFill(['ends_on' => '2027-01-31'])->save()],
            'Einschulung abgeschlossen' => [fn (self $t) => $t->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save()],
            'ausgeschaltet' => [fn () => config(['registry.ident_transitions.access' => false])],
        ];
    }

    /** @param \Closure(self, TransitionAssignmentBinding): mixed $end */
    #[DataProvider('endings')]
    public function test_zugang_endet_mit_der_naechsten_anfrage(\Closure $end): void
    {
        $binding = $this->binding();
        $this->firstLogin($binding);
        $this->get(self::HOME)->assertOk();
        $end($this, $binding->refresh());
        $this->get(self::HOME)->assertRedirect(route('ident.required'));
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertRedirect(route('ident.required'));
        $this->get(route('ident.required'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('reason', 'transition')->where('teacher', true));
        // die Auskunft bleibt offen
        $this->get('/uebertritt/meine-angaben')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('has_class', false)->where('sections.0.entries.0.1.value', self::EMAIL));
    }

    /** Fenster vor «Weiter» geschlossen oder abgemeldet: Das Konto hatte nie einen Zugang und bleibt nicht liegen (Auflage 2135). */
    public function test_konto_das_nie_einen_zugang_hatte_bleibt_nicht(): void
    {
        $binding = $this->binding();
        $this->token([$this->entry($binding, ['assignment' => (string) Str::uuid()])]);
        $this->viaIdent();
        $this->confirmNotice();
        $this->signOut();
        $this->assertSame(1, User::query()->where('email', self::EMAIL)->count());
        // zweite Anmeldung mit demselben Token
        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->get(route('login.target'))->assertRedirect(route('login'));
        $this->assertSame(0, User::query()->where('email', self::EMAIL)->count());

        // nie wieder angemeldet: der tägliche Lauf am Folgetag
        $this->viaIdent();
        $this->confirmNotice();
        $this->signOut();
        $this->assertSame(0, TeacherAccounts::prune());
        $this->travel(25)->hours();
        $this->assertSame(1, TeacherAccounts::prune());
        $this->assertDatabaseCount('identity_links', 0);
    }

    public function test_sperre_in_ident_endet_mit_der_anmeldung(): void
    {
        $binding = $this->binding();
        $user = $this->firstLogin($binding);
        $this->get(self::HOME)->assertOk();
        app(IdentAccounts::class)->lock($user->id);
        $this->signOut();
        $this->assertFalse($user->refresh()->isActive());
        $this->viaIdent()->assertRedirect(route('login.target'));
        $this->get(self::HOME)->assertOk();
        $this->assertTrue($user->refresh()->isActive());
    }

    public function test_link_und_konto_in_derselben_sitzung(): void
    {
        $this->firstLogin($this->binding());
        $this->get(self::HOME)->assertOk();
        // in derselben Sitzung steht auch ein Link: Abmelden auf seinen Seiten beendet beides
        session([TransitionSession::KEY => ['link' => (string) Str::uuid7()]]);
        $this->post('/uebertritt/abmelden')->assertRedirect('/uebertritt')->assertSessionMissing(TransitionSession::KEY);
        $this->assertGuest();
        $this->get(self::HOME)->assertRedirect('/uebertritt');
    }

    /** Nie umleiten: Sonst bliebe das Token eines Links in der Adresse. */
    public function test_startseite_des_links_wird_immer_ausgeliefert(): void
    {
        $this->firstLogin($this->binding());
        $this->get(self::HOME)->assertOk();
        $this->travel(31)->minutes();
        $this->get('/uebertritt')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('uebertritt/start'));
        $this->assertGuest();
    }

    /** Checkliste und Summen verraten nicht, dass die Rückseite fehlt (Auflage 2138). */
    public function test_checkliste_haengt_nicht_an_der_rueckseite(): void
    {
        $this->round->forceFill(['special_needs_page' => true])->save();
        $forms = app(TransitionFormService::class);
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1]);
        $this->student->forceFill(['personal_data_reviewed_at' => now()])->save();
        $forms->form($this->student)->forceFill(['special_needs_required' => true])->save();
        $forms->decision($this->student, 1)->forceFill(['division' => 'A', 'conversation_held_on' => '2027-01-20', 'parent_consent' => 'agreed'])->save();
        $student = TransitionStudent::query()->with(['form', 'round', 'placementDecisions', 'signatureRequests', 'onsiteSignatures', 'guardians'])->findOrFail($this->student->id);
        $this->assertSame(['special_needs'], array_keys($forms->missing($student)));
        $this->assertFalse(TeacherChecklist::of($student, $forms)['form']);
        $this->firstLogin($this->binding());
        $this->get(self::HOME)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('figures.checklist.form', 1)
            ->where('students', fn ($rows): bool => collect($rows)->firstWhere('id', $student->id)['checklist']['form'] === true));
        $this->get('/uebertritt/statistik')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('progress.checklist.1.done', 1));
    }

    public function test_nur_die_seiten_der_eigenen_klasse(): void
    {
        $this->firstLogin($this->binding());
        $foreign = $this->secondBinding()->transitionClass;
        $child = TransitionStudent::query()->create(['transition_round_id' => $this->round->id, 'transition_class_id' => $foreign->id, 'family_name' => 'Muster', 'given_name' => 'Fremd', 'born_on' => '2014-05-05']);
        $this->get(self::HOME)->assertOk();
        $this->get('/uebertritt/kinder/'.$child->id)->assertNotFound();
        foreach (['/verwaltung/einschulungen', '/admin/benutzer', '/primar', '/konto/ident', '/konto/rechte', '/sitemap'] as $url) {
            $this->get($url)->assertRedirect(route('uebertritt.class'));
        }
        $this->postJson('/verwaltung/einschulungen')->assertForbidden();
        $this->post('/uebertritt/klasse/wechseln', ['class_id' => $foreign->id])->assertNotFound();
    }

    public function test_mehrere_klassen(): void
    {
        $first = $this->binding();
        $second = $this->secondBinding();
        $this->token([$this->entry($first), $this->entry($second)]);
        $this->viaIdent();
        $this->confirmNotice();
        $this->get(self::HOME)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('teacher.classes', 2)->where('teacher.classes.0.current', true)->where('class.name', $this->class->name));
        $this->post('/uebertritt/klasse/wechseln', ['class_id' => $second->transition_class_id])->assertRedirect(route('uebertritt.class'));
        $this->get(self::HOME)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('class.name', 'Zz 6b'));
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertNotFound();
        // endet diese Klasse, bleibt die andere
        $second->refresh()->delete();
        $this->get(self::HOME)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('class.name', $this->class->name)->has('teacher.classes', 1));
    }

    /** Auflage 1540: weder Wert noch Stand, Zähler oder PDF. */
    public function test_ohne_rueckseite_und_ahv_nummer(): void
    {
        $this->round->forceFill(['special_needs_page' => true])->save();
        $this->firstLogin($this->binding());
        $student = $this->student;
        app(TransitionFormService::class)->form($student)->forceFill(['special_needs_required' => true, 'special_needs_completed_at' => now()])->save();
        // auch im Menü kein Stand der Beilage (Auflage 2315)
        $this->get('/uebertritt/kinder/'.$student->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('progress.sonderpaedagogik', false)->where('special_needs_page', false));
        DB::table('transition_forms')->where('transition_student_id', $student->id)->update(['special_needs_completed_at' => null]);
        $this->get(self::HOME)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('students', fn ($rows): bool => collect($rows)->every(fn ($row): bool => ! $row['ssn_missing'] && ! $row['ssn_editable'])));
        // Blätter der Klasse (#723): kein Hinweis auf die Rückseite
        $this->get('/uebertritt/unterschriften')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('special_needs_page', false));
        $url = '/uebertritt/kinder/'.$student->id;
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('social_security_number', null)->where('protected_elsewhere', 'all')
            ->where('special_needs_page', false)->where('special_needs_required', false)->where('special_needs_has_data', false)->where('student.special_needs_completed', false)
            ->missing('missing.special_needs')->where('signature.documents', fn ($documents): bool => ! collect($documents)->contains('kind', 'special_needs')));
        $this->put($url.'/ahv-nummer', ['social_security_number' => '756.1234.5678.97'])->assertNotFound();
        foreach (['/rueckseite', '/rueckseite.pdf', '/unterschrift-vor-ort/code'] as $path) {
            $this->get($url.$path)->assertNotFound();
        }
        $this->put($url.'/rueckseite', ['lock_version' => 0])->assertNotFound();
        $this->put($url, ['special_needs_required' => false])->assertSessionHasErrors('special_needs_required');
        // die offene Beilage steht auch nicht mittelbar in der Meldung (#1044)
        $this->post($url.'/abschliessen', ['lock_version' => TransitionFormService::version($student->refresh())])->assertSessionDoesntHaveErrors(['form', 'special_needs']);

        // mit einem Link bleibt alles wie bisher; er geht erst nach dem Ende des Zugangs über Ident
        $this->signOut();
        TransitionAssignmentBinding::query()->sole()->delete();
        $this->signInTeacher();
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('protected_elsewhere', null)->where('special_needs_required', true)->has('social_security_number.recorded'));
    }

    public function test_kein_kalenderabo_ohne_link(): void
    {
        $this->firstLogin($this->binding());
        $this->get('/uebertritt/terminplan')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('subscription.offered', false)->where('subscription.created_at', null));
        $this->post('/uebertritt/terminplan/abo')->assertNotFound();
        $this->delete('/uebertritt/terminplan/abo')->assertNotFound();
    }

    public function test_dauer_der_sitzung_wie_mit_einem_link(): void
    {
        $user = $this->firstLogin($this->binding());
        $this->get(self::HOME)->assertOk();
        $this->travel(29)->minutes();
        $this->fresh();
        $this->get(self::HOME)->assertOk();
        $this->travel(31)->minutes();
        $this->get(self::HOME)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(DB::table('security_events')->where('action', 'like', '%session.expired')->where('actor_id', $user->id)->exists());
    }

    public function test_in_keiner_liste_und_keiner_auswahl(): void
    {
        $user = $this->firstLogin($this->binding());
        $this->assertFalse($user->isInUse());
        $this->assertFalse(User::query()->inUse()->whereKey($user->id)->exists());
        $this->assertFalse(User::query()->personal()->whereKey($user->id)->exists());
        $this->assertNull((new User)->resolveRouteBinding($user->id));
        $this->assertNotContains(User::TRANSITION_TEACHER, User::ROLES);
        $this->assertSame([], $user->roleNames());
        // der Bestandsabgleich sperrt das Konto nicht: Über das Ende entscheiden Bindung und tägliche Löschung
        $this->assertFalse(IdentAbsence::counts($user));
        $this->assertSame([], app(IdentAccounts::class)->memberships([$user->id]));
    }

    public function test_konto_ohne_zugang_wird_geloescht(): void
    {
        $binding = $this->binding();
        $user = $this->firstLogin($binding);
        $this->get(self::HOME)->assertOk();
        $this->travel(40)->days();
        $this->assertSame(0, TeacherAccounts::prune());   // Zugang besteht noch
        $binding->refresh()->delete();
        User::query()->whereKey($user->id)->toBase()->update(['last_login_on' => today()->subDays(TeacherAccounts::DAYS)->toDateString()]);
        $this->assertSame(0, TeacherAccounts::prune());
        User::query()->whereKey($user->id)->toBase()->update(['last_login_on' => today()->subDays(TeacherAccounts::DAYS + 1)->toDateString()]);
        $this->artisan('registry:uebertritte-aufraeumen')->assertSuccessful();
        $this->assertNull(User::query()->find($user->id));
        $this->assertDatabaseCount('identity_links', 0);
    }

    public function test_loeschung_in_ident_loescht_das_konto(): void
    {
        $user = $this->firstLogin($this->binding());
        $this->get(self::HOME)->assertOk();
        app(IdentAccounts::class)->delete($user->id);
        $this->assertNull(User::query()->find($user->id));
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
    }

    /** #506, Auflage 2147: Die Löschung wartet, der Zugang endet sofort. */
    public function test_loeschung_in_ident_sperrt_ein_eingeschraenktes_konto(): void
    {
        $user = $this->firstLogin($this->binding());
        $this->get(self::HOME)->assertOk();
        $restriction = (string) Str::uuid7();
        event(new ProcessingRestricted(Organization::id(), $restriction, 'users', $user->id));
        app(IdentAccounts::class)->delete($user->id);
        $this->assertNotNull($user->fresh()?->disabled_at);
        $this->assertDatabaseCount('transition_assignment_bindings', 0);
        $this->assertSame(1, DB::table('security_events')->where('action', 'account.disabled')->count());

        event(new ProcessingRestrictionLifted(Organization::id(), $restriction, 'users', $user->id));
        $this->travel(TeacherAccounts::DAYS - 1)->days();
        $this->assertSame(0, TeacherAccounts::prune());
        $this->travel(2)->days();
        $this->assertSame(1, TeacherAccounts::prune());
        $this->assertNull(User::query()->find($user->id));
    }

    /** Ein Konto der Schule erhält aus einer solchen Rolle nie einen Zugang. */
    public function test_konto_der_schule_bleibt_aussen_vor(): void
    {
        $binding = $this->binding();
        $user = $this->account();
        $this->linkIdent($user);
        $this->token([$this->entry($binding)]);
        $this->viaIdent();
        $this->get(self::HOME)->assertRedirect('/uebertritt');
        $this->assertSame([null, []], [$binding->refresh()->user_id, RoleModel::ownEntries($user, User::TRANSITION_TEACHER)]);
    }

    public function test_migration_hin_und_zurueck(): void
    {
        $path = 'database/migrations/2026_12_28_090300_add_transition_teacher_role.php';
        $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
        $this->artisan('migrate', ['--path' => $path])->assertSuccessful();
        // nur ohne eigenes Passwort
        $this->expectException(QueryException::class);
        User::factory()->create()->forceFill(['role' => User::TRANSITION_TEACHER])->saveQuietly();
    }
}
