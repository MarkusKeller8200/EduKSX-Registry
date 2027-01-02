<?php

namespace Tests\Feature;

use App\Access\PageAccess;
use App\Access\RoleModel;
use App\Access\RoleOverview;
use App\Models\SecondarySchoolHouse;
use App\Models\User;
use App\Support\RegistrySettings;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Rollen und Berechtigungen (#912): nur ansehen, gerechnet aus den Rechten der Rollen und der Adressen. */
final class RoleOverviewTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures;

    /** Adressen zum Lesen ohne eigene Zeile: Downloads, Bilder, JSON und Weiterleitungen einer Seite, Anmeldung (Muster) */
    private const NO_PAGE = [
        // Weiterleitungen
        'verwaltung.', 'verwaltung.zuteilung.go', 'verwaltung.einschulung.go', 'verwaltung.runden.appeals_wishes', 'verwaltung.runden.second_talk_requests', 'verwaltung.runden.second_talk_teachers', 'verwaltung.uebertritt-zugaenge.return', 'verwaltung.escola.',
        'primar.go', 'admin.*.redirect', 'admin.step-up', 'admin.mail.step-up', 'admin.vertrag.step-up', 'admin.vorabkontrolle.step-up',
        // leere Vorlagen, für alle
        '*.vorlagen', '*.list-template',
        // Dateien, Vorschauen und JSON einer Seite
        'verwaltung.briefe.download', 'verwaltung.runden.remind-signatures.preview', 'verwaltung.klasseneinteilung.letters.preview', 'verwaltung.klasseneinteilung.variants',
        'verwaltung.klasseneinteilung.class_list', '*.import.*', 'verwaltung.kinder.*', 'verwaltung.klassen.unassigned', 'verwaltung.klassen.teachers', 'verwaltung.klassen.history', 'verwaltung.schulen.*.show', 'verwaltung.schulen.agreement.download',
        'verwaltung.sek-klassen.houses.image', 'verwaltung.parent_accesses.history', 'verwaltung.parent_accesses.letter-preview', 'primar.kinder.create', 'primar.gemeinde.logo.show', 'primar.gemeinde.sample_letter', 'admin.benutzer.disclosure', 'admin.benutzer.ident-handover.show', 'admin.einstellungen.logo.show', 'admin.mail.index',
        'admin.mail.briefpapier.muster', 'admin.mail.dokument.fassung', 'admin.mail.dokument.vorschau', 'uebertritt.parents.*-preview', 'uebertritt.appointments.guardians', 'uebertritt.student.*', 'uebertritt.special-needs.pdf',
        'uebertritt.calendar-feed.show', 'uebertritt.signatures.sheets', 'eltern.booking.calendar',
        // Anmeldung und Hinweise
        'uebertritt.start', 'uebertritt.code', 'eltern.start', 'eltern.signed-out', 'eltern.address', 'eltern.code', 'eltern.invitation', 'eltern.invitation.form', 'eltern.one-time-code', 'eltern.privacy',
        // nach den Zuweisungen des Core, nicht nach den Rollen
        'verwaltung.rechte.freigabe',
    ];

    /** Adressen, die etwas auslösen, aber zu keiner Seite gehören: Anmeldung, zweiter Faktor, Mailvorschau, Weiterleitung */
    private const NO_ACTION = [
        'verwaltung.zuteilung.', 'admin.mail.start', 'admin.step-up.verify', 'admin.einstellungen.step-up',
        'verwaltung.terminplan.abo', 'verwaltung.terminplan.abo.beenden',   // eigenes Kalenderabo
        'verwaltung.runden.signed_decisions.download',   // Download mit Auswahl
        'verwaltung.halt.kennung', 'verwaltung.rechte.freigabe.store', 'verwaltung.rechte.freigabe.decide',   // nach den Zuweisungen des Core
        'uebertritt.code.verify', 'uebertritt.code.send', 'uebertritt.invitation', 'uebertritt.logout', 'uebertritt.mail-preview',
        'eltern.link', 'eltern.logout', 'eltern.address.confirm', 'eltern.code.verify', 'eltern.code.request', 'eltern.invitation.verify', 'eltern.invitation.submit', 'eltern.one-time-code.redeem', 'eltern.mail-preview',
    ];

    public function test_nur_mit_dem_recht_benutzer_zu_verwalten(): void
    {
        foreach (['/admin/rollen', '/admin/rollen/seiten'] as $url) {
            $this->get($url)->assertRedirect('/anmelden');
        }
        foreach (['school_head', 'secretariat', 'reader'] as $role) {
            $this->signIn($role);
            $this->get('/admin/rollen')->assertForbidden();
            $this->get('/admin/rollen/seiten')->assertForbidden();
        }
    }

    public function test_rollen_mit_rechten_und_anzahl_konten_ohne_namen(): void
    {
        User::factory()->role('secretariat')->count(2)->create(['name' => 'Beispiel Muster']);
        User::factory()->role('secretariat')->create(['disabled_at' => now()]);
        $this->signIn();

        $this->get('/admin/rollen?rolle=secretariat')->assertOk()->assertDontSee('Beispiel Muster')->assertInertia(fn (AssertableInertia $page) => $page->component('admin/rollen/index')
            ->where('selected', 'secretariat')->where('assignments', false)
            ->where('roles', function (mixed $roles): bool {
                $role = collect($roles)->firstWhere('id', 'secretariat');
                $this->assertSame(2, $role['accounts']);
                $this->assertSame('Antrag und zweite Person', $role['given']);
                $this->assertSame(['Sonderpädagogische Massnahmen', 'Bemerkungen, Schulpflege und Rekurs; Abteilung und Elternerklärung sieht sie'], collect($role['hidden'])->all());
                $this->assertContains('AHV-Nummer lesen', collect($role['topics'])->pluck('rights')->flatten()->all());
                $this->assertArrayNotHasKey('rights', collect($role)->all());

                return true;
            }));
        $this->get('/admin/rollen?rolle=gibt-es-nicht')->assertInertia(fn (AssertableInertia $page) => $page->where('selected', 'reader'));
    }

    /** Jede Rolle zeigt genau ihre Rechte, keines fehlt. */
    public function test_rechte_vollstaendig(): void
    {
        foreach (RoleOverview::roles() as $role) {
            if (! in_array($role['id'], ['teacher', 'parent'], true)) {
                $this->assertCount(count($role['rights']), array_merge(...array_column($role['topics'], 'rights')), $role['id']);
            }
        }
    }

    public function test_administration_erhaelt_ahv_nummer_in_den_importdateien(): void
    {
        $admin = collect(RoleOverview::roles())->firstWhere('id', 'admin');
        $this->assertStringContainsString('AHV-Nummer: nicht auf der Seite eines Kindes, aber in der Liste der Schulgemeinde und in den Importdateien', implode(' ', $admin['hidden']));
    }

    public function test_zugriff_je_seite(): void
    {
        $this->signIn();
        $this->get('/admin/rollen/seiten?rolle=school_head')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('admin/rollen/seiten')
            ->where('selected', 'school_head')->where('single', true)->has('roles')->has('pages'));

        $this->assertSame(['read', 'create', 'update', 'delete'], $this->access('Schulgemeinde', 'editor'));
        $this->assertNull($this->access('Schulgemeinde', 'reader'));
        $this->assertSame(['read'], $this->access('Vorbereitung und Planung', 'reader'));
        $this->assertNull($this->access('Einstellungen', 'school_head'));
        $this->assertSame(['read', 'update'], $this->access('Rollenanträge', 'school_head'));
        $this->assertSame(['read'], $this->access('Rollen und Berechtigungen', 'admin'));
        // Unterschrift der Rückseite: prüft der Controller, nicht die Adresse
        $this->assertSame(['read', 'update'], $this->access('Kind (Detailseite)', 'special_needs'));
        $this->assertSame(['read'], $this->access('Kind (Detailseite)', 'reader'));
        $this->assertSame(['read'], $this->access('Schulgemeinde', 'primary_office'));
        $this->assertSame(['read', 'create', 'update', 'delete'], $this->access('Schulgemeinde', 'primary_office_admin'));
        $this->assertSame(['read', 'update'], $this->access('Beilage «Fördermassnahmen»', 'teacher'));
    }

    public function test_loeschen_und_dateien_mit_besonderen_angaben(): void
    {
        $this->assertSame(['read', 'create', 'update', 'delete'], $this->access('Kind (Detailseite)', 'school_head'));   // «nicht eintretend»
        $this->assertContains('delete', $this->access('Übersicht und Person', 'secretariat') ?? []);
        $this->assertSame(['read'], $this->access('Importdateien für CMI und Escola', 'admin'));
        $this->assertNull($this->access('Importdateien für CMI und Escola', 'secretariat'));
    }

    public function test_schulhaus_nur_bei_mehreren_schulhaeusern(): void
    {
        $this->assertSame(RoleOverview::SCHOOL, $this->page('Zuteilungsentscheid 1')['access']['school_head']['scope']);
        foreach (['A', 'B'] as $order => $name) {
            SecondarySchoolHouse::query()->create(['name' => 'Schulhaus '.$name, 'sort_order' => $order]);
        }
        $page = $this->page('Zuteilungsentscheid 1');
        $this->assertSame(RoleOverview::HOUSE, $page['access']['school_head']['scope']);
        $this->assertSame(RoleOverview::SCHOOL, $page['access']['special_needs']['scope']);
        // Varianten der Einteilung legt sie für ihr Schulhaus an (#801)
        $this->assertSame(['read', 'create', 'update', 'delete'], $this->access('Lernende einteilen', 'school_head'));
        $this->assertSame(['read', 'create', 'update', 'delete'], $this->access('Lernende einteilen', 'admin'));
        $this->assertSame(RoleOverview::SCHOOL, $this->page('Rollenanträge')['access']['school_head']['scope']);
    }

    public function test_ausgeschaltete_bereiche(): void
    {
        config(['registry.features.class_assignment' => false]);
        $this->assertTrue($this->page('Lernende einteilen')['off']);
        $this->assertFalse($this->page('Schulhausregeln')['off']);
        config(['registry.features.class_assignment' => true]);
        $this->assertFalse($this->page('Lernende einteilen')['off']);
        // Gesuche der Eltern: Schalter in den Einstellungen (#954)
        config(['registry.parents.enabled' => true]);
        app(Settings::class)->set([RegistrySettings::PARENT_WISHES => true]);
        $this->assertFalse($this->page('Einteilungsgesuch')['off']);
        app(Settings::class)->set([RegistrySettings::PARENT_WISHES => false]);
        $this->assertTrue($this->page('Einteilungsgesuch')['off']);
    }

    /** «Auskunft» allein öffnet keine Seite eines Kindes (#955, Auflage 2168). */
    public function test_auskunft_nur_zusammen_mit_einer_weiteren_rolle(): void
    {
        $needs = array_column(PageAccess::pages(), 'needs', 'label');
        foreach (['Auskunft zum Kind oder zu den Eltern' => 'placement_decisions.read', 'Auskunft zu Lernenden (Schullaufbahn)' => 'career_events.read'] as $label => $right) {
            $this->assertSame([['subject_access.export', $right]], $needs[$label]['read'], $label);
            $this->assertFalse(PageAccess::allows($needs[$label]['read'], ['subject_access.export']), $label);
            // die Übersicht zeigt sie zusammen mit der genannten Rolle
            $this->assertSame(['read', 'create'], $this->access($label, 'subject_access'), $label);
            $this->assertNull($this->access($label, 'secretariat'), $label);
        }
        $this->assertSame(User::ROLE_LABELS['secretariat'], collect(RoleOverview::roles())->firstWhere('id', 'subject_access')['with']);
    }

    public function test_neues_rollenmodell(): void
    {
        $this->switchOn();
        $this->assertTrue(RoleModel::active());
        $roles = collect(RoleOverview::roles())->keyBy('id');
        $this->assertFalse($roles->has('emergency'));
        $this->assertNull($roles['manager']['accounts']);
        $this->assertSame(['read', 'update'], $this->access('Einstellungen', 'technician'));
        $this->assertNull($this->access('Klassen und Zugänge', 'technician'));
        $this->assertSame(['read'], $this->access('Übersicht', 'school_head', 'Administration'));
        // «Zweite Person» allein öffnet die Administration nicht (RoleModel::ADMINISTRATION)
        $this->assertNull($this->access('Rollenanträge', 'approver'));
        $this->login($this->account('board.president'));
        $this->get('/admin/rollenantraege')->assertForbidden();
        $this->assertSame(['read', 'update'], $this->access('Übersicht der Klasse', 'transition_teacher'));
        $this->assertNull($this->access('Beilage «Fördermassnahmen»', 'transition_teacher'));

        // Zusatzrollen öffnen Seiten nur zusammen mit einer anderen Rolle und zeigen nur ihren eigenen Teil
        $this->assertSame('Schulverwaltung Primarschule', $roles['primary_staff_manager']['with']);
        $this->assertSame(['read', 'create', 'update', 'delete'], $this->access('Schulgemeinde', 'primary_staff_manager'));
        $this->assertNull($this->access('Lernende', 'primary_staff_manager'));
        $this->assertSame(['read', 'create', 'update'], $this->access('Vorgeschlagene Zugänge', 'transition_access_reviewer'));
        $this->assertNotNull($this->access('Zugang für Lehrpersonen vorschlagen', 'primary_proposer'));
        $this->assertNotNull($this->access('Schulgemeinde', 'primary_office_inviter'));
        $this->assertStringContainsString('Abteilung und Elternerklärung sieht sie', implode(' ', $roles['secretariat']['hidden']));

        $this->login($this->account('org_admin'));
        $this->get('/admin/rollen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('assignments', true));
        $this->get('/admin/rollen/seiten')->assertOk();
    }

    /** Neue Adresse: in PageAccess einer Seite zuordnen, sonst fehlt sie in der Übersicht. */
    public function test_jede_adresse_gehoert_zu_einer_seite(): void
    {
        $assigned = PageAccess::assigned();
        $fits = fn (string $name, array $patterns): bool => array_any($patterns, fn (string $pattern): bool => fnmatch($pattern, $name));
        $missing = [];
        foreach (self::names() as $name => $reads) {
            // Muster gelten in PageAccess nur für Adressen, die etwas auslösen
            if (! ($reads ? in_array($name, $assigned, true) || $fits($name, self::NO_PAGE) : $fits($name, $assigned) || in_array($name, self::NO_ACTION, true))) {
                $missing[] = $name;
            }
        }
        $this->assertSame([], $missing, 'Adressen ohne Seite in App\Access\PageAccess');
    }

    public function test_keine_veralteten_adressen(): void
    {
        $names = array_keys(self::names());
        foreach ([...PageAccess::assigned(), ...self::NO_PAGE, ...self::NO_ACTION] as $pattern) {
            $this->assertTrue(array_any($names, fn (string $name): bool => fnmatch($pattern, $name)), $pattern.' gibt es nicht mehr');
        }
    }

    /** Stichprobe gegen die echten Seiten: Was die Übersicht sagt, sagt auch die Adresse. */
    #[DataProvider('staff')]
    public function test_stimmt_mit_den_adressen_ueberein(string $role): void
    {
        $urls = [
            'Dashboard' => '/verwaltung/dashboard', 'Statistik' => '/verwaltung/statistik', 'Terminplan' => '/verwaltung/terminplan', 'Vorbereitung und Planung' => '/verwaltung/einschulungen',
            'Schulgemeinde' => '/verwaltung/schulen', 'Korrespondenzvorlagen' => '/verwaltung/briefe', 'Abschluss und Datenübernahme' => '/verwaltung/abschluss', 'Unterschriebene Entscheide' => '/verwaltung/unterschriebene-entscheide',
            'Dokumenteneingang' => '/verwaltung/zuteilung/dokumenteneingang', 'Bestätigungen' => '/admin/einstellungen/bestaetigungen', 'System' => '/admin/system', 'Benutzer' => '/admin/benutzer',
            'Rollen und Berechtigungen' => '/admin/rollen', 'Rollenanträge' => '/admin/rollenantraege', 'Titelbilder' => '/admin/titelbilder', 'Vorgaben' => '/admin/vorgaben', 'Vorabkontrolle' => '/admin/vorabkontrolle', 'Betriebsvertrag' => '/admin/betriebsvertrag',
        ];
        $this->signIn($role);
        foreach ($urls as $label => $url) {
            $response = $this->get($url);
            $this->assertSame($this->access($label, $role) === null, $response->isForbidden(), $label.' für '.$role.': '.$response->status());
        }
    }

    /** @return array<string, array{string}> */
    public static function staff(): array
    {
        return array_combine(User::STAFF_ROLES, array_map(fn (string $role): array => [$role], User::STAFF_ROLES));
    }

    /** @return array<string, bool> Name → liest nur (GET) */
    private static function names(): array
    {
        $names = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();
            if (preg_match('/^(admin|verwaltung|primar|uebertritt|eltern)\./', $name) === 1) {
                $names[$name] = in_array('GET', $route->methods(), true) && ! in_array('POST', $route->methods(), true);
            }
        }

        return $names;
    }

    /** @return list<string>|null */
    private function access(string $label, string $role, ?string $group = null): ?array
    {
        $roles = RoleOverview::roles();
        $area = collect($roles)->firstWhere('id', $role)['area'];

        return collect(RoleOverview::pages($roles))->first(fn (array $page): bool => $page['label'] === $label && $page['area'] === $area && ($group === null || $page['group'] === $group))['access'][$role]['actions'] ?? null;
    }

    /** @return array{off: bool, access: array<string, array{actions: list<string>, scope: string}>} */
    private function page(string $label): array
    {
        return collect(RoleOverview::pages(RoleOverview::roles()))->firstOrFail(fn (array $page): bool => $page['label'] === $label);
    }
}
