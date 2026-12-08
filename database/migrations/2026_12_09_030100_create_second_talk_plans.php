<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Planung des zweiten Übertrittsgesprächs (#114, Schritt 9, Paket P3): je Kind mit ZE1 «nicht einverstanden» eine
| Lehrperson der Sekundarschule, Termin und Ort; Mitteilung ohne Link an Sek-LP und Primar-KLP (Datenschutz-Auflagen
| 261–264). Eine Zeile je Kind (unique zusammengesetzt mit organization_id), Fremdschlüssel zusammengesetzt auf
| transition_students mit «cascade»: gelöscht mit dem Kind bzw. der Einschulung; «nicht eintretend» löscht sofort
| (NotEnteringService, Auflage 267).
|
| - secondary_teacher_email verschlüsselt (kein CHECK auf verschlüsselten Spalten)
| - notified_at/notified_version: Zeitpunkt und lock_version der letzten Mitteilung («geändert seit Mitteilung»)
|
| down() bricht ab, sobald Planungen bestehen (sonst gingen sie verloren).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('second_talk_plans', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->string('secondary_teacher_name', 200);
            // verschlüsselt
            $t->text('secondary_teacher_email');
            // Europe/Zurich wie alle Zeitstempel
            $t->timestamp('scheduled_at')->nullable();
            $t->string('place', 200)->nullable();
            $t->timestamp('notified_at')->nullable();
            $t->integer('notified_version')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'second_talk_plans_org_id_unique');
            $t->unique(['organization_id', 'transition_student_id'], 'second_talk_plans_student_unique');
            $t->foreign(['organization_id', 'transition_student_id'], 'second_talk_plans_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
        });
        StrictSchema::harden('second_talk_plans', [
            'second_talk_plans_name_check' => 'length("secondary_teacher_name") between 1 and 200',
            'second_talk_plans_place_check' => '"place" is null or length("place") between 1 and 200',
            'second_talk_plans_notified_check' => '("notified_at" is null) = ("notified_version" is null)',
            'second_talk_plans_notified_version_check' => '"notified_version" is null or "notified_version" between 0 and "lock_version"',
            'second_talk_plans_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('second_talk_plans') && DB::table('second_talk_plans')->exists()) {
            throw new RuntimeException('Es bestehen Planungen des zweiten Übertrittsgesprächs. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('second_talk_plans');
    }
};
