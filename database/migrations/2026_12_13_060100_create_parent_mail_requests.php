<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| PDF des Zuteilungsentscheids per E-Mail an die Eltern (#205, Paket Z6 aus #189, Entscheid D6, Auflagen 623–630):
| Vermerk «Eltern wünschen Mail» je Kind und Dokument (ze1, ze2), erfasst von der Klassenlehrperson im Gespräch.
| Nur wann (requested_at) und von wem (transition_teacher_id, nullOnDelete) sowie wann zuletzt gesendet
| (last_sent_at); kein Passwort, keine Adresse, kein Inhalt. Eine Zeile je Kind und Dokument.
| Fremdschlüssel zusammengesetzt auf transition_students mit «cascade»: gelöscht mit dem Kind bzw. der Einschulung;
| «nicht eintretend» löscht sofort (NotEnteringService).
|
| down() bricht ab, sobald Vermerke bestehen (sonst gingen sie verloren).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parent_mail_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->string('document', 8);
            $t->timestamp('requested_at');
            $t->uuid('transition_teacher_id')->nullable();
            $t->timestamp('last_sent_at')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'parent_mail_requests_org_id_unique');
            $t->unique(['organization_id', 'transition_student_id', 'document'], 'parent_mail_requests_student_unique');
            $t->foreign(['organization_id', 'transition_student_id'], 'parent_mail_requests_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->index('transition_teacher_id', 'parent_mail_requests_teacher_index');
            $t->foreign('transition_teacher_id', 'parent_mail_requests_teacher_fk')
                ->references('id')->on('transition_teachers')->nullOnDelete();
        });
        StrictSchema::harden('parent_mail_requests', [
            'parent_mail_requests_document_check' => '"document" in (\'ze1\', \'ze2\')',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('parent_mail_requests') && DB::table('parent_mail_requests')->exists()) {
            throw new RuntimeException('Es bestehen Vermerke «Eltern wünschen Mail». Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('parent_mail_requests');
    }
};
