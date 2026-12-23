<?php

namespace Tests\Feature;

use App\Access\EmergencyAccounts;
use App\Access\Ident\IdentHandover;
use App\Access\Ident\IdentRoles;
use App\Mail\IdentHandoverMail;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\AuditHolds;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Events\PlatformEventReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RoleModelFixtures;
use Tests\TestCase;
use Tests\WithIdent;

/** Schule EduKSX-Ident zuordnen und zurück (#433, Plan 433 Abschnitt 3). */
final class IdentHandoverTest extends TestCase
{
    use RefreshDatabase, RoleModelFixtures;
    use WithIdent { setUp as setUpIdent; }

    private const PAGE = '/admin/benutzer/ident-zuordnung';

    private const ORDER = '2026-433';

    private User $admin;

    protected function setUp(): void
    {
        $this->setUpIdent();
        Mail::fake();
        $this->switchOn();
        $this->admin = $this->account(Assignments::ORG_ADMIN);
        $this->linkIdent($this->admin);
    }

    /** Alles bereit ausser der Bestätigung: Rollen aus Ident, Notfallkonten, Adresse, Sitzungen in der Datenbank. */
    private function prepared(): void
    {
        config([
            'registry.emergency_notice' => 'betrieb@schule.example, aufsicht@schule.example', 'registry.accounts.school_head_email' => 'schulleitung@schule.example', 'session.driver' => 'database',
            IdentRoles::SWITCH => ['enabled' => true, 'url' => 'https://ident.eduksx.invalid', 'token' => 'fake-token-0001'],
        ]);
        foreach ([1, 2] as $number) {
            EmergencyAccounts::store($number, ['login' => EmergencyAccounts::loginName($number), 'password' => 'Ein-langes-Passwort-'.$number.'-xyz', 'secret' => Totp::secret(), 'step' => 1], self::ORDER);
        }
        IdentRoles::apply();
        $this->identAnswers();
    }

