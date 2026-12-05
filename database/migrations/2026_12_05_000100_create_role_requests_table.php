<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Anträge für sensible Rollen (school_head, special_needs) nach dem Vier-Augen-Prinzip (#43, KONZEPT-ADMIN AD6,
| KONZEPT-UEBERTRITT U32, Auflage 84). Additiv (Ausnahme A5 gilt nicht mehr für bestehende Tabellen):
| - users erhält den eindeutigen Schlüssel (organization_id, id) für zusammengesetzte Fremdschlüssel;
| - role_requests: Antrag mit Auftragsreferenz, Antragsteller ≠ Bestätiger ≠ Zielperson (CHECK), Verfall nach 7 Tagen.
| Keine Personendaten ausser den Konto-IDs; die Auftragsreferenz ist eine Geschäftsnummer, kein Freitext über Personen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->unique(['organization_id', 'id'], 'users_org_id_unique');
        });

        Schema::create('role_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('target_user_id');
            $t->string('requested_role', 20);
            $t->string('previous_role', 20);
            $t->string('mandate_reference', 100);
            $t->uuid('requested_by_id');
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
            $t->foreign(['organization_id', 'requested_by_id'], 'role_requests_requested_by_fk')
                ->references(['organization_id', 'id'])->on('users');
            $t->foreign(['organization_id', 'decided_by_id'], 'role_requests_decided_by_fk')
                ->references(['organization_id', 'id'])->on('users');
        });
        StrictSchema::harden('role_requests', [
            'role_requests_role_check' => '"requested_role" in (\'school_head\', \'special_needs\')',
            'role_requests_previous_role_check' => '"previous_role" in (\'admin\', \'editor\', \'reader\', \'school_head\', \'special_needs\')',
            'role_requests_status_check' => '"status" in (\'pending\', \'approved\', \'rejected\', \'expired\')',
            'role_requests_reference_check' => 'length("mandate_reference") between 3 and 100',
            'role_requests_requester_check' => '"requested_by_id" <> "target_user_id"',
            'role_requests_decider_check' => '"decided_by_id" is null or ("decided_by_id" <> "requested_by_id" and "decided_by_id" <> "target_user_id")',
            'role_requests_decided_check' => '("status" = \'pending\') = ("decided_at" is null)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('role_requests');
        Schema::table('users', function (Blueprint $t): void {
            $t->dropUnique('users_org_id_unique');
        });
    }
};
