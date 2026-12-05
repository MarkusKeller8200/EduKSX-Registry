<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Anträge für Rollen mit erweiterten Rechten (admin, school_head, special_needs) nach dem Vier-Augen-Prinzip (#43,
| KONZEPT-ADMIN AD6, KONZEPT-UEBERTRITT U32, Auflagen 84, 85). Additiv (Ausnahme A5 gilt nicht mehr für bestehende
| Tabellen):
| - users erhält den eindeutigen Schlüssel (organization_id, id) für zusammengesetzte Fremdschlüssel sowie
|   created_by_id (wer das Konto angelegt hat; bei Löschung NULL), role_changed_at (letzter Rollenwechsel) und
|   protected_until (Schutz nach dem Entzug einer geschützten Rolle);
| - role_requests: Antrag mit Auftragsreferenz, Antragsteller ≠ Bestätiger ≠ Zielperson (CHECK), höchstens ein offener
|   Antrag je Zielperson (teilweiser Index), Verfall nach 7 Tagen. Antragsteller und Bestätiger als einfacher
|   Fremdschlüssel mit ON DELETE SET NULL (ein zusammengesetzter Schlüssel würde auch organization_id leeren).
| Keine Personendaten ausser den Konto-IDs; die Auftragsreferenz ist eine Geschäftsnummer, kein Freitext über Personen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->unique(['organization_id', 'id'], 'users_org_id_unique');
            $t->uuid('created_by_id')->nullable();
            $t->timestamp('role_changed_at')->nullable();
            $t->timestamp('protected_until')->nullable();
            $t->index('created_by_id', 'users_created_by_index');
        }, [
            'created_by_id' => ['users_created_by_check', '"created_by_id" is null or "created_by_id" <> "id"'],
        ], [
            'created_by_id' => ['users', 'set null'],
        ]);

        Schema::create('role_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('target_user_id');
            $t->string('requested_role', 20);
            $t->string('previous_role', 20);
            $t->string('mandate_reference', 50);
            $t->uuid('requested_by_id')->nullable();
            $t->string('status', 10)->default('pending');
            $t->uuid('decided_by_id')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('expires_at');
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'role_requests_org_id_unique');
            $t->index(['organization_id', 'target_user_id', 'status'], 'role_requests_target_index');
            $t->index(['organization_id', 'requested_by_id'], 'role_requests_requested_by_index');
            $t->index(['organization_id', 'decided_by_id'], 'role_requests_decided_by_index');
            $t->foreign(['organization_id', 'target_user_id'], 'role_requests_target_fk')
                ->references(['organization_id', 'id'])->on('users')->cascadeOnDelete();
            $t->foreign('requested_by_id', 'role_requests_requested_by_fk')->references('id')->on('users')->nullOnDelete();
            $t->foreign('decided_by_id', 'role_requests_decided_by_fk')->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('role_requests', [
            'role_requests_role_check' => '"requested_role" in (\'admin\', \'school_head\', \'special_needs\')',
            'role_requests_previous_role_check' => '"previous_role" in (\'admin\', \'editor\', \'reader\', \'school_head\', \'special_needs\')',
            'role_requests_status_check' => '"status" in (\'pending\', \'approved\', \'rejected\', \'expired\')',
            'role_requests_reference_check' => 'length("mandate_reference") between 1 and 50',
            'role_requests_requester_check' => '"requested_by_id" <> "target_user_id"',
            'role_requests_decider_check' => '"decided_by_id" is null or ("decided_by_id" <> "requested_by_id" and "decided_by_id" <> "target_user_id")',
            'role_requests_decided_check' => '("status" = \'pending\') = ("decided_at" is null)',
            // bestätigt nur mit bestätigender Person; Folge: ein Konto, das bestätigt hat, lässt sich erst löschen,
            // wenn der Löschjob den Antrag entfernt hat (1 Jahr nach Entscheid)
            'role_requests_approved_check' => '"status" <> \'approved\' or "decided_by_id" is not null',
            'role_requests_expires_check' => '"created_at" is null or "expires_at" > "created_at"',
        ]);
        // höchstens ein offener Antrag je Zielperson (teilweiser Index: gleiche Schreibweise in SQLite und PostgreSQL)
        DB::statement('create unique index "role_requests_pending_unique" on "role_requests" ("organization_id", "target_user_id") where "status" = \'pending\'');
    }

    public function down(): void
    {
        Schema::dropIfExists('role_requests');
        Schema::table('users', function (Blueprint $t): void {
            $t->dropIndex('users_created_by_index');
            $t->dropColumn(['created_by_id', 'role_changed_at', 'protected_until']);
            $t->dropUnique('users_org_id_unique');
        });
    }
};
