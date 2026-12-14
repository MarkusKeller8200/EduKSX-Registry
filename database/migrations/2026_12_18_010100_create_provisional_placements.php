<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Provisorische Zuteilung der Klassenlehrperson (#288, Paket L2, Auflagen 1100–1105): je Kind höchstens ein Vorschlag
| (Abteilung, Stufe je Niveaufach) zur Vorbereitung des Übertrittsgesprächs. Keine Rechtswirkung: massgebend ist der
| ZE1; der Vorschlag wird im Schritt ZE1 nur zur Übernahme angeboten (Auflage 1104).
|
| - division, levels: verschlüsselt (App-Schlüssel wie die ZE1-Daten, Auflage 1101), deshalb ohne CHECK; Werte prüft
|   der Dienst gegen das Sek-Modell der Einschulung.
| - transition_student_id: UNIQUE je Organisation – ein Vorschlag je Kind; Fremdschlüssel «cascade».
|
| Gelöscht, sobald der ZE1 mit Abteilung gespeichert ist, sofort bei «nicht eintretend», beim Abschluss der Einschulung,
| mit Kind bzw. Einschulung (cascade) und spätestens mit K2 im Lösch-Job (#22). down() bricht ab, sobald Vorschläge
| bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provisional_placements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('transition_student_id');
            $t->text('division')->nullable();
            $t->text('levels')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'provisional_placements_org_id_unique');
            $t->unique(['organization_id', 'transition_student_id'], 'provisional_placements_student_unique');
            $t->index(['organization_id', 'transition_round_id'], 'provisional_placements_round_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'provisional_placements_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_student_id'], 'provisional_placements_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
        });
        StrictSchema::harden('provisional_placements', [
            'provisional_placements_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('provisional_placements') && DB::table('provisional_placements')->exists()) {
            throw new RuntimeException('Es bestehen provisorische Zuteilungen. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('provisional_placements');
    }
};
