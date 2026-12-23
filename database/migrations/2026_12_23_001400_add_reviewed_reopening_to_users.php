<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Randfälle beim Öffnen gesperrter Konten (#484, KONZEPT-ROLLEN GR11, EduKSX-Architektur #401 und #403):
| - users.ident_reviewed_reopening: Auch das Öffnen nach Prüfung ist gebraucht (zweite Stufe des Merkmals);
| - users.reopening_requested_at, reopening_requested_by_id, reopening_reason: offener Antrag darauf, den eine zweite Person bestätigt;
| - users.ident_kept_at: nach einer Löschmeldung aus Ident behalten; Öffnen beginnt eine Frist. Leer nach dem Öffnen;
| - users.ident_login_paused_days, ident_login_paused_on: wie lange die Frist zur Anmeldung ruhte, weil die Anmeldung über Ident für
|   alle ausfiel, und der letzte gezählte Tag eines laufenden Ausfalls.
| Keine neuen Personendaten: Zeitpunkte, Zahl, Grund aus fester Liste und Konto-ID.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->boolean('ident_reviewed_reopening')->default(false);
            $t->timestamp('reopening_requested_at')->nullable();
            $t->uuid('reopening_requested_by_id')->nullable();
            $t->string('reopening_reason', 20)->nullable();
            $t->timestamp('ident_kept_at')->nullable();
            $t->unsignedSmallInteger('ident_login_paused_days')->default(0);
            $t->date('ident_login_paused_on')->nullable();
            $t->index('reopening_requested_by_id', 'users_reopening_requested_by_index');
        }, [
            'reopening_requested_at' => ['users_reopening_locked_check', '"reopening_requested_at" is null or "disabled_at" is not null'],
            'reopening_requested_by_id' => ['users_reopening_requested_by_check', '"reopening_requested_by_id" is null or ("reopening_requested_by_id" <> "id" and "reopening_requested_at" is not null)'],
            'reopening_reason' => ['users_reopening_reason_check', '("reopening_reason" is null) = ("reopening_requested_at" is null) and ("reopening_reason" is null or "reopening_reason" in (\'link_missing\', \'locked_by_school\'))'],
        ], [
            'reopening_requested_by_id' => ['users', 'set null'],
        ]);
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('reopening_requested_at')->orWhere('ident_reviewed_reopening', true)->exists()) {
            throw new RuntimeException('Es bestehen Anträge oder Nachweise zum Öffnen nach Prüfung; Rückgängig machen würde sie verlieren.');
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropIndex('users_reopening_requested_by_index'));
        // zuerst die Spalten, deren CHECK auf eine andere verweist (SQLite)
        foreach (['reopening_reason', 'reopening_requested_by_id', 'reopening_requested_at', 'ident_login_paused_on', 'ident_login_paused_days', 'ident_kept_at', 'ident_reviewed_reopening'] as $column) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn($column));
        }
    }
};
