<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Konten aus EduKSX-Ident ohne eigenes Passwort (#432, docs/plan/PLAN-432-C2-NEUE-KONTEN-2026-12.md N4, N13). Additiv:
| - users.ident_only_at: angelegt bei der ersten Anmeldung über Ident; nie zusammen mit einem eigenen zweiten Faktor;
| - users.lock_reason: weshalb die Registry das Konto selbst gesperrt hat; leer = von der Schule oder von Ident gesperrt.
|   Gilt nur bei gesperrtem Konto; die Datenbank verlangt es nicht, damit ein früherer Code entsperren kann.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->timestamp('ident_only_at')->nullable();
            $t->string('lock_reason', 20)->nullable();
        }, [
            'ident_only_at' => ['users_ident_only_check', '"ident_only_at" is null or ("two_factor_secret" is null and "two_factor_confirmed_at" is null and "two_factor_recovery_codes" is null and "two_factor_last_step" is null and "emergency_no" is null and "sending_municipality_id" is null and not "is_test_persona")'],
            'lock_reason' => ['users_lock_reason_check', '"lock_reason" is null or "lock_reason" in (\'role_ended\', \'unused\')'],
        ]);
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('ident_only_at')->exists()) {
            throw new RuntimeException('Es bestehen Konten ohne eigenes Passwort; zuerst mit registry:ident-konto-umstellen umstellen.');
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ident_only_at'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('lock_reason'));
    }
};
