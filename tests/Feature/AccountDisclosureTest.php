<?php

namespace Tests\Feature;

use App\Access\AccountDisclosure;
use App\Access\Ident\IdentReturn;
use App\Auth\TwoFactor;
use App\Models\RoleRequest;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Auskunft zum Konto, auch gesperrt oder ersetzt (#486, Auflagen 1460, 1474, 1489). Nur erfundene Konten. */
final class AccountDisclosureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 10:00:00');
        $this->admin = User::factory()->role('admin')->withTwoFactor()->create(['name' => 'Verwaltung Beispiel', 'email' => 'verwaltung@schule.example']);
    }

    /** @return array<string, string> Bezeichnung → Wert, alle Gruppen zusammen */
    private function values(User $user): array
    {
        $values = [];
        foreach (AccountDisclosure::of($user) as $section) {
            foreach (array_merge(...$section['entries']) as $row) {
                $values[$row['label']] = $row['value'];
            }
        }

        return $values;
    }

    public function test_gesperrtes_konto_mit_allen_angaben_und_ohne_andere_personen(): void
    {
        $user = User::factory()->role('editor')->withTwoFactor()->create(['name' => 'Lea Beispiel', 'email' => 'lea@schule.example']);
        DB::table('users')->where('id', $user->id)->update([
            'created_by_id' => $this->admin->id, 'disabled_at' => '2027-01-10 05:40:00', 'lock_reason' => IdentReturn::NOT_RETURNED, 'ident_rested_at' => '2027-01-02 05:40:00',
            'ident_reopened_count' => 2, 'ident_last_reopening' => true, 'ident_hold_only_on' => '2027-01-09', 'ident_login_paused_days' => 3, 'ident_kept_at' => '2027-01-11 09:00:00',
            'reopening_requested_at' => '2027-01-31 09:00:00', 'reopening_requested_by_id' => $this->admin->id, 'reopening_reason' => 'link_missing',
        ]);
        IdentityLinks::block('https://ident.example', $user->id, $this->admin->id, 'fake-sub-0001');
        RoleRequest::query()->forceCreate(['target_user_id' => $user->id, 'requested_role' => 'admin', 'previous_role' => 'editor', 'mandate_reference' => 'SP 2027-1', 'requested_by_id' => $this->admin->id, 'status' => 'pending', 'expires_at' => now()->addDays(7)]);
        DB::table('access_assignments')->insert(['id' => (string) Str::uuid(), 'organization_id' => Organization::id(), 'actor' => 'person', 'subject' => $user->id, 'function_role' => 'org_admin', 'scopes' => '{}',
            'valid_from' => '2027-01-01 11:00:00', 'state' => Assignments::ACTIVE, 'requested_by_id' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->admin)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get("/admin/benutzer/{$user->id}/auskunft")->assertRedirect("/admin/benutzer/{$user->id}")->assertSessionHasErrors('disclosure_reference');
        $this->post("/admin/benutzer/{$user->id}/auskunft", ['disclosure_reference' => 'für Lea Müller'])->assertSessionHasErrors('disclosure_reference');
        $this->post("/admin/benutzer/{$user->id}/auskunft", ['disclosure_reference' => 'SP 2027-9'])->assertRedirect("/admin/benutzer/{$user->id}/auskunft");
        $response = $this->get("/admin/benutzer/{$user->id}/auskunft")->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/benutzer/auskunft')->where('account.name', 'Lea Beispiel'));
        $sections = json_encode($response->viewData('page')['props']['sections'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $hash = (string) DB::table(IdentityLinks::BLOCKED_IDENTITIES)->where('account_id', $user->id)->value('identity_key');
        foreach ([$this->admin->id, 'Verwaltung Beispiel', 'verwaltung@schule.example', 'fake-sub-0001', $user->id, (string) $user->password, $hash] as $hidden) {
            $this->assertNotSame('', $hidden);
            $this->assertStringNotContainsString($hidden, $sections);
        }

        $values = $this->values($user->refresh());
        $expected = [
            'Gesperrt seit' => '10.01.2027, 05:40', 'Grund der Sperre' => 'nach dem Öffnen nicht rechtzeitig angemeldet', 'Zugang ruhte vor der Sperre seit' => '02.01.2027, 05:40',
            'Von Hand mit Frist geöffnet seit der letzten Anmeldung über EduKSX-Ident mit einer Funktion der Schulverwaltung' => '2-mal', 'Letztes Öffnen von Hand' => 'gebraucht', 'Tage, an denen diese Frist ruhte' => '3', 'Nach einer Löschmeldung behalten am' => '11.01.2027, 09:00',
            'Grund des Antrags auf Öffnen' => 'Das Konto war nicht mit EduKSX-Ident verknüpft.', 'Angelegt durch' => 'eine andere Person', 'Beantragt durch' => 'eine andere Person',
            'Gilt ab' => '01.01.2027, 12:00', 'Geschäftsnummer' => 'SP 2027-1', 'Aussteller' => 'https://ident.example',
        ];
        $this->assertSame($expected, array_intersect_key(array_replace($expected, $values), $expected));
        $this->assertNotEmpty($values['Prüfwert der gelösten Kennung gespeichert bis']);

        $event = DB::table('security_events')->where('action', 'subject_access.account_viewed')->sole();
        $this->assertSame([$this->admin->id, strtolower($user->id), 'SP 2027-9'], [$event->actor_id, $event->erasable_value, $event->reason]);
    }

    public function test_verknuepfung_und_ersetztes_konto(): void
    {
        $user = User::factory()->role('reader')->withTwoFactor()->create();
        DB::table('users')->where('id', $user->id)->update(['disabled_at' => now(), 'lock_reason' => IdentReturn::REPLACED]);
        DB::table(Federation::TABLE)->insert(['id' => (string) Str::uuid(), 'account_id' => $user->id, 'issuer' => 'https://ident.example', 'subject' => 'fake-sub-0002', 'linked_at' => '2026-12-01 08:00:00']);
        // Zeiten des Abgleichs und der Zuweisungen sind UTC; der Beginn ist `created_at`
        DB::table('ident_reconciliation_marks')->insert(['id' => (string) Str::uuid(), 'account_id' => $user->id, 'organization_id' => Organization::id(), 'status' => 'unassigned', 'state_id' => (string) Str::uuid(), 'run_id' => (string) Str::uuid(),
            'first_seen_at' => '2026-12-10 04:40:00', 'created_at' => '2026-12-01 04:40:00', 'updated_at' => '2026-12-10 04:40:00']);
        DB::table('access_assignments')->insert(['id' => (string) Str::uuid(), 'organization_id' => Organization::id(), 'actor' => 'person', 'subject' => $user->id, 'function_role' => 'org_admin', 'scopes' => json_encode(['organization' => Organization::id()]),
            'valid_from' => '2026-08-01 10:00:00', 'valid_until' => '2027-01-01 10:00:00', 'state' => Assignments::ACTIVE, 'requested_by_id' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
        $values = $this->values($user->refresh());
        $this->assertSame(['01.12.2026, 05:40', 'abgelaufen', 'ganze Schule'], [$values['Festgestellt am'], $values['Stand'], $values['Geltungsbereich']]);
        $this->assertSame(['durch ein neues Konto ersetzt', 'fake-sub-0002', '01.12.2026'], [$values['Grund der Sperre'], $values['Kennung der Person bei EduKSX-Ident'], $values['Verknüpft am']]);
    }

    /** Core 0.22.0 (#1048): Nach 30 Tagen verfällt ein offener Antrag; niemand hat ihn abgelehnt. */
    public function test_verfallener_antrag_auf_eine_zuweisung(): void
    {
        $user = User::factory()->role('reader')->withTwoFactor()->create();
        $id = (string) Str::uuid();
        DB::table('access_assignments')->insert(['id' => $id, 'organization_id' => Organization::id(), 'actor' => 'person', 'subject' => $user->id, 'function_role' => 'org_admin', 'scopes' => json_encode(['organization' => Organization::id()]),
            'valid_from' => now(), 'state' => Assignments::REQUESTED, 'requested_by_id' => $this->admin->id, 'created_at' => now()->subDays(29), 'updated_at' => now()]);
        $this->assertSame('beantragt', $this->values($user)['Stand']);

        DB::table('access_assignments')->where('id', $id)->update(['created_at' => now()->subDays(31)]);
        $this->assertSame('verfallen', $this->values($user)['Stand']);

        $this->artisan('eduksx:zuweisungen-pruefen')->assertSuccessful();
        $this->assertDatabaseHas('access_assignments', ['id' => $id, 'state' => Assignments::REJECTED]);
        $values = $this->values($user);
        $this->assertSame('verfallen', $values['Stand']);
        $this->assertArrayNotHasKey('Entschieden am', array_filter($values));

        DB::table('access_assignments')->where('id', $id)->update(['decided_by_id' => $this->admin->id]);
        $this->assertSame('abgelehnt', $this->values($user)['Stand']);
    }

    public function test_nur_mit_recht_frischem_faktor_und_nie_zum_eigenen_konto(): void
    {
        $user = User::factory()->role('editor')->withTwoFactor()->create();
        $this->actingAs($this->admin)->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHours(2)->getTimestamp()]);
        $this->get("/admin/benutzer/{$user->id}/auskunft")->assertRedirect();
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get("/admin/benutzer/{$this->admin->id}/auskunft")->assertForbidden();
        $this->get("/admin/benutzer/{$this->admin->id}")->assertInertia(fn (Assert $p) => $p->where('account.disclosable', false));
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('account.disclosable', true));
        $this->assertNotNull(AccountDisclosure::blockReason($this->admin, (clone $user)->forceFill(['is_test_persona' => true])));
        $this->flushSession();
        $this->actingAs(User::factory()->role('school_head')->withTwoFactor()->create())->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $this->get("/admin/benutzer/{$user->id}/auskunft")->assertForbidden();
        $this->assertDatabaseMissing('security_events', ['action' => 'subject_access.account_viewed']);
    }

    /** Neue Spalten am Konto gehören in die Auskunft oder begründet in die Ausnahmen. */
    public function test_jede_spalte_ist_enthalten_oder_begruendet_ausgenommen(): void
    {
        $source = (string) file_get_contents(app_path('Access/AccountDisclosure.php'));
        foreach (Schema::getColumnListing('users') as $column) {
            $disclosed = preg_match('/\$user->'.$column.'\b/', $source) === 1;
            $this->assertTrue($disclosed || isset(AccountDisclosure::NOT_DISCLOSED[$column]), "Spalte {$column} fehlt in der Auskunft oder in NOT_DISCLOSED");
        }
    }
}
