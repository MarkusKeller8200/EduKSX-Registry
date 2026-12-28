<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Einladung einer zweiten erziehungsberechtigten Person durch die erste (#846, U122, Auflagen 2217–2221).
|
| - person: Vorname, Name und E-Mail-Adresse, wie die einladende Person sie eingegeben hat (verschlüsselt), nur solange offen.
| - token_hash: SHA-256 des Links in der Mail; code: verschlüsselt, weil der Elternzugang ihn der einladenden Person zeigt. Beide nur
|   solange offen, zusammen mit person geleert.
| - Was die eingeladene Person einträgt, steht nicht hier, sondern als Meldung in parent_report_items (Ziel second_guardian, ohne Zugang).
| - parent_access_id: wer eingeladen hat; mit dem Zugang gelöscht, ebenso mit dem Kind und der Einschulung.
|
| Höchstens eine offene Einladung je Kind (Teil-UNIQUE). down() bricht ab, solange Einladungen bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parent_person_invitations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('transition_student_id');
            $t->uuid('parent_access_id');
            $t->string('status', 10)->default('open');
            $t->text('person')->nullable();
            $t->string('token_hash', 64)->nullable();
            $t->text('code')->nullable();
            $t->integer('failed_attempts')->default(0);
            $t->integer('code_mails')->default(0);
            $t->timestamp('expires_at');
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'parent_person_invitations_org_id_unique');
            $t->unique('token_hash', 'parent_person_invitations_token_unique');
            $t->index(['organization_id', 'transition_round_id'], 'parent_person_invitations_round_index');
            $t->index(['organization_id', 'transition_student_id'], 'parent_person_invitations_student_index');
            $t->index('parent_access_id', 'parent_person_invitations_access_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'parent_person_invitations_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_student_id'], 'parent_person_invitations_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign('parent_access_id', 'parent_person_invitations_access_fk')->references('id')->on('parent_accesses')->cascadeOnDelete();
        });
        StrictSchema::harden('parent_person_invitations', [
            'parent_person_invitations_status_check' => '"status" in (\'open\', \'submitted\', \'withdrawn\', \'expired\')',
            // offen: Person, Link und Code vorhanden; beendet: alles geleert, Zeitpunkt gesetzt
            'parent_person_invitations_open_check' => '("status" = \'open\' and "person" is not null and "token_hash" is not null and "code" is not null and "closed_at" is null) or ("status" <> \'open\' and "person" is null and "token_hash" is null and "code" is null and "closed_at" is not null)',
            'parent_person_invitations_attempts_check' => '"failed_attempts" >= 0 and "code_mails" >= 0',
        ]);
        DB::statement('create unique index "parent_person_invitations_one_open_unique" on "parent_person_invitations" ("organization_id", "transition_student_id") where "status" = \'open\'');
    }

    public function down(): void
    {
        if (Schema::hasTable('parent_person_invitations') && DB::table('parent_person_invitations')->exists()) {
            throw new RuntimeException('Es bestehen Einladungen von zweiten erziehungsberechtigten Personen. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('parent_person_invitations');
    }
};
