<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Gespräche planen (#198, Paket Z3 aus #189): Termin des Zuteilungsgesprächs (ZE1) mit Eltern und Kind, geplant durch
| die Klassenlehrperson der eigenen Klasse. Eine Zeile je Kind (unique zusammengesetzt mit organization_id), nur Datum
| mit Zeit und Ort, kein Freitext zum Inhalt. Getrennt von der ZE2-Planung second_talk_plans (Auflage 604).
| Fremdschlüssel zusammengesetzt auf transition_students mit «cascade»: gelöscht mit dem Kind bzw. der Einschulung;
| «nicht eintretend» löscht sofort (NotEnteringService, Auflage 603).
|
| down() bricht ab, sobald Termine bestehen (sonst gingen sie verloren).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_appointments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            // Europe/Zurich wie alle Zeitstempel
            $t->timestamp('scheduled_at');
            $t->string('place', 200)->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'conversation_appointments_org_id_unique');
            $t->unique(['organization_id', 'transition_student_id'], 'conversation_appointments_student_unique');
            $t->foreign(['organization_id', 'transition_student_id'], 'conversation_appointments_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
        });
        StrictSchema::harden('conversation_appointments', [
            'conversation_appointments_place_check' => '"place" is null or length("place") between 1 and 200',
            'conversation_appointments_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('conversation_appointments') && DB::table('conversation_appointments')->exists()) {
            throw new RuntimeException('Es bestehen geplante Gespräche. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('conversation_appointments');
    }
};
