<?php

namespace Tests\Feature;

use App\Access\AccessFunctions;
use App\Access\AccountRights;
use App\Access\RoleModel;
use App\Models\PlacementWish;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Process\WishKind;
use App\Transition\StudentView;
use EduKSX\Core\Access\AccessAudit;
use EduKSX\Core\Access\AssignmentRefused;
use EduKSX\Core\Access\Assignments;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\Concerns\GivesHandoverConsent;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Schalter REGISTRY_ACCESS_CORE und Zugriffsprotokoll des neuen Rollenmodells (#322, Plan 322 M1, M5–M7, M9, M21). */
final class RoleModelTest extends TestCase
{
    use GivesHandoverConsent, RefreshDatabase, RoleModelFixtures;

    /** Heutige Rolle → Funktionen, die zusammen dasselbe dürfen (Plan Abschnitt 4). */
    private const FUNCTIONS = [
        'editor' => ['administration.clerk'],
        'secretariat' => ['administration.pupils'],
        'admin' => ['administration.pupils_head', 'ict.system_admin', 'org_admin'],
        'school_head' => ['pedagogy.principal'],
        'special_needs' => ['administration.special_needs'],
        'primary_office' => ['transition.administration'],
        'primary_office_admin' => ['transition.administration_head'],
    ];

    protected function tearDown(): void
    {
        AccessAudit::using(null);
        parent::tearDown();
    }

    public function test_ab_werk_und_beim_vorbereiten_gelten_die_heutigen_rollen(): void
    {
        $admin = User::factory()->role('admin')->create();
        $reader = $this->account('administration.pupils');
        $this->assertSame(RoleModel::OFF, RoleModel::stage());
        $off = AccountRights::map($admin);
        $this->assertNull(config('eduksx.access.schema'));

        foreach ([[RoleModel::PREPARE, false], [RoleModel::ON, false]] as [$stage, $switched]) {
            $this->stage($stage, $switched);
            $this->assertFalse(RoleModel::active());
            $this->assertSame(2, config('eduksx.access.schema'), 'der Core kennt das neue Manifest');
            $this->assertSame($off, AccountRights::map($admin), $stage);
            $this->assertFalse(Gate::forUser($reader)->allows('imports.write'), 'Zuweisung wirkt noch nicht');
            $this->assertTrue(Gate::forUser($admin)->allows('transition_students.export'));
        }
        $this->assertSame([], $this->entries());
        $this->assertSame('warning', RoleModel::checks()[0]['status']);
    }

    public function test_ungueltige_stellung_gilt_als_aus(): void
    {
        $this->stage('an');
        $this->assertSame(RoleModel::OFF, RoleModel::stage());
        $this->assertNull(config('eduksx.access.schema'));
        $this->assertSame('error', RoleModel::checks()[0]['status']);
    }

    public function test_eingeschaltet_gibt_nur_die_zuweisung_rechte_dieselben_wie_vorher(): void
    {
        $before = [];
        foreach (self::FUNCTIONS as $role => $functions) {
            $before[$role] = AccountRights::map((new User)->forceFill(['role' => $role]));
        }
        $this->switchOn();
        $this->assertTrue(RoleModel::active());
        $old = User::factory()->role('admin')->withTwoFactor()->create();
        $this->assertNotContains(true, AccountRights::map($old), 'die heutige Rolle gibt nichts mehr');
        foreach (self::FUNCTIONS as $role => $functions) {
            $user = $this->login($this->account(...$functions));
            $map = AccountRights::map($user);
            // roles.confirm gehört neu der Genehmigung des Core, nicht mehr der Schulleitung
            unset($before[$role]['roles.confirm'], $map['roles.confirm']);
            // Entwicklermodus (#537): neu nur mit der eigenen Rolle «developer», keine Funktion hat sie als Vorgabe
            $this->assertSame($role === 'admin', $before[$role]['system.develop'], $role);
            $this->assertFalse($map['system.develop'], $role);
            unset($before[$role]['system.develop'], $map['system.develop']);
            // Beilage ohne Konto (#1044): zwei Rechte, die es nur im neuen Modell gibt
            $this->assertSame([in_array($role, ['admin', 'school_head'], true), $role === 'secretariat'], [$map['guest_access.sensitive_entry'], $map['guest_access.issue_code']], $role);
            $this->assertFalse($before[$role]['guest_access.sensitive_entry'] || $before[$role]['guest_access.issue_code'], $role);
            unset($before[$role]['guest_access.sensitive_entry'], $before[$role]['guest_access.issue_code'], $map['guest_access.sensitive_entry'], $map['guest_access.issue_code']);
            $this->assertSame($before[$role], $map, $role);
        }
        $this->assertSame([], $this->entries(), 'Anzeige und Prüfungen zu anderen Konten stehen nie im Protokoll');
    }

    /** Auflagen 1544, 1545 (#510): «Zugang vorschlagen» und die eigene Klasse gibt es nie mit einer Zuweisung der Registry, auch nicht über das Gate. */
    public function test_rollen_nur_aus_ident_gelten_lokal_nie(): void
    {
        $this->switchOn();
        $head = $this->login($this->account('transition.administration_head'));
        $this->assertFalse(AccountRights::has($head, 'transition_proposals.write'));
        $this->assertFalse(Gate::forUser($head)->allows('transition_proposals.write'));
        $this->assertTrue(Gate::forUser($head)->allows('primary_staff.manage'));
        $staff = $this->login($this->account('administration.clerk'));
        foreach (['transition_proposals.write', 'transition_proposals.decide', 'primary_leads.invite', 'transition_assignments.grant', 'transition_classes.write_own'] as $ability) {
            $this->assertFalse(Gate::forUser($staff)->allows($ability), $ability);
        }
        $this->assertNotContains('transition.teacher', AccessFunctions::assignable());
    }

    public function test_gate_und_anzeige_stimmen_ueberein(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils', 'ict.system_admin'));
        foreach (AccountRights::map($user) as $ability => $shown) {
            if (str_ends_with($ability, '_protected')) {
                $this->assertFalse(Gate::forUser($user)->allows($ability), $ability.' nur mit Datensatz');
                $this->assertSame($shown, AccountRights::grantedFor($user, $ability, [(string) Str::uuid7()]), $ability);

                continue;
            }
            $this->assertSame($shown, Gate::forUser($user)->allows($ability), $ability);
        }
    }

    public function test_heikler_zugriff_steht_im_protokoll_gewoehnlicher_nicht(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils'));
        $student = TransitionStudent::factory()->create(['social_security_number' => '756.9217.0769.85', 'nationality_code' => 'CH', 'first_language_code' => 'de']);
        $this->assertTrue(Gate::forUser($user)->allows('transition_rounds.read'));
        $this->assertSame([], $this->entries());

        $view = StudentView::forUser($user, $student);
        $this->assertSame('756.9217.0769.85', $view['social_security_number']);
        $this->assertSame(['de', 'CH'], [$view['first_language_code'], $view['nationality_code']]);
        $entries = $this->entries();
        $this->assertSame(['access.decision.allowed', 'access.decision.allowed', 'access.decision.sensitive'], array_column($entries, 'action'));
        $this->assertSame(['student_languages.read_protected', 'student_origins.read_protected', 'transition_students.read_ahv_sensitive'], array_column($entries, 'ability'));
        $this->assertSame([[$student->id], [$student->id]], [$entries[0]['records'], $entries[1]['records']]);
        $text = (string) json_encode($entries);
        foreach (['756.9217', '7569217', $student->family_name, $user->email] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }

    /** RS7 (1419): Sprache und Herkunft auf der Kinderseite nur für die Schulverwaltung für Lernende, in beiden Modellen. */
    public function test_sprache_und_herkunft_nur_fuer_die_schulverwaltung_fuer_lernende(): void
    {
        $student = TransitionStudent::factory()->create(['nationality_code' => 'CH', 'first_language_code' => 'de']);
        $sees = fn (User $user): array => array_values(array_intersect(['first_language_code', 'nationality_code'], array_keys(StudentView::forUser($user, $student))));
        foreach (['secretariat' => 2, 'admin' => 2, 'editor' => 0, 'school_head' => 0, 'special_needs' => 0, 'reader' => 0] as $role => $count) {
            $this->assertCount($count, $sees($this->login(User::factory()->role($role)->withTwoFactor()->create())), $role);
        }
        $this->switchOn();
        foreach (['administration.pupils' => 2, 'administration.pupils_head' => 2, 'administration.clerk' => 0, 'pedagogy.principal' => 0, 'pedagogy.special_needs_teacher' => 0] as $function => $count) {
            $this->assertCount($count, $sees($this->login($this->account($function))), $function);
        }
    }

    public function test_ohne_angaben_kein_eintrag(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils'));
        $student = TransitionStudent::factory()->create(['social_security_number' => null, 'nationality_code' => null, 'first_language_code' => null]);
        $view = StudentView::forUser($user, $student);
        $this->assertArrayNotHasKey('social_security_number', $view);
        $this->assertSame([null, null], [$view['first_language_code'], $view['nationality_code']]);
        $this->assertSame([], $this->entries());
    }

    public function test_seite_eines_kindes_protokolliert_ausgaben_und_keine_ablehnung(): void
    {
        $this->switchOn();
        $student = TransitionStudent::factory()->create(['nationality_code' => 'CH']);
        $this->login($this->account('administration.clerk'));   // ohne Recht auf die Herkunft: keine Ausgabe, keine Ablehnung
        $this->get('/verwaltung/kinder/'.$student->id)->assertOk()->assertInertia(fn ($page) => $page->missing('student.nationality_code'));
        $this->assertSame([], $this->entries());
        $this->login($this->account('administration.pupils'));
        $this->get('/verwaltung/kinder/'.$student->id)->assertOk();
        $origins = array_values(array_filter($this->entries(), fn (array $entry): bool => $entry['ability'] === 'student_origins.read_protected'));
        $this->assertSame(['access.decision.allowed'], array_column($origins, 'action'), (string) json_encode($this->entries()));
        $this->assertNotContains('access.decision.denied', array_column($this->entries(), 'action'));
    }

    /** Auflage 1354: Eine Seite schreibt je Recht höchstens einen Eintrag und nie eine Ablehnung; die Startseite keinen. */
    public function test_seiten_schreiben_nur_echte_zugriffe(): void
    {
        $this->switchOn();
        $student = TransitionStudent::factory()->create();
        $round = '/verwaltung/einschulungen/'.$student->transition_round_id;
        $pages = ['/admin', '/verwaltung/statistik', '/verwaltung/einschulungen', $round, $round.'/klassen', '/verwaltung/klassen/'.$student->transition_class_id,
            '/verwaltung/kinder/'.$student->id, $round.'/zuteilungswuensche', $round.'/pruefstand', $round.'/pruefliste', $round.'/ze2', '/verwaltung/zuteilung', $round.'/klasseneinteilung', $round.'/klasseneinteilung/uebersicht', '/verwaltung/schullaufbahn', $round.'/ablauf', '/verwaltung/zuteilung/dokumenteneingang'];
        $opened = [];
        foreach (['administration.clerk', 'administration.pupils', 'administration.pupils_head', 'pedagogy.principal', 'administration.special_needs', 'ict.system_admin', 'org_admin'] as $function) {
            $this->login($this->account($function));
            foreach ($pages as $page) {
                DB::table('security_events')->delete();
                if ($this->get($page)->status() !== 200) {
                    continue;   // Seite nicht für diese Funktion; das Gate der Route darf die Ablehnung festhalten
                }
                $opened[$page] = true;
                $entries = $this->entries();
                $this->assertNotContains('access.decision.denied', array_column($entries, 'action'), $function.' '.$page.' '.json_encode($entries));
                $rights = array_map(fn (array $entry): string => $entry['action'].' '.$entry['ability'], $entries);
                $this->assertSame(array_values(array_unique($rights)), $rights, $function.' '.$page);
            }
        }
        $this->assertSame([], array_diff($pages, array_keys($opened)), 'jede Seite wurde mindestens einmal geöffnet');
    }

    public function test_ohne_protokoll_kein_heikler_zugriff(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils'));
        AccessAudit::using(function (): void {
            throw new \RuntimeException('nicht schreibbar');
        });
        $this->assertTrue(Gate::forUser($user)->allows('transition_rounds.read'));
        $this->assertFalse(Gate::forUser($user)->allows('transition_students.read_ahv_sensitive'));
        $this->assertFalse(AccountRights::grantedFor($user, 'transition_students.read_protected', [(string) Str::uuid7()]));
    }

    /** Schon dass eine Rückseite nötig ist, bleibt ohne Protokoll verborgen (Auflage 632). */
    public function test_ohne_protokoll_kein_hinweis_auf_die_rueckseite(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.special_needs'));
        $student = TransitionStudent::factory()->create();
        (new TransitionForm)->forceFill(['transition_student_id' => $student->id, 'special_needs_required' => true])->save();
        $this->assertArrayNotHasKey('special_needs', StudentView::forUser($user, $student), 'ohne Einwilligung (#1081)');
        $this->giveHandoverConsent($student);
        $this->assertArrayHasKey('special_needs', StudentView::forUser($user, $student));
        AccessAudit::using(function (): void {
            throw new \RuntimeException('nicht schreibbar');
        });
        $this->assertArrayNotHasKey('special_needs', StudentView::forUser($user, $student));
    }

    public function test_unlesbarer_vermerk_gibt_niemandem_rechte(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils', 'org_admin'));
        $admin = User::factory()->role('admin')->withTwoFactor()->create();
        app()->forgetScopedInstances();
        DB::listen(function (QueryExecuted $query): void {
            if (in_array(RoleModel::SINCE, $query->bindings, true)) {
                throw new \RuntimeException('Tabelle nicht lesbar');
            }
        });
        $this->assertNotContains(true, AccountRights::map($user));
        $this->assertNotContains(true, AccountRights::map($admin));
        $this->assertFalse(Gate::forUser($user)->allows('transition_rounds.read'));
        $this->assertFalse(Gate::forUser($admin)->allows('transition_rounds.read'));
    }

    /** Ein gezielter Zugriff ohne Recht ist eine Ablehnung und steht im Protokoll. */
    public function test_gezielter_zugriff_ohne_recht_wird_protokolliert(): void
    {
        $this->switchOn();
        $student = TransitionStudent::factory()->create();
        $wish = new PlacementWish;
        $wish->forceFill(['transition_student_id' => $student->id, 'kind' => WishKind::NotWithStudent->value, 'source' => PlacementWish::SOURCE_SCHOOL,
            'target_student_id' => TransitionStudent::factory()->create(['transition_class_id' => $student->transition_class_id])->id])->save();
        $this->login($this->account('administration.pupils'));
        $this->delete('/verwaltung/wuensche/'.$wish->id)->assertNotFound();
        $denied = array_filter($this->entries(), fn (array $entry): bool => $entry['action'] === 'access.decision.denied');
        $this->assertSame(['placement_decisions.read_sensitive'], array_column($denied, 'ability'));
    }

    public function test_gesperrt_oder_entzogen_wirkt_sofort(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils'));
        $this->assertTrue(Gate::forUser($user)->allows('imports.write'));
        DB::table('access_assignments')->where('subject', $user->id)->update(['state' => Assignments::SUSPENDED]);
        $this->assertFalse(Gate::forUser($user)->allows('imports.write'));
        DB::table('access_assignments')->where('subject', $user->id)->update(['state' => Assignments::ACTIVE]);
        $this->assertTrue(Gate::forUser($user)->allows('imports.write'));
        $user->forceFill(['disabled_at' => now()]);
        $this->assertFalse(Gate::forUser($user)->allows('imports.write'));
        $this->assertNotContains(true, AccountRights::map($user));
    }

    public function test_testperson_ohne_testmodus_und_fremde_schule_ohne_rechte(): void
    {
        $this->switchOn();
        $persona = $this->account('administration.pupils');
        $persona->forceFill(['is_test_persona' => true]);
        $this->assertNotContains(true, AccountRights::map($persona));
        $foreign = $this->account('administration.pupils');
        $foreign->forceFill(['organization_id' => (string) Str::uuid7()]);
        $this->assertNotContains(true, AccountRights::map($foreign));
    }

    public function test_technik_und_rechteverwaltung_sehen_keine_lernenden(): void
    {
        $this->switchOn();
        $student = TransitionStudent::factory()->create();
        foreach (['ict.system_admin', 'org_admin'] as $function) {
            $this->login($this->account($function));
            $this->get('/admin')->assertOk();
            foreach (['/verwaltung/kinder/'.$student->id, '/verwaltung/einschulungen', '/verwaltung/einschulungen/'.$student->transition_round_id] as $url) {
                $this->get($url)->assertForbidden();
            }
        }
    }

    public function test_mehr_als_hundert_datensaetze_in_mehreren_eintraegen(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils_head'));
        $ids = array_map(fn (): string => (string) Str::uuid7(), range(1, 150));
        $this->assertTrue(AccountRights::grantedFor($user, 'student_origins.export_protected', $ids));
        $entries = $this->entries();
        $this->assertSame(['access.decision.exported', 'access.decision.exported'], array_column($entries, 'action'));
        $this->assertSame([100, 50], array_map(fn (array $e): int => count($e['records']), $entries));
        $this->assertFalse(AccountRights::grantedFor($user, 'student_origins.export_protected', []));
    }

    public function test_produktion_ohne_bestaetigung_startet_nicht(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils'));
        $this->assertSame(['Die Funktionsadresse der Schulleitung fehlt (Administration › Einstellungen).'], RoleModel::blockers());
        config(['registry.accounts.school_head_email' => 'schulleitung@schule.example']);
        $this->assertSame([], RoleModel::blockers());
        app()->detectEnvironment(fn (): string => 'production');
        $this->assertSame(['In Produktion fehlt EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION=true.', 'Auflagen vor der Freigabe der Rechte sind offen (1424, 1440).'], RoleModel::blockers());
        $this->assertFalse(Gate::forUser($user)->allows('transition_rounds.read'));
        $this->assertContains('error', array_column(RoleModel::checks(), 'status'));
    }

    public function test_letzter_organisations_admin_laesst_sich_nicht_entziehen(): void
    {
        $this->switchOn();
        $admin = $this->account('org_admin');
        $other = $this->account('org_admin');
        $ids = DB::table('access_assignments')->pluck('id', 'subject');
        Assignments::revoke($ids[$other->id], $admin->id);
        $this->expectException(AssignmentRefused::class);
        Assignments::revoke($ids[$admin->id], $admin->id);
    }

    /** Aufwand: Eine Seite rechnet Rechte höchstens einmal je Konto voll durch. */
    public function test_anzeige_braucht_wenige_abfragen(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils'));
        DB::enableQueryLog();
        AccountRights::map($user);
        // ohne eingetragenes Ident liest der Core den Sperrstand etwas aufwendiger (Core PR 483 spart davon)
        $this->assertLessThan(55, count(DB::getQueryLog()), implode("\n", array_slice(array_column(DB::getQueryLog(), 'query'), 0, 30)));
    }
}
