<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Klassenzuteilung mit Zeitraum in der Schullaufbahn (#31, K8, Entscheid F3, KONZEPT-REGISTRY R6 «Zuteilungen mit
| Zeitraum»): angelegt bei der Übernahme einer Einschulung bzw. nachgetragen, wenn sich die Einteilung danach ändert.
|
| - Person «cascade» (gelöscht mit der Person, Frist der Schullaufbahn, F13)
| - Schulhaus als einfacher Verweis mit SET NULL (zusammengesetzt würde «set null» auch organization_id leeren); dazu
|   Abschrift von Schulhaus- und Klassenname, damit die Zuteilung das Löschen der Einschulung und ihrer Klassen überdauert.
|   Bewusst nicht mandantengebunden wie die übrigen Verweise (DB-Standard: zusammengesetzt mit organization_id): Der
|   Verweis dient nur dem späteren Abgleich mit connect, angezeigt wird die Abschrift. Die Mandantengleichheit sichert der
|   Code (ClassAssignmentService::writeCareer nimmt nur Schulhäuser aus dem Global Scope der Organisation), die ID ist
|   eine UUID. Ab PostgreSQL 15 wäre «ON DELETE SET NULL (secondary_school_house_id)» zusammengesetzt möglich; SQLite
|   kennt das nicht – deshalb vorerst der einfache Fremdschlüssel.
| - keine Abteilung (Auflage 534): die Abteilung steht verschlüsselt im Eintrittsereignis (career_events)
| - ends_on leer = offen; UNIQUE je Person und Beginn
|
| down() bricht ab, sobald Zuteilungen bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('career_class_assignments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('learner_id');
            $t->integer('school_year_start');
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->uuid('secondary_school_house_id')->nullable();
            $t->string('school_house_name', 120);
            $t->string('class_name', 40)->nullable();
            $t->uuid('recorded_by_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'career_class_assignments_org_id_unique');
            $t->unique(['organization_id', 'learner_id', 'starts_on'], 'career_class_assignments_learner_start_unique');
            $t->index('secondary_school_house_id', 'career_class_assignments_house_index');
            $t->index('recorded_by_id', 'career_class_assignments_recorded_by_index');
            $t->foreign(['organization_id', 'learner_id'], 'career_class_assignments_learner_fk')
                ->references(['organization_id', 'id'])->on('learners')->cascadeOnDelete();
            $t->foreign('secondary_school_house_id', 'career_class_assignments_house_fk')
                ->references('id')->on('secondary_school_houses')->nullOnDelete();
            $t->foreign('recorded_by_id', 'career_class_assignments_recorded_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('career_class_assignments', [
            'career_class_assignments_school_year_check' => '"school_year_start" between 2000 and 2100',
            'career_class_assignments_period_check' => '"ends_on" is null or "ends_on" >= "starts_on"',
            'career_class_assignments_house_name_check' => 'length("school_house_name") between 1 and 120',
            'career_class_assignments_class_name_check' => '"class_name" is null or length("class_name") between 1 and 40',
            'career_class_assignments_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('career_class_assignments') && DB::table('career_class_assignments')->exists()) {
            throw new RuntimeException('Es bestehen Klassenzuteilungen in der Schullaufbahn. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('career_class_assignments');
    }
};
