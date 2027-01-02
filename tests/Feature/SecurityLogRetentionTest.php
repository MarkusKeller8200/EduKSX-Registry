<?php

namespace Tests\Feature;

use App\Access\AccountDeletion;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Security\SecurityRetention;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Sicherheitsprotokoll auf dem Stand von Core 0.9 (#410, Auflagen 1284, 1285): Migrationen, Fristen, Kontolöschung. */
final class SecurityLogRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function migrate(string $name): void
    {
        $migration = require database_path('migrations/'.$name.'.php');
        assert($migration instanceof Migration && method_exists($migration, 'up'));
        $migration->up();
    }

    public function test_bestehende_instanz_mit_core_0_10_erhaelt_die_fehlenden_migrationen(): void
    {
        // Stand vor #410: Tabelle und leerbare Angabe, sonst nichts
        foreach (['security_hold_requests', 'security_hold_entries', 'security_holds', 'security_target_ends', 'security_events'] as $table) {
            Schema::drop($table);
        }
        $this->migrate('2026_11_26_000200_create_security_events_table');
        $this->migrate('2026_12_19_000100_add_erasable_to_security_events');
        $this->assertFalse(Schema::hasColumn('security_events', 'erased_at'));
        SecurityLog::record('login.succeeded', Organization::id(), ['count' => 1], null, new Actor('user', '01937a00-0000-7000-8000-0000000000aa'));
        SecurityLog::record('roles.changed', Organization::id(), ['from' => 'reader', 'to' => 'editor'], 'GV 2026-1');
        $before = SecurityLog::verify();
        $this->assertTrue($before['valid']);
        $rows = DB::table('security_events')->orderBy('id')->get(['id', 'event_id', 'hash', 'previous_hash', 'details'])->all();

        $this->migrate('2026_12_18_000500_add_target_and_result_to_security_events');
        $this->migrate('2026_12_18_000800_add_retention_to_security_events');
        $this->migrate('2026_12_18_000900_create_security_hold_requests_table');
        $this->migrate('2026_12_22_000100_add_clear_erasable_to_security_hold_entries');
        $this->migrate('2026_12_22_000100_add_clear_erasable_to_security_hold_entries');   // zweiter Lauf ohne Wirkung
        // Core 0.11 (#420)
        $this->migrate('2026_12_21_000200_add_ref_salts_to_security_events');
        $this->migrate('2026_12_22_000100_complete_security_log_columns');

        $this->assertTrue(Schema::hasColumns('security_events', ['actor_salt', 'target_salt', 'erased_at', 'hash_version']));
        $this->assertTrue(Schema::hasIndex('security_events', 'security_events_target_index'));
        $this->assertTrue(Schema::hasColumn('security_hold_entries', 'clear_erasable'));
        $this->assertTrue(Schema::hasTable('security_hold_requests'));
        $this->assertEquals($rows, DB::table('security_events')->orderBy('id')->get(['id', 'event_id', 'hash', 'previous_hash', 'details'])->all());
        $this->assertSame($before, SecurityLog::verify());

        SecurityLog::step('login.failed', ['type' => 'account', 'id' => 'x1'], 'denied', Organization::id());
        $after = SecurityLog::verify();
        $this->assertTrue($after['valid']);
        $this->assertSame(3, $after['entries']);
    }

    /** Core #404, #420: Wer die Migrationen in anderer Reihenfolge ausgeführt hat, erhält fehlende Spalten und den Index nachträglich. */
    public function test_abschlussmigration_schliesst_luecken_einer_anderen_reihenfolge(): void
    {
        Schema::table('security_hold_entries', fn (Blueprint $t) => $t->dropColumn('clear_erasable'));
        Schema::table('security_events', fn (Blueprint $t) => $t->dropIndex('security_events_target_index'));

        $this->migrate('2026_12_22_000100_complete_security_log_columns');

        $this->assertTrue(Schema::hasColumn('security_hold_entries', 'clear_erasable'));
        $this->assertTrue(Schema::hasIndex('security_events', 'security_events_target_index'));
        $this->assertTrue(SecurityLog::verify()['valid']);
    }

    public function test_frist_je_aktion(): void
    {
        $long = [
            'delivery_reviews.requested', 'delivery_reviews.approved', 'delivery_reviews.rejected', 'delivery_reviews.expired', 'delivery_reviews.ended',
            'roles.requested', 'roles.approved', 'roles.changed', 'roles.rejected', 'roles.request_expired',
            'account.created', 'account.disabled', 'account.enabled',
            'account.deletion_requested', 'account.deletion_executed', 'account.deletion_rejected', 'account.kept', 'account.reopening_requested', 'account.reopening_rejected',
            'subject_access.role_granted', 'subject_access.role_revoked',
            'primary_staff.admin_granted', 'primary_staff.admin_revoked', 'primary_staff.confirmed', 'primary_staff.rejected',
        ];
        $short = [
            'login.succeeded', 'login.failed', 'account.email_changed', 'password.reset', 'mfa.reset',
            'primary_staff.created', 'primary_staff.updated', 'primary_staff.expired', 'primary_staff.password_reset',
            'subject_access.exported', 'transition_students.exported', 'transition_students.escola_file_exported', 'signed_decisions.exported',
            'student_lists.read', 'student_lists.exported', 'delivery_lists.students_read', 'delivery_lists.staff_read', 'municipality_staff.listed', 'municipality_staff.exported',
            'placement_decisions.read', 'social_security_numbers.read', 'special_needs.read', 'special_details.read',
            'class_assignments.read', 'career_events.read', 'career_measures.read',
            'student.not_entering', 'retention.run', 'settings.updated', 'system.sessions_ended',
        ];
        foreach ($long as $action) {
            $this->assertSame(1825, SecurityRetention::days(SecurityRetention::category($action)), $action);
        }
        foreach ($short as $action) {
            $this->assertSame(365, SecurityRetention::days(SecurityRetention::category($action)), $action);
        }
    }

    public function test_loeschlauf_leert_nach_einem_bzw_fuenf_jahren(): void
    {
        $this->travelTo('2027-01-10 12:00:00');
        SecurityLog::record('subject_access.role_granted', Organization::id(), ['role' => 'admin']);
        SecurityLog::record('placement_decisions.read', Organization::id(), ['count' => 3]);

        $this->travelTo('2028-01-12 12:00:00');
        $this->assertSame(1, SecurityLog::prune());
        $this->assertTrue(DB::table('security_events')->where('action', 'subject_access.role_granted')->exists());
        $this->assertFalse(DB::table('security_events')->where('action', 'placement_decisions.read')->exists());
        $this->assertSame(1, DB::table('security_events')->whereNotNull('erased_at')->count(), 'leere Hülle');
        $this->assertTrue(SecurityLog::verify()['valid']);

        $this->travelTo('2032-01-12 12:00:00');
        SecurityLog::prune();
        $this->assertFalse(DB::table('security_events')->where('action', 'subject_access.role_granted')->exists());
        $this->assertTrue(SecurityLog::verify()['valid']);
    }

    public function test_kontoloeschung_entfernt_die_kennung(): void
    {
        $municipality = SendingMunicipality::factory()->create();
        $user = User::factory()->make(['role' => 'primary_office']);
        $user->forceFill(['sending_municipality_id' => $municipality->id])->save();
        SecurityLog::record('login.succeeded', Organization::id(), [], null, new Actor('user', $user->id));
        SecurityLog::record('primary_staff.admin_revoked', Organization::id(), ['user_id' => $user->id]);
        SecurityLog::record('login.failed', Organization::id(), ['step' => 'password']);
        $this->assertNotNull(DB::table('security_events')->where('action', 'login.succeeded')->value('actor_salt'));

        AccountDeletion::delete($user, 'primary_staff.rejected', ['municipality_id' => $municipality->id]);

        $this->assertNull(User::query()->find($user->id));
        foreach (['security_events', 'security_target_ends'] as $table) {
            $this->assertStringNotContainsString($user->id, (string) json_encode(DB::table($table)->get()), $table);
        }
        $proof = DB::table('security_events')->where('action', 'primary_staff.rejected')->sole();
        $this->assertNotNull($proof->target_ref);
        // ohne Salz lässt sich das Pseudonym nicht mehr nachrechnen (#420, Core E104)
        $this->assertNull($proof->target_salt);
        $this->assertSame(['municipality_id' => $municipality->id], json_decode((string) $proof->details, true));
        $this->assertTrue(DB::table('security_events')->where('action', 'login.succeeded')->exists(), 'Eintrag bleibt ohne Bezug');
        $check = SecurityLog::verify();
        $this->assertTrue($check['valid']);
        $this->assertSame(1, $check['erased'], 'nur der Eintrag mit der Kennung in den Angaben');
    }
}
