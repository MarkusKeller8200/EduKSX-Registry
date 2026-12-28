<?php

namespace Tests\Feature;

use App\Access\AccountDeletion;
use App\Access\AccountErasure;
use App\Access\AccountLog;
use App\Access\AuditHoldArea;
use App\Access\Ident\IdentHeld;
use App\Auth\TwoFactor;
use App\Mail\AccountDeletionMail;
use App\Models\ImportRun;
use App\Models\RoleRequest;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Retention\HistoryRetention;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AuditHolds;
use EduKSX\Core\Erasure\ErasureRegister;
use EduKSX\Core\Erasure\ErasureRegisterUnavailable;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/**
 * Gesperrte Konten der Verwaltung Sek löschen oder behalten (#436, Auflagen 1339–1344). Nur erfundene Konten.
 */
final class AccountErasureTest extends TestCase
{
    use RefreshDatabase;

    private const REFERENCE = ['reference' => 'SP 2026-12'];

    private ?string $register = null;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.accounts.school_head_email' => 'schulleitung@schule.example']);
    }

    protected function tearDown(): void
    {
        if ($this->register !== null) {
            File::deleteDirectory($this->register);
        }
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $attributes */
    private function locked(string $role = 'editor', int $days = 31, array $attributes = []): User
    {
        $user = User::factory()->role($role)->withTwoFactor()->create($attributes);
        $user->forceFill(['disabled_at' => now()->subDays($days)])->save();

        return $user->refresh();
    }

    private function as(User $user): self
    {
        $this->flushSession();

        return $this->actingAs($user)->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
    }

    private function useRegister(): void
    {
        $this->register = sys_get_temp_dir().'/registry-erasure-'.Str::random(12);
        config(['eduksx.erasure.path' => $this->register, 'eduksx.erasure.key' => ErasureRegister::generateKey()]);
        ErasureRegister::initialize();
    }

    public function test_loeschen_erst_nach_der_frist(): void
    {
        $this->signIn();
        $user = $this->locked(days: 29);
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasErrors('deletion');
        $this->assertModelExists($user);
        $this->get('/admin/benutzer')->assertInertia(fn (Assert $p) => $p->where('users', fn ($users): bool => collect($users)->firstWhere('id', $user->id)['deletion_due'] === false));

        $this->travel(2)->days();
        $this->as(User::factory()->role('admin')->withTwoFactor()->create());
        $this->get('/admin/benutzer')->assertInertia(fn (Assert $p) => $p->where('users', fn ($users): bool => collect($users)->firstWhere('id', $user->id)['deletion_due'] === true));
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p
            ->where('deletion.block_reason', null)->where('deletion.second_person', false)->where('deletion.request', null));
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertRedirect('/admin/benutzer')->assertSessionHasNoErrors();
        $this->assertModelMissing($user);
        Mail::assertQueued(AccountDeletionMail::class, fn (AccountDeletionMail $m): bool => $m->kind === 'deleted' && $m->hasTo('schulleitung@schule.example'));
        Mail::assertQueuedCount(1);
    }

    public function test_entsperren_beginnt_die_frist_von_vorn(): void
    {
        $user = $this->locked();
        $user->forceFill(['disabled_at' => null])->save();
        $this->assertNull(AccountErasure::dueAt($user));
        $user->forceFill(['disabled_at' => now()])->save();
        $this->assertFalse(AccountErasure::isDue($user));
    }

    public function test_nur_mit_recht_geschaeftsnummer_und_frischem_faktor(): void
    {
        $user = $this->locked();
        $this->signIn('school_head');
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertForbidden();
        $admin = $this->signIn();
        foreach ([[], ['reference' => ''], ['reference' => 'Müller, Anna'], ['reference' => str_repeat('A', 51)]] as $data) {
            $this->post("/admin/benutzer/{$user->id}/loeschen", $data)->assertSessionHasErrors('reference');
        }
        $this->flushSession();
        $this->actingAs($admin)->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHours(2)->getTimestamp()])
            ->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertRedirect();
        $this->assertModelExists($user);
    }

    public function test_nicht_fuer_aktive_primar_und_testkonten(): void
    {
        $this->signIn();
        $active = User::factory()->role('editor')->create();
        $primary = $this->locked('primary_office', 400, ['sending_municipality_id' => SendingMunicipality::factory()->create(['name' => 'Primarschule Beispielhausen'])->id]);
        $persona = $this->locked(days: 400, attributes: ['is_test_persona' => true, 'email' => 'lea@testpersonen.registry.example']);
        foreach ([$active, $primary, $persona] as $user) {
            $this->assertNotNull(AccountErasure::blockReason($user));
            $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE);
            $this->assertModelExists($user);
        }
    }

    public function test_ohne_adresse_der_schulleitung_keine_loeschung(): void
    {
        config(['registry.accounts.school_head_email' => null]);
        $this->signIn();
        $user = $this->locked();
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasErrors('deletion');
        $this->assertModelExists($user);
    }

    public function test_geschuetztes_konto_nur_zu_zweit(): void
    {
        $first = $this->signIn();
        $second = User::factory()->role('school_head')->withTwoFactor()->create();
        $user = $this->locked('admin');

        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasNoErrors();
        $this->assertModelExists($user);
        Mail::assertQueued(AccountDeletionMail::class, fn (AccountDeletionMail $m): bool => $m->kind === 'requested');
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasErrors('deletion');
        // nicht durch die antragstellende Person
        $this->post("/admin/rollenantraege/loeschung/{$user->id}/bestaetigen");
        $this->assertModelExists($user);

        $this->as($second)->get('/admin/rollenantraege')->assertInertia(fn (Assert $p) => $p
            ->has('deletionRequests', 1)->where('deletionRequests.0.can_confirm', true)->where('deletionRequests.0.requester_name', $first->name));
        $this->post("/admin/rollenantraege/loeschung/{$user->id}/bestaetigen")->assertSessionHasNoErrors()->assertRedirect('/admin/rollenantraege');
        $this->assertModelMissing($user);
        $event = DB::table('security_events')->where('action', 'account.deletion_executed')->sole();
        $this->assertTrue(json_decode($event->details, true)['second_person']);
        $this->assertSame('SP 2026-12', $event->reason);
        $this->assertTrue(SecurityLog::verify()['valid']);
    }

    public function test_herabstufen_umgeht_die_zweite_person_nicht(): void
    {
        $this->signIn();
        $user = User::factory()->role('admin')->withTwoFactor()->create();
        $user->forceFill(['role' => 'editor'])->save();
        $this->assertFalse($user->isProtectedAccount());
        $user->forceFill(['disabled_at' => now()])->save();
        $this->travel(31)->days();
        // entsperren und erneut sperren hilft nicht
        $user->forceFill(['disabled_at' => null])->save();
        $user->forceFill(['disabled_at' => now()])->save();
        $this->travel(31)->days();
        $this->assertTrue(AccountErasure::isDue($user));
        $this->assertTrue(AccountErasure::needsSecondPerson($user));
        $this->travel(AccountErasure::PROTECTED_DAYS)->days();
        $this->assertFalse(AccountErasure::needsSecondPerson($user));

        // ein Wechsel zwischen gewöhnlichen Rollen zählt nicht
        $reader = $this->locked('reader');
        $reader->forceFill(['role' => 'editor'])->save();
        $this->assertFalse(AccountErasure::needsSecondPerson($reader));
    }

    /** Auflage 1340: Zuweisung für den Halt nach dem Sperren entziehen genügt nicht, um allein zu löschen. */
    public function test_entzogene_zuweisung_verlangt_weiter_die_zweite_person(): void
    {
        $user = $this->locked('reader');
        $other = User::factory()->role('reader')->create();
        DB::table('access_assignments')->insert([
            'id' => (string) Str::uuid7(), 'organization_id' => $user->organization_id, 'subject' => $user->id, 'function_role' => 'governance.security_officer',
            'actor' => 'person', 'scopes' => json_encode([['type' => 'organization', 'id' => $user->organization_id]]), 'state' => 'active', 'sensitive' => true, 'valid_from' => now()->subDays(90),
            'requested_by_id' => $other->id, 'decided_by_id' => $user->created_by_id ?? (string) Str::uuid7(), 'decided_at' => now()->subDays(90),
            'created_at' => now()->subDays(90), 'updated_at' => now()->subDays(90),
        ]);
        $this->assertTrue($user->isProtectedAccount());
        DB::table('access_assignments')->where('subject', $user->id)->update(['state' => 'revoked', 'ended_at' => now(), 'ended_by_id' => $other->id]);
        $this->assertTrue($user->isProtectedAccount(), 'nach dem Entzug noch 24 Stunden geschützt (1328)');
        $this->travel(25)->hours();
        $this->assertFalse($user->isProtectedAccount());
        $this->assertTrue(AccountErasure::needsSecondPerson($user));
    }

    public function test_ohne_mitteilung_keine_loeschung(): void
    {
        $this->signIn();
        $user = $this->locked();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Warteschlange nicht erreichbar'));
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertServerError();
        $this->assertModelExists($user);
        $this->assertSame(0, DB::table('security_events')->where('action', 'account.deletion_executed')->count());
    }

    /** Auflage 1342: Historie des Kontos nach 30 Tagen weg, die Kennung in anderen Einträgen und Importen sofort. */
    public function test_historie_und_importe_ohne_kennung(): void
    {
        $admin = $this->signIn();
        $user = $this->locked();
        $target = User::factory()->role('editor')->create();
        $request = new RoleRequest;
        $request->forceFill([
            'organization_id' => $target->organization_id, 'target_user_id' => $target->id, 'requested_role' => 'admin', 'previous_role' => 'editor',
            'mandate_reference' => 'SP 2026-3', 'requested_by_id' => $admin->id, 'expires_at' => now()->addDays(7),
        ])->save();
        $request->forceFill(['status' => 'approved', 'decided_by_id' => $user->id, 'decided_at' => now()])->save();
        $run = ImportRun::factory()->create(['started_by_id' => $user->id]);
        $history = fn (): string => json_encode(DB::table('data_changes')->where('subject_type', '!=', 'users')->get(), JSON_THROW_ON_ERROR);
        $this->assertStringContainsString($user->id, $history());

        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasNoErrors();
        $this->assertModelMissing($user);
        $this->assertStringNotContainsString($user->id, $history());
        $this->assertNull(DB::table('import_runs')->where('id', $run->id)->value('started_by_id'));
        $own = fn (): int => DB::table('data_changes')->where('subject_type', 'users')->where('subject_id', $user->id)->count();
        $this->assertGreaterThan(0, $own());
        $this->travel(31)->days();
        app(HistoryRetention::class)->process(CarbonImmutable::now(), true);
        $this->assertSame(0, $own());
    }

    public function test_antrag_verfaellt_und_faellt_beim_entsperren_weg(): void
    {
        $this->signIn();
        $second = User::factory()->role('school_head')->withTwoFactor()->create();
        $user = $this->locked('admin');
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasNoErrors();
        $this->travel(8)->days();
        $this->as($second)->post("/admin/rollenantraege/loeschung/{$user->id}/bestaetigen")->assertSessionHasErrors('deletion');
        $this->assertModelExists($user);

        $user->refresh()->forceFill(['disabled_at' => null])->save();
        $this->assertNull($user->refresh()->deletion_requested_at);
        $this->assertNull($user->deletion_reference);
    }

    public function test_antrag_ablehnen_und_zurueckziehen(): void
    {
        $first = $this->signIn();
        $second = User::factory()->role('school_head')->withTwoFactor()->create();
        $user = $this->locked('admin');
        foreach ([[$second, false], [$first, true]] as [$actor, $withdrawn]) {
            $this->as($first)->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasNoErrors();
            $this->as($actor)->post("/admin/rollenantraege/loeschung/{$user->id}/ablehnen")->assertSessionHasNoErrors();
            $this->assertNull($user->refresh()->deletion_requested_at);
            $this->assertSame($withdrawn, json_decode((string) DB::table('security_events')->where('action', 'account.deletion_rejected')->orderByDesc('id')->value('details'), true)['withdrawn']);
        }
        $this->assertNotNull($user->disabled_at);
    }

    public function test_antragstellende_person_muss_noch_berechtigt_sein(): void
    {
        $first = $this->signIn();
        $second = User::factory()->role('school_head')->withTwoFactor()->create();
        $user = $this->locked('admin');
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasNoErrors();
        $first->forceFill(['disabled_at' => now()])->save();
        $this->as($second)->post("/admin/rollenantraege/loeschung/{$user->id}/bestaetigen")->assertSessionHasErrors('deletion');
        $this->assertModelExists($user);
    }

    public function test_offener_antrag_auf_halt_verhindert_die_loeschung(): void
    {
        $this->signIn();
        $user = $this->locked();
        $other = User::factory()->role('reader')->create();
        DB::table(AuditHolds::TABLE)->insert([
            'id' => (string) Str::uuid7(), 'organization_id' => $user->organization_id, 'step' => 'place', 'state' => 'open', 'requested_by_id' => $other->id,
            'payload' => json_encode(['case_ref' => 'ISV-2026-1', 'kind' => 'incident', 'actor_id' => $user->id, 'review_on' => now()->addMonths(3)->toDateString()]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertTrue(AuditHoldArea::hasOpenHoldRequest($user));
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasErrors('deletion');
        $this->assertModelExists($user);
        DB::table(AuditHolds::TABLE)->delete();
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasNoErrors();
        $this->assertModelMissing($user);
    }

    public function test_nachweise_bleiben_lesbar_ohne_kennung(): void
    {
        $this->signIn();
        $this->post('/admin/benutzer', ['name' => 'Erfundene Person', 'email' => 'erfunden@schule.example', 'role' => 'editor']);
        $user = User::query()->where('email', 'erfunden@schule.example')->firstOrFail();
        $this->post("/admin/benutzer/{$user->id}/sperren", ['reason' => 'left'])->assertSessionHasNoErrors();
        $created = DB::table('security_events')->where('action', 'account.created')->sole();
        $this->assertSame($user->id, AccountLog::accountOf($created));
        // 5 Jahre, nicht 10: das Konto steht nicht als Ziel
        $this->assertNull($created->target_id);

        $this->travel(31)->days();
        $this->as(User::factory()->role('admin')->withTwoFactor()->create());
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasNoErrors();
        $this->assertModelMissing($user);
        $after = DB::table('security_events')->where('id', $created->id)->sole();
        $this->assertSame('editor', json_decode((string) $after->details, true)['role']);
        $this->assertNull(AccountLog::accountOf($after));
        $all = json_encode(DB::table('security_events')->get(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($user->id, $all);
        $this->assertTrue(SecurityLog::verify()['valid']);
    }

    public function test_person_mit_bestaetigten_antraegen_laesst_sich_loeschen(): void
    {
        $this->signIn();
        $target = User::factory()->role('editor')->create();
        $approver = $this->locked('editor');
        $request = new RoleRequest;
        $request->forceFill([
            'organization_id' => $target->organization_id, 'target_user_id' => $target->id, 'requested_role' => 'admin',
            'previous_role' => 'editor', 'mandate_reference' => 'SP 2026-3', 'status' => 'approved', 'decided_by_id' => $approver->id, 'created_at' => now()->subDays(61), 'decided_at' => now()->subDays(60), 'expires_at' => now()->subDays(54),
        ])->save();
        $this->post("/admin/benutzer/{$approver->id}/loeschen", self::REFERENCE)->assertSessionHasNoErrors();
        $this->assertModelMissing($approver);
        $row = DB::table('role_requests')->where('id', $request->id)->sole();
        $this->assertSame('approved', $row->status);
        $this->assertNull($row->decided_by_id);
        $this->assertTrue((bool) $row->decider_deleted);
    }

    public function test_gemeldete_loeschung_behalten(): void
    {
        $this->signIn();
        $user = $this->locked(days: 1);
        $this->post("/admin/benutzer/{$user->id}/behalten", self::REFERENCE + ['reason' => 'proceeding'])->assertSessionHasErrors('deletion');
        $user->forceFill(['ident_held' => IdentHeld::DELETE, 'ident_held_at' => now()])->save();
        $this->post("/admin/benutzer/{$user->id}/behalten", self::REFERENCE + ['reason' => 'proceeding'])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertNull($user->ident_held);
        $this->assertNotNull($user->disabled_at);
        // nicht, solange die Löschung beantragt ist: sonst liesse sie sich trotzdem bestätigen
        $admin = $this->locked('admin');
        $admin->forceFill(['ident_held' => IdentHeld::DELETE, 'ident_held_at' => now()])->save();
        $this->post("/admin/benutzer/{$admin->id}/loeschen", self::REFERENCE)->assertSessionHasNoErrors();
        $this->post("/admin/benutzer/{$admin->id}/behalten", self::REFERENCE + ['reason' => 'proceeding'])->assertSessionHasErrors('deletion');
        $event = DB::table('security_events')->where('action', 'account.kept')->sole();
        $this->assertSame($user->id, AccountLog::accountOf($event));
        $this->assertSame('SP 2026-12', $event->reason);
    }

    public function test_sperre_und_entsperren_fuehren_den_vermerk_nach(): void
    {
        $user = User::factory()->role('editor')->create();
        $user->forceFill(['ident_held' => IdentHeld::LOCK, 'ident_held_at' => now()])->save();
        $user->forceFill(['disabled_at' => now()])->save();
        $this->assertNull($user->refresh()->ident_held);
        $user->forceFill(['ident_held' => IdentHeld::DELETE, 'ident_held_at' => now()])->save();
        $user->forceFill(['disabled_at' => null])->save();
        $this->assertSame(IdentHeld::DELETE, $user->refresh()->ident_held);
    }

    public function test_loeschregister_loescht_nach_einer_wiederherstellung_erneut(): void
    {
        $this->useRegister();
        $this->signIn();
        $user = $this->locked();
        $other = $this->locked();
        $row = (array) DB::table('users')->where('id', $user->id)->sole();
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasNoErrors();
        $this->assertModelMissing($user);

        DB::table('users')->insert($row);   // Sicherung zurückgespielt
        ErasureRegister::apply();
        $this->assertModelMissing($user);
        $this->assertModelExists($other);
        $this->assertSame(0, AccountDeletion::reapply(['keine-uuid', $user->id]));
        $this->assertTrue(SecurityLog::verify()['valid']);
    }

    public function test_ohne_loeschregister_bleibt_alles_unveraendert(): void
    {
        $this->useRegister();
        $user = $this->locked();
        File::deleteDirectory((string) $this->register);
        File::put((string) $this->register, 'keine Ablage');
        try {
            AccountDeletion::delete($user, 'account.deletion_executed');
            $this->fail('Ohne Register darf nichts gelöscht werden.');
        } catch (ErasureRegisterUnavailable) {
            $this->assertModelExists($user);
            $this->assertSame(0, DB::table('security_events')->where('action', 'account.deletion_executed')->count());
        } finally {
            File::delete((string) $this->register);
        }
    }

    /** Update mit Bestand: offene Meldungen gehen vom Protokoll ans Konto, erledigte Sperren nicht. */
    public function test_migration_uebernimmt_offene_meldungen(): void
    {
        $migration = require database_path('migrations/2026_12_23_000300_add_deletion_to_users.php');
        $deleted = $this->locked();
        $open = User::factory()->role('admin')->create();
        $done = $this->locked();
        $again = User::factory()->role('editor')->create();
        $changed = User::factory()->role('editor')->create(['role_changed_at' => now()->subDays(10)]);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'ident_held'));
        foreach ([[$deleted, 'lock'], [$deleted, 'delete'], [$open, 'lock'], [$done, 'lock'], [$again, 'lock']] as [$user, $kind]) {
            SecurityLog::step(IdentHeld::ACTION, ['type' => 'account', 'id' => $user->id], 'denied', $user->organization_id, ['kind' => $kind]);
        }
        SecurityLog::record('account.disabled', $again->organization_id, ['user_id' => $again->id]);   // danach wieder entsperrt
        $migration->up();
        $this->assertEqualsCanonicalizing([$deleted->id => 'delete', $open->id => 'lock'], IdentHeld::open());
        $this->assertNotNull($changed->refresh()->protected_at);
    }

    /** VK14 c, Auflagen 1454 und 1495 */
    public function test_behalten_mit_grund_und_nach_12_monaten_wieder_vorgelegt(): void
    {
        $this->travelTo('2027-01-11 09:00:00');
        $this->signIn();
        $user = $this->locked(days: 40);
        $user->forceFill(['ident_held' => IdentHeld::DELETE, 'ident_held_at' => now()])->save();
        $keep = fn (array $data) => $this->post("/admin/benutzer/{$user->id}/behalten", self::REFERENCE + $data);
        $keep([])->assertSessionHasErrors('reason');
        $keep(['reason' => 'weil es so ist'])->assertSessionHasErrors('reason');
        $keep(['reason' => 'report_wrong'])->assertSessionHasNoErrors();
        $this->assertSame('report_wrong', json_decode((string) DB::table('security_events')->where('action', 'account.kept')->sole()->details, true)['ground']);

        // ein Jahr lang weder fällig gemeldet noch erneut zu behalten
        $this->travelTo('2027-12-20 09:00:00');
        $this->assertFalse(AccountErasure::isOverdue($user->refresh()));
        $this->artisan('registry:faellige-konten-melden')->expectsOutput('Keine neu gesperrten oder fälligen Konten.')->assertSuccessful();
        $this->as(User::factory()->role('admin')->withTwoFactor()->create());
        $keep(['reason' => 'proceeding'])->assertSessionHasErrors('deletion');

        $this->travelTo('2028-01-12 09:00:00');
        $this->assertTrue(AccountErasure::isOverdue($user->refresh()));
        $this->artisan('registry:faellige-konten-melden')->expectsOutput('Gemeldet: neu gesperrt 0, zu prüfen 1, überfällig 1')->assertSuccessful();
        $this->as(User::factory()->role('admin')->withTwoFactor()->create());
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('deletion.keep_reasons', array_diff_key(AccountErasure::KEEP_REASONS, ['report_wrong' => true])));
        $keep(['reason' => 'report_wrong'])->assertSessionHasErrors('reason');
        $keep(['reason' => 'legal_retention'])->assertSessionHasNoErrors();
        $this->assertFalse(AccountErasure::isOverdue($user->refresh()));
        $this->assertTrue($user->ident_kept_at?->isSameDay(now()));
        $this->assertSame('legal_retention', $user->ident_kept_reason);
        $this->assertSame(2, DB::table('security_events')->where('action', 'account.kept')->count());
        $user->forceFill(['disabled_at' => null])->save();
        $this->assertNull($user->refresh()->ident_kept_reason);
    }

    /** KONZEPT-ROLLEN GR7, Auflage 1453 */
    public function test_konto_einer_lernenden_person_ohne_wartezeit_aber_zu_zweit(): void
    {
        $actor = $this->signIn();
        $own = $this->locked(days: 1);
        $this->post("/admin/benutzer/{$own->id}/loeschen", self::REFERENCE + ['learner' => true])->assertSessionHasErrors('deletion');   // von der Schule angelegt
        $user = $this->locked(days: 1);
        DB::table('users')->where('id', $user->id)->update(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'ident_only_at' => now()->subDays(3)]);   // aus Ident entstanden
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE)->assertSessionHasErrors('deletion');
        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE + ['learner' => true])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->deletion_learner);
        Mail::assertQueued(AccountDeletionMail::class, fn (AccountDeletionMail $mail): bool => $mail->kind === 'requested_learner');
        $this->post("/admin/rollenantraege/loeschung/{$user->id}/bestaetigen")->assertSessionHasErrors('deletion');   // nie allein
        $this->assertModelExists($user);

        // zurückgezogen: die Wartezeit gilt wieder
        $this->post("/admin/rollenantraege/loeschung/{$user->id}/ablehnen")->assertSessionHasNoErrors();
        $this->assertFalse($user->refresh()->deletion_learner);
        $this->assertNotNull(AccountErasure::blockReason($user));

        $this->post("/admin/benutzer/{$user->id}/loeschen", self::REFERENCE + ['learner' => true])->assertSessionHasNoErrors();
        // verfallen: gilt nicht mehr, auch nicht für die zweite Person
        $this->assertNotNull($this->travel(8)->days(fn () => AccountErasure::blockReason($user->refresh())));
        $second = User::factory()->role('admin')->withTwoFactor()->create();
        $this->travel(1)->minutes();
        $this->as($second)->post("/admin/rollenantraege/loeschung/{$user->id}/bestaetigen")->assertSessionHasNoErrors();
        $this->assertModelMissing($user);
        $this->assertTrue(json_decode((string) DB::table('security_events')->where('action', 'account.deletion_executed')->sole()->details, true)['without_waiting']);
        $this->assertNotSame($actor->id, $second->id);
        Mail::assertQueued(AccountDeletionMail::class, fn (AccountDeletionMail $mail): bool => $mail->kind === 'deleted_learner');
    }

    public function test_verfallene_antraege_bleiben_nicht_am_konto(): void
    {
        $actor = $this->signIn();
        $values = ['deletion_requested_by_id' => $actor->id, 'deletion_reference' => 'SP 2026-12'];
        $open = $this->locked('admin');
        $open->forceFill($values + ['deletion_requested_at' => now()->subDays(6)])->save();
        $expired = $this->locked();
        $expired->forceFill($values + ['deletion_requested_at' => now()->subDays(7), 'deletion_learner' => true])->save();
        $this->assertSame(1, AccountErasure::forgetExpiredRequests());
        $this->assertNotNull($open->refresh()->deletion_requested_at);
        $this->assertSame([null, null, null, false], [$expired->refresh()->deletion_requested_at, $expired->deletion_requested_by_id, $expired->deletion_reference, $expired->deletion_learner]);
    }
}
