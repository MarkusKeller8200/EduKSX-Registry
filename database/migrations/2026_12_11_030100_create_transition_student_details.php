<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Alle Felder der Gemeindelisten (#159 Teil B, Entscheid Markus 09.12.2026: Übernahme in Escola, Auflagen 450–457).
| 1:1 zum Kind, getrennt von transition_students, damit Listen schlank bleiben und besondere Angaben nur mit Recht
| geladen werden. Alle Spalten verschlüsselt, deshalb ohne CHECK (Prüfung im Code, feste Schlüsselliste):
| - gender (male/female) und isr (yes/no) einzeln für die BISTA-Prüfung «gefüllt ja/nein» per whereNull
| - personal: erweiterte Personalien und Notfallkontakte (App-Schlüssel, Array)
| - schooling: Klassenlehrplan, Niveau, Eintritte, Lehrplanstatus, BISTA-Code (App-Schlüssel, Array)
| - special (K5): Konfession, ISR-Wortlaut, Beschwerden, Allergien, Medikamente, Bemerkungen, Ernährung; eigener
|   Schlüssel REGISTRY_SPECIAL_DETAILS_KEY (App\Casts\SpecialDetailsEncrypted), nur Recht read_special_details
| isr nutzt ebenfalls den K5-Schlüssel.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transition_student_details', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->text('gender')->nullable();
            $t->text('isr')->nullable();
            $t->text('personal')->nullable();
            $t->text('schooling')->nullable();
            $t->text('special')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'transition_student_id'], 'transition_student_details_student_unique');
            $t->foreign(['organization_id', 'transition_student_id'], 'transition_student_details_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
        });
        StrictSchema::harden('transition_student_details', [
            'transition_student_details_lock_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('transition_student_details');
    }
};
