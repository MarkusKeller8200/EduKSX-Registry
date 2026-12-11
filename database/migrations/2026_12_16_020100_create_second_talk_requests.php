<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Anfrage der Klassenlehrperson für ein Zweitgespräch (#229, Kontrollpunkte 22 und 23, Auflagen 715–722): eine Anfrage je
| Kind mit ZE1 «nicht einverstanden». Die Weiterleitung an die zuständige Schulleitung des Sek-Schulhauses ergibt sich
| jedes Mal neu aus Einteilung bzw. Regel (#221, #223), darum kein Bezug auf ein Schulhaus (und keine Abhängigkeit von
| secondary_school_houses beim Rückbau).
|
| - message verschlüsselt (Freitext, höchstens 1000 Zeichen, Hinweis «nur Nötiges» in der Oberfläche)
| - done_at: «erledigt» durch Schulleitung bzw. Verwaltung Sek; «geplant» ergibt sich aus der Planung (second_talk_plans)
| - Kind «cascade» (gelöscht mit dem Kind), «nicht eintretend» löscht sofort (NotEnteringService, U31)
|
| down() bricht ab, sobald Anfragen bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('second_talk_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('transition_student_id');
            // verschlüsselt
            $t->text('message');
            $t->timestamp('requested_at');
            $t->timestamp('notified_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'second_talk_requests_org_id_unique');
            $t->unique(['organization_id', 'transition_student_id'], 'second_talk_requests_student_unique');
            $t->index(['organization_id', 'transition_round_id'], 'second_talk_requests_round_index');
            $t->foreign(['organization_id', 'transition_student_id'], 'second_talk_requests_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_round_id'], 'second_talk_requests_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
        });
        StrictSchema::harden('second_talk_requests', [
            'second_talk_requests_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('second_talk_requests') && DB::table('second_talk_requests')->exists()) {
            throw new RuntimeException('Es bestehen Anfragen für Zweitgespräche. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('second_talk_requests');
    }
};
