<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Anhörung vor der Schulpflege (#203, Paket Z8 aus #189, Entscheid U45, Datenschutz-Auflagen 637–639): je Kind mit
| Stufe 3 (an die Schulpflege überwiesen) ein Gesprächstermin mit den Eltern, dazu Schulleitung Sek und Lehrperson Sek
| als Eingeladene. Eine Zeile je Kind (unique zusammengesetzt mit organization_id), Fremdschlüssel zusammengesetzt auf
| transition_students mit «cascade»: gelöscht mit dem Kind bzw. der Einschulung; «nicht eintretend» löscht sofort
| (NotEnteringService). Die Stufe 3 selbst lässt sich nicht entfernen (Wiederöffnen gesperrt, #66 Plan P8).
|
| - school_head_email und secondary_teacher_email verschlüsselt (kein CHECK auf verschlüsselten Spalten)
| - Lehrperson Sek freiwillig: Name und Adresse nur gemeinsam
| - notified_at/notified_version: Zeitpunkt und lock_version der letzten Einladung («Termin seither geändert»)
|
| down() bricht ab, sobald Anhörungstermine bestehen (sonst gingen sie verloren).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('board_hearings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            // Europe/Zurich wie alle Zeitstempel
            $t->timestamp('scheduled_at');
            $t->string('place', 200)->nullable();
            $t->string('school_head_name', 200);
            // verschlüsselt
            $t->text('school_head_email');
            $t->string('secondary_teacher_name', 200)->nullable();
            // verschlüsselt
            $t->text('secondary_teacher_email')->nullable();
            $t->timestamp('notified_at')->nullable();
            $t->integer('notified_version')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'board_hearings_org_id_unique');
            $t->unique(['organization_id', 'transition_student_id'], 'board_hearings_student_unique');
            $t->foreign(['organization_id', 'transition_student_id'], 'board_hearings_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
        });
        StrictSchema::harden('board_hearings', [
            'board_hearings_place_check' => '"place" is null or length("place") between 1 and 200',
            'board_hearings_head_name_check' => 'length("school_head_name") between 1 and 200',
            'board_hearings_teacher_name_check' => '"secondary_teacher_name" is null or length("secondary_teacher_name") between 1 and 200',
            'board_hearings_teacher_pair_check' => '("secondary_teacher_name" is null) = ("secondary_teacher_email" is null)',
            'board_hearings_notified_check' => '("notified_at" is null) = ("notified_version" is null)',
            'board_hearings_notified_version_check' => '"notified_version" is null or "notified_version" between 0 and "lock_version"',
            'board_hearings_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('board_hearings') && DB::table('board_hearings')->exists()) {
            throw new RuntimeException('Es bestehen Anhörungstermine. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('board_hearings');
    }
};
