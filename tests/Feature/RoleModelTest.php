<?php

namespace Tests\Feature;

use App\Access\AccountRights;
use App\Access\RoleModel;
use App\Auth\TwoFactor;
use App\Models\PlacementWish;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Process\WishKind;
use App\Transition\StudentView;
use EduKSX\Core\Access\AccessAudit;
use EduKSX\Core\Access\AssignmentRefused;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\ManifestReleases;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Schalter REGISTRY_ACCESS_CORE und Zugriffsprotokoll des neuen Rollenmodells (#322, Plan 322 M1, M5–M7, M9, M21). */
final class RoleModelTest extends TestCase
{
    use RefreshDatabase;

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

    private function stage(string $stage, bool $switched = false): void
    {
        config(['registry.access_core' => $stage]);
        if ($switched) {
            DB::table('settings')->insert(['key' => RoleModel::SINCE, 'value' => json_encode(now()->toIso8601String()), 'updated_at' => now()]);
        }
        RoleModel::apply();
        RoleModel::register();
    }

    private function switchOn(): void
    {
        $this->stage(RoleModel::ON, true);
        ManifestReleases::baseline(Organization::id());
    }

    private function assign(User $user, string ...$functions): void
    {
        foreach ($functions as $function) {
            DB::table('access_assignments')->insert([
                'id' => (string) Str::uuid7(), 'organization_id' => Organization::id(), 'actor' => 'person', 'subject' => $user->id, 'function_role' => $function,
                'module_roles' => null, 'requested_by_id' => 'system', 'scopes' => json_encode(['organization' => Organization::id()]), 'state' => Assignments::ACTIVE,
                'valid_from' => now()->subDay(), 'valid_until' => now()->addYear(), 'created_at' => now(), 'updated_at' => now(), 'created_by_id' => 'system', 'updated_by_id' => 'system',
            ]);
        }
    }

    /** Konto ohne heutige Rechte (reader), dessen Rechte nur aus den Funktionen kommen. */
    private function account(string ...$functions): User
    {
        $user = User::factory()->role('reader')->withTwoFactor()->create();
        $this->assign($user, ...$functions);

        return $user;
    }

    private function login(User $user): User
    {
        $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        session([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);

        return $user;
    }

    /** @return list<array<string, mixed>> Einträge des Zugriffsprotokolls: Aktion und Angaben */
    private function entries(): array
    {
        return DB::table('security_events')->where('action', 'like', 'access.decision.%')->orderBy('id')->get()
            ->map(fn (object $row): array => ['action' => $row->action, ...(array) json_decode((string) $row->details, true)])->all();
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
            $this->assertSame($before[$role], $map, $role);
        }
        $this->assertSame([], $this->entries(), 'Anzeige und Prüfungen zu anderen Konten stehen nie im Protokoll');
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
        $this->assertSame(['nationality_code' => 'CH', 'first_language_code' => 'de'], $view['protected']);
        $entries = $this->entries();
        $this->assertSame(['access.decision.allowed', 'access.decision.sensitive'], array_column($entries, 'action'));
        $this->assertSame([$student->id], $entries[0]['records']);
        $this->assertSame('transition_students.read_ahv_sensitive', $entries[1]['ability']);
        $text = (string) json_encode($entries);
        foreach (['756', $student->family_name, $user->email] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }

    public function test_ohne_angaben_kein_eintrag(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils'));
        $student = TransitionStudent::factory()->create(['social_security_number' => null, 'nationality_code' => null, 'first_language_code' => null]);
        $view = StudentView::forUser($user, $student);
        $this->assertArrayNotHasKey('social_security_number', $view);
        $this->assertSame(['nationality_code' => null, 'first_language_code' => null], $view['protected']);
        $this->assertSame([], $this->entries());
    }

    public function test_seite_eines_kindes_protokolliert_ausgaben_und_keine_ablehnung(): void
    {
        $this->switchOn();
        $student = TransitionStudent::factory()->create(['nationality_code' => 'CH']);
        $this->login($this->account('administration.clerk'));
        $this->get('/verwaltung/kinder/'.$student->id)->assertOk();
        $actions = array_count_values(array_column($this->entries(), 'action'));
        $this->assertSame(['access.decision.allowed' => 1], $actions, (string) json_encode($this->entries()));
    }

    /** Auflage 1354: Eine Seite schreibt je Recht höchstens einen Eintrag und nie eine Ablehnung; die Startseite keinen. */
    public function test_seiten_schreiben_nur_echte_zugriffe(): void
    {
        $this->switchOn();
        $student = TransitionStudent::factory()->create();
        $round = '/verwaltung/einschulungen/'.$student->transition_round_id;
        $pages = ['/admin', '/admin/statistik', '/verwaltung/einschulungen', $round, $round.'/klassen', '/verwaltung/klassen/'.$student->transition_class_id,
            '/verwaltung/kinder/'.$student->id, $round.'/rekurse-wuensche', $round.'/pruefstand', $round.'/pruefliste', $round.'/ze2', '/verwaltung/zuteilung', $round.'/klasseneinteilung', $round.'/klasseneinteilung/uebersicht', '/verwaltung/schullaufbahn'];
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
        $this->assertTrue(AccountRights::grantedFor($user, 'transition_students.export_protected', $ids));
        $entries = $this->entries();
        $this->assertSame(['access.decision.exported', 'access.decision.exported'], array_column($entries, 'action'));
        $this->assertSame([100, 50], array_map(fn (array $e): int => count($e['records']), $entries));
        $this->assertFalse(AccountRights::grantedFor($user, 'transition_students.export_protected', []));
    }

    public function test_produktion_ohne_bestaetigung_startet_nicht(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils'));
        $this->assertSame([], RoleModel::blockers());
        app()->detectEnvironment(fn (): string => 'production');
        $this->assertSame(['In Produktion fehlt EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION=true.'], RoleModel::blockers());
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
        $this->assertLessThan(40, count(DB::getQueryLog()), implode("\n", array_slice(array_column(DB::getQueryLog(), 'query'), 0, 30)));
    }
}
