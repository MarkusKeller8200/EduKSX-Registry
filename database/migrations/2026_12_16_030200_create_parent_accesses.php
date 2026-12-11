<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Elternzugang ohne Konto (#224, Paket E1, Entscheid U55, Auflagen 730–750): ein Zugang je Kind und
| erziehungsberechtigte Person. Gespeichert werden nur Hashes und Zeitpunkte:
|
| - email_hash: HMAC-SHA256 (App-Schlüssel) der Adresse, für die eine Bestätigung angefordert wurde; die Adresse selbst
|   steht nur bei der Person (transition_guardians.email). Ändert sich die Adresse, passt der Hash nicht mehr und die
|   Adresse gilt als unbestätigt (E1a). email_confirmed_at: Zeitpunkt der Bestätigung per Knopf.
| - confirm_token_hash / link_token_hash: SHA-256 der Tokens (256 Bit, nur im URL-Fragment der Mail), mit Ablauf.
| - code_hash: HMAC des Papiercodes (Entscheid F5: nur Hash; Nachdruck = neuer Code, alter Brief ungültig). Kein Code
|   im Klartext und nicht verschlüsselt.
| - failed_attempts / locked_at: Sperre nach 10 Fehlversuchen; revoked_at: Widerruf; session_version: erhöht beim
|   Widerruf, Sperren und neuen Code (laufende Sitzungen enden sofort).
| - no_access_at: Vermerk «kein Elternzugang» je Person, ohne Grund (Auflage 739).
| - personal_data_confirmed_at, invited_at, invited_for: für E2 («Angaben stimmen») und E3 (Einladung), hier nur angelegt.
|
| Fremdschlüssel (organization_id, transition_student_id, transition_guardian_id) → transition_guardians «cascade»:
| gelöscht mit der Person, dem Kind bzw. der Einschulung; «nicht eintretend» und der Abschluss der Einschulung löschen
| zusätzlich ausdrücklich (Auflage 744). Keine Adresse, keine IP, kein User-Agent.
|
| down() bricht ab, sobald Zugänge bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parent_accesses', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->uuid('transition_guardian_id');
            $t->string('email_hash', 64)->nullable();
            $t->timestamp('email_confirmed_at')->nullable();
            $t->string('confirm_token_hash', 64)->nullable();
            $t->timestamp('confirm_expires_at')->nullable();
            $t->timestamp('confirm_sent_at')->nullable();
            $t->string('link_token_hash', 64)->nullable();
            $t->timestamp('link_expires_at')->nullable();
            $t->timestamp('link_sent_at')->nullable();
            $t->string('code_hash', 64)->nullable();
            $t->timestamp('code_issued_at')->nullable();
            $t->integer('failed_attempts')->default(0);
            $t->timestamp('locked_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->integer('session_version')->default(0);
            $t->timestamp('no_access_at')->nullable();
            $t->timestamp('personal_data_confirmed_at')->nullable();
            $t->timestamp('invited_at')->nullable();
            $t->timestamp('invited_for')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'parent_accesses_org_id_unique');
            // je Person höchstens ein Zugang; deckt den Fremdschlüssel nicht ab (andere Spaltenfolge), darum unten ein Index
            $t->unique(['organization_id', 'transition_guardian_id'], 'parent_accesses_guardian_unique');
            $t->unique('confirm_token_hash', 'parent_accesses_confirm_token_unique');
            $t->unique('link_token_hash', 'parent_accesses_link_token_unique');
            $t->index(['organization_id', 'transition_student_id', 'transition_guardian_id'], 'parent_accesses_student_guardian_index');
            $t->foreign(['organization_id', 'transition_student_id', 'transition_guardian_id'], 'parent_accesses_guardian_fk')
                ->references(['organization_id', 'transition_student_id', 'id'])->on('transition_guardians')->cascadeOnDelete();
        });
        StrictSchema::harden('parent_accesses', [
            'parent_accesses_email_hash_check' => '"email_hash" is null or length("email_hash") = 64',
            'parent_accesses_confirm_token_check' => '"confirm_token_hash" is null or length("confirm_token_hash") = 64',
            'parent_accesses_link_token_check' => '"link_token_hash" is null or length("link_token_hash") = 64',
            'parent_accesses_code_hash_check' => '"code_hash" is null or length("code_hash") = 64',
            'parent_accesses_failed_attempts_check' => '"failed_attempts" >= 0',
            'parent_accesses_session_version_check' => '"session_version" >= 0',
            'parent_accesses_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('parent_accesses') && DB::table('parent_accesses')->exists()) {
            throw new RuntimeException('Es bestehen Elternzugänge. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('parent_accesses');
    }
};
