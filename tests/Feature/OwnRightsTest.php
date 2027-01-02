<?php

namespace Tests\Feature;

use App\Access\AccessTexts;
use App\Access\RoleModel;
use App\Models\User;
use EduKSX\Core\Access\AccessGates;
use EduKSX\Core\Access\RightsOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;

/** Eigene Rollen und Rechte (#530). Mit EduKSX-Ident: IdentRolesTest. */
final class OwnRightsTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures;

    private const URL = '/konto/rechte';

    protected function tearDown(): void
    {
        RightsOverview::using(null);
        parent::tearDown();
    }

    public function test_nur_angemeldet(): void
    {
        $this->get(self::URL)->assertRedirect('/anmelden');
    }

    public function test_bisherige_rollen_ohne_neues_modell(): void
    {
        $user = User::factory()->role('secretariat')->withTwoFactor()->create();
        $this->login($user);
        $data = $this->data();
        $this->assertSame(['Sekretariat / Fachabteilung Lernende'], array_column($data['roles'], 'name'));
        $this->assertContains('AHV-Nummer lesen', $data['roles'][0]['rights']);
        $this->assertNotContains('Einstellungen ändern', $data['roles'][0]['rights']);
        $this->assertSame(['Eigene Rollen und Rechte ansehen', 'Hilfe, Informationen zum Ablauf und Sitemap lesen'], $data['basic_rights']);
        // jedes angezeigte Recht gilt auch, und keines fehlt
        $granted = array_keys(array_filter(RoleModel::map($user)));
        $this->assertCount(count($granted), $data['roles'][0]['rights']);
    }

    /** Auflage 1545: «Zugänge vorschlagen» gibt es nur aus EduKSX-Ident; ein Konto der Registry sieht weder die Rolle noch einen Hinweis. */
    public function test_leitung_mit_konto_der_registry(): void
    {
        $this->switchOn();
        $this->login($this->account('transition.administration_head'));
        $this->get('/konto/rechte')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('misfit', false)
            ->where('data.roles', fn (mixed $roles): bool => collect($roles)->pluck('name')->sort()->values()->all() === ['Personen der eigenen Schulgemeinde', 'Schulverwaltung Primarschule']));
    }

    public function test_neues_modell_mit_befristung_und_nicht_wirksamen_rollen(): void
    {
        $this->switchOn();
        $user = $this->account('administration.pupils');
        $other = $this->account('ict.system_admin');
        DB::table('access_assignments')->where('subject', $user->id)->update(['valid_until' => '2031-07-31 22:00:00']);
        $this->assign($user, 'administration.special_needs');
        DB::table('access_assignments')->where('subject', $user->id)->where('function_role', 'administration.special_needs')->update(['valid_from' => now()->subMonth(), 'valid_until' => now()->subDay()]);
        $this->login($user);

        $data = $this->data();
        $this->assertEqualsCanonicalizing(['Sekretariat', 'Schulgemeinden einladen', 'Zugänge der abgebenden Schulen', 'Code für die Beilage nennen'], array_column($data['roles'], 'name'));
        $secretariat = $data['roles'][array_search('Sekretariat', array_column($data['roles'], 'name'), true)];
        $this->assertSame('2031-07-31', $secretariat['valid_until']);
        $this->assertSame('local', $secretariat['origin']);
        $this->assertContains('AHV-Nummer lesen', $secretariat['rights']);
        $this->assertSame([['Sonderpädagogik', 'expired']], array_map(fn (array $role): array => [$role['name'], $role['reason']], $data['inactive']));
        $this->assertSame([], $data['available'], 'fremde Rollen erst mit EduKSX-Ident auf Core 0.13.0');

        // die Gates der Registry gelten danach unverändert weiter
        $this->assertSame([], $this->entries(), 'die Übersicht ist kein Zugriff');
        $this->assertTrue(Gate::forUser($user)->allows('transition_rounds.read'));
        $this->assertFalse(Gate::forUser($user)->allows('administration.access'));
        $this->assertFalse(Gate::forUser($user)->allows('settings.write'));

        // eine andere Person sieht nur ihre Angaben
        $this->login($other);
        $this->assertSame(['Technik'], array_column($this->data('?user='.$user->id)['roles'], 'name'));
    }

    /** Auflage 1562: Das Überschreiten der Menge hält der Core einmal fest, vor der Grenze der Route. */
    public function test_zu_viele_aufrufe_stehen_im_protokoll(): void
    {
        $this->switchOn();
        $this->login($this->account('administration.pupils'));
        for ($i = 0; $i < RightsOverview::PER_MINUTE; $i++) {
            $this->get(self::URL)->assertOk();
        }
        $this->get(self::URL)->assertTooManyRequests();
        $this->get(self::URL)->assertTooManyRequests();
        $this->assertSame(1, DB::table('security_events')->where('action', 'access.overview.limited')->count());
    }

    public function test_nach_dem_rueckweg_nur_bestaetigte_rollen(): void
    {
        $this->switchOn();
        $this->stage(RoleModel::OFF);
        $this->login(User::factory()->role('secretariat')->withTwoFactor()->create());
        $data = $this->data();
        $this->assertSame([], $data['roles']);
        $this->assertSame([], $data['inactive']);
    }

    public function test_gates_nach_der_uebersicht_wie_vorher(): void
    {
        $this->switchOn();
        $user = $this->login($this->account('administration.pupils_head', 'ict.system_admin', 'org_admin'));
        $before = array_map(fn (string $ability): bool => Gate::forUser($user)->allows($ability), RoleModel::abilities());
        $this->get(self::URL)->assertOk();
        $this->assertTrue(AccessGates::registered());
        $this->assertSame($before, array_map(fn (string $ability): bool => Gate::forUser($user)->allows($ability), RoleModel::abilities()));
        $this->assertTrue(Gate::forUser($user)->allows('administration.access'), 'abgeleitetes Recht der Registry');
    }

    public function test_jede_rolle_hat_eine_bezeichnung_ohne_kuerzel(): void
    {
        $this->switchOn();
        RightsOverview::using(new AccessTexts);
        $this->assertSame([], RightsOverview::problems());
        foreach (['today', 'core'] as $model) {
            foreach ((array) config('access.'.$model.'.abilities') as $ability) {
                $this->assertDoesNotMatchRegularExpression('/\bK\d/', AccessTexts::plain($ability['label']));
            }
        }
    }

    /** @return array<string, mixed> */
    private function data(string $query = ''): array
    {
        $data = [];
        $this->get(self::URL.$query)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$data): void {
            $page->component('konto/rechte')->where('misfit', false);
            $data = $page->toArray()['props']['data'];
        });

        return $data;
    }
}