    private function identAnswers(?string $version = '1.0.0', string $level = 'many'): void
    {
        Http::fake(['ident.eduksx.invalid/*/access/staffing' => fn (Request $request) => Http::response([
            'organization_id' => Organization::id(), 'module' => 'registry', 'nonce' => $request->data()['nonce'], 'level' => $level, 'withdrawn_30d' => false,
            'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ]), 'ident.eduksx.invalid/*' => Http::response([
            'organization_id' => Organization::id(), 'module' => 'registry', 'security_version' => 1, 'configuration_version' => $version,
            'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'complete' => true, 'entries' => [],
        ])]);
    }

    private function executes(string $order = self::ORDER, string $action = 'ausfuehren'): int
    {
        return $this->withoutMockingConsoleOutput()->artisan('registry:ident-zuordnung', ['aktion' => $action, '--auftrag' => $order, '--no-interaction' => true]);
    }

    private function openSession(User $user): void
    {
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    }

    public function test_seite_zeigt_wer_seine_rechte_verliert_und_steht_im_protokoll(): void
    {
        $gemeinde = SendingMunicipality::factory()->create(['name' => 'Musterwil']);
        $clerk = $this->account('school.clerk');
        $primary = User::factory()->withTwoFactor()->create();
        $primary->forceFill(['sending_municipality_id' => $gemeinde->id, 'role' => User::PRIMARY_OFFICE])->save();
        $this->assign($primary, 'transition.administration');

        $response = $this->actingAs($this->login($this->admin))->get(self::PAGE)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/benutzer/ident-zuordnung')->has('losing', 2)->where('primary', 1)->where('selfUnlinked', false)
            ->where('losing.0.name', $clerk->name)->where('losing.1.municipality', 'Musterwil')
            ->where('auth.can', fn ($can): bool => $can['ident_handover.open'] === true));

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $entry = DB::table('security_events')->where('action', 'access.ident_handover.viewed')->sole();
        $this->assertSame(2, json_decode((string) $entry->details, true)['accounts_without_ident'] ?? null);
        $this->assertStringNotContainsString($clerk->name, (string) json_encode($entry));
    }

    public function test_nur_mit_eigener_funktion_und_frischem_zweitem_faktor(): void
    {
        $clerk = $this->account('school.clerk', 'ict.system_admin');
        $this->actingAs($this->login($clerk))->get(self::PAGE)->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->admin)->get(self::PAGE)->assertRedirect();
        $this->assertDatabaseMissing('security_events', ['action' => 'access.ident_handover.viewed']);
    }

    public function test_keine_seite_ohne_anmeldung_mit_ident_und_nach_der_zuordnung(): void
    {
        IdentTransitions::lead(Organization::id(), null, 0);
        $this->assertFalse(IdentHandover::open());
        $this->actingAs($this->login($this->admin))->get(self::PAGE)->assertForbidden();   // die lokale Funktion ruht
        IdentTransitions::release(Organization::id());
        $this->assertTrue(IdentHandover::open());
        config(['eduksx.federation.routes' => false]);
        $this->assertFalse(IdentHandover::open());
    }

    public function test_bestaetigung_verlangt_richtige_anzahl_nummer_und_vorbereitung(): void
    {
        $this->account('school.clerk');
        $this->actingAs($this->login($this->admin));
        $right = ['count' => '1', 'reference' => self::ORDER, 'prepared' => true];

        $this->post(self::PAGE, ['count' => '2'] + $right)->assertSessionHasErrors('count');
        $this->post(self::PAGE, ['reference' => 'Anna Muster'] + $right)->assertSessionHasErrors('reference');
        $this->post(self::PAGE, ['prepared' => false] + $right)->assertSessionHasErrors('prepared');
        $this->assertNull(IdentHandover::confirmation());

        $this->post(self::PAGE, $right)->assertSessionHasNoErrors();
        $this->assertSame(1, IdentHandover::confirmation()['count'] ?? null);
        $this->delete(self::PAGE)->assertSessionHasNoErrors();
        $this->assertNull(IdentHandover::confirmation());
        $this->assertDatabaseHas('security_events', ['action' => 'access.ident_handover.withdrawn']);
    }

    public function test_bestaetigung_laeuft_ab_und_wird_geloescht(): void
    {
        IdentHandover::confirm($this->admin, 0, self::ORDER);
        $this->travel(6)->days();
        $this->artisan('registry:rollenantraege-aufraeumen')->assertSuccessful();
        $this->assertNotNull(IdentHandover::confirmation());
        $this->travel(2)->days();
        $this->assertNull(IdentHandover::confirmation());
        $this->artisan('registry:rollenantraege-aufraeumen')->assertSuccessful();
        $this->assertDatabaseMissing('settings', ['key' => 'access.ident_handover']);
    }

    public function test_befehl_ordnet_zu_beendet_sitzungen_und_benachrichtigt(): void
    {
        $clerk = $this->account('transition.administration');
        $linked = $this->account('transition.administration');
        $this->linkIdent($linked, 'fake-sub-0002');
        $this->prepared();
        IdentHandover::confirm($this->admin, 1, self::ORDER);
        $this->openSession($clerk);

        $this->assertSame(0, $this->executes());

        $this->assertTrue(IdentHandover::led());
        $this->assertDatabaseCount('sessions', 0);
        $this->assertDatabaseMissing('settings', ['key' => 'access.ident_handover']);
        $this->assertFalse(AccessState::isStale(Organization::id(), AccessState::IDENT));
        Mail::assertQueued(IdentHandoverMail::class, fn (IdentHandoverMail $mail): bool => $mail->kind === 'led' && ! str_contains($mail->render(), $clerk->name));
        $this->assertDatabaseHas('security_events', ['action' => 'access.ident_handover.executed', 'reason' => self::ORDER]);
        $this->assertDatabaseHas('security_events', ['action' => 'access.organization.led']);
        // Verknüpfte ruhen sofort und fest, die übrigen gewöhnlichen Funktionen erst nach 30 Tagen
        $this->assertNotNull(DB::table('access_assignments')->where('subject', $linked->id)->value('dormant_at'));
        $this->assertNull(DB::table('access_assignments')->where('subject', $clerk->id)->value('dormant_at'));
        $this->assertSame(1, $this->executes());   // schon zugeordnet
    }

    public function test_jedes_hindernis_haelt_die_zuordnung_auf(): void
    {
        $this->prepared();
        $this->assertSame(1, $this->executes());   // ohne Bestätigung
        IdentHandover::confirm($this->admin, 0, self::ORDER);
        $this->assertSame([], IdentHandover::problems(self::ORDER));

        $this->assertSame(1, $this->executes('2026-999'));
        $this->assertSame(1, $this->executes(''));

        $late = $this->account('school.clerk');
        $this->assertCount(1, IdentHandover::problems(self::ORDER));   // andere Liste
        DB::table('access_assignments')->where('subject', $late->id)->delete();

        config(['registry.accounts.school_head_email' => '']);
        $this->assertCount(1, IdentHandover::problems(self::ORDER));
        config(['registry.accounts.school_head_email' => 'schulleitung@schule.example']);

        config(['session.driver' => 'file']);
        $this->assertCount(1, IdentHandover::problems(self::ORDER));
        config(['session.driver' => 'database']);

        $second = EmergencyAccounts::find(2);
        $this->assertNotNull($second);
        EmergencyAccounts::lock($second, self::ORDER);
        $this->assertCount(1, IdentHandover::problems(self::ORDER));
        $this->assertSame(1, $this->executes());
        $this->assertFalse(IdentHandover::led());
        Mail::assertNotQueued(IdentHandoverMail::class);
    }

    public function test_ohne_freigegebene_rechte_in_ident_keine_zuordnung(): void
    {
        $this->prepared();
        Http::swap(new Factory);
        $this->identAnswers(null);
        IdentHandover::confirm($this->admin, 0, self::ORDER);
        $this->assertSame(1, $this->executes());

        Http::swap(new Factory);
        $this->identAnswers(level: 'none');
        $this->assertSame(1, $this->executes());   // niemand könnte danach Konten verwalten

        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 503)]);
        $this->assertSame(1, $this->executes());
        $this->assertFalse(IdentHandover::led());
        $this->assertNotNull(IdentHandover::confirmation());
    }

    public function test_gleiche_anzahl_andere_konten_gilt_nicht(): void
    {
        $first = $this->account('school.clerk');
        IdentHandover::confirm($this->admin, 1, self::ORDER);
        $this->assertTrue(IdentHandover::confirmation()['current'] ?? null);
        $this->linkIdent($first, 'fake-sub-0002');
        $this->account('school.clerk');
        $this->assertFalse(IdentHandover::confirmation()['current'] ?? null);
    }

    public function test_pruefen_geht_vor_dem_schalter(): void
    {
        $this->prepared();
        IdentHandover::confirm($this->admin, 0, self::ORDER);
        config([IdentRoles::SWITCH => ['enabled' => false, 'url' => '', 'token' => null]]);
        $this->artisan('registry:ident-zuordnung', ['aktion' => 'pruefen'])->expectsOutputToContain('Jetzt REGISTRY_IDENT_ROLES einschalten')->assertSuccessful();
        $this->assertSame(1, $this->executes());
        $this->assertFalse(IdentHandover::led());
    }

    public function test_sitzungen_enden_auch_wenn_der_sperrstand_nicht_kommt(): void
    {
        $this->prepared();
        IdentHandover::confirm($this->admin, 0, self::ORDER);
        $this->openSession($this->admin);
        Http::swap(new Factory);
        $calls = 0;
        Http::fake(function (Request $request) use (&$calls) {
            if (str_contains($request->url(), 'staffing')) {
                return Http::response(['organization_id' => Organization::id(), 'module' => 'registry', 'nonce' => $request->data()['nonce'], 'level' => 'one', 'withdrawn_30d' => false,
                    'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z')]);
            }

            return ++$calls > 1 ? Http::response('', 503) : Http::response([
                'organization_id' => Organization::id(), 'module' => 'registry', 'security_version' => 1, 'configuration_version' => '1.0.0',
                'generated_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'complete' => true, 'entries' => [],
            ]);
        });

        $this->assertSame(0, $this->executes());
        $this->assertTrue(IdentHandover::led());
        $this->assertDatabaseCount('sessions', 0);
        $this->assertTrue(AccessState::isStale(Organization::id(), AccessState::IDENT));
    }

    public function test_bestaetigung_gilt_nicht_nach_dem_entzug(): void
    {
        IdentHandover::confirm($this->admin, 0, self::ORDER);
        DB::table('access_assignments')->where('subject', $this->admin->id)->update(['valid_until' => now()->subMinute()]);
        $this->assertNull(IdentHandover::confirmation());
    }

    public function test_bestaetigung_eines_gesperrten_kontos_gilt_nicht(): void
    {
        IdentHandover::confirm($this->admin, 0, self::ORDER);
        $this->admin->forceFill(['disabled_at' => now()])->save();
        $this->assertNull(IdentHandover::confirmation());
    }

    public function test_aufheben_geht_ohne_ident_und_belebt_nichts(): void
    {
        $linked = $this->account('transition.administration');
        $this->linkIdent($linked, 'fake-sub-0002');
        $this->prepared();
        IdentHandover::confirm($this->admin, 0, self::ORDER);
        $this->assertSame(0, $this->executes());
        $this->openSession($this->admin);
        config([IdentRoles::SWITCH => ['enabled' => false, 'url' => '', 'token' => null]]);
        IdentRoles::apply();

        $this->assertSame(0, $this->executes('2026-434', 'aufheben'));

        $this->assertFalse(IdentHandover::led());
        $this->assertDatabaseCount('sessions', 0);
        $this->assertSame([], Assignments::effective(Organization::id(), $this->admin->id));
        $this->assertSame([], Assignments::effective(Organization::id(), $linked->id));
        Mail::assertQueued(IdentHandoverMail::class, fn (IdentHandoverMail $mail): bool => $mail->kind === 'released');
        $this->assertSame(1, $this->executes('2026-434', 'aufheben'));

        // danach lässt sich die Schule wieder zuordnen, ohne Adresse auch still aufheben
        $this->assertSame([], array_values(array_filter(IdentHandover::problems(), fn (string $problem): bool => ! str_contains($problem, 'Bestätigung'))));
        IdentTransitions::lead(Organization::id(), null, 0);
        config(['registry.accounts.school_head_email' => '']);
        $this->assertSame(0, $this->executes('2026-435', 'aufheben'));
        $this->assertStringContainsString('Schulleitung selbst informieren', Artisan::output());
    }

    public function test_meldung_aus_ident_ordnet_die_schule_nicht_ohne_bestaetigung_zu(): void
    {
        $this->prepared();
        $data = [
            'organization_id' => Organization::id(), 'module' => 'registry', 'security_version' => 2, 'previous_security_version' => 1,
            'effective_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'changes' => [['kind' => 'assignment', 'id' => (string) Str::uuid7(), 'effect' => 'revoked']],
        ];
        event('eduksx:'.AccessState::EVENT, [new PlatformEventReceived((string) Str::uuid7(), AccessState::EVENT, 'https://ident.eduksx.invalid', now()->toIso8601String(), null, $data)]);
        IdentTransitions::connect();

        $this->assertFalse(AccessState::known(Organization::id(), AccessState::IDENT));
        $this->assertFalse(IdentHandover::led());

        // nach der Zuordnung kommt sie an
        IdentHandover::confirm($this->admin, 0, self::ORDER);
        $this->assertSame(0, $this->executes());
        event('eduksx:'.AccessState::EVENT, [new PlatformEventReceived((string) Str::uuid7(), AccessState::EVENT, 'https://ident.eduksx.invalid', now()->toIso8601String(), null, $data)]);
        $this->assertSame(2, AccessState::securityVersion(Organization::id(), AccessState::IDENT));
    }

    public function test_offener_antrag_auf_einen_halt_haelt_auf(): void
    {
        $this->prepared();
        IdentHandover::confirm($this->admin, 0, self::ORDER);
        DB::table(AuditHolds::TABLE)->insert(['id' => (string) Str::uuid7(), 'organization_id' => Organization::id(), 'step' => 'place', 'state' => 'open', 'payload' => '{}']);
        $this->assertSame(['Es gibt offene Anträge auf einen Halt. Bitte zuerst entscheiden.'], IdentHandover::problems(self::ORDER));
    }
}
