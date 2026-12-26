<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Übertritt Primar → Sek, Etappe 1 (docs/KONZEPT-UEBERTRITT.md, Datenmodell-Plan 2026-12-04): Runde, Primarschulgemeinden,
| Schulen, Klassenlehrpersonen, 6. Klassen. Übertrittsdaten befristet bis Connect produktiv ist (Entscheid U5), daher
| je Tabelle platform_id für den späteren Wechsel.
|
| Regeln: alle Tabellen STRICT mit organization_id; jede Elterntabelle UNIQUE (organization_id, id), Kinder verweisen
| zusammengesetzt (organization_id, <eltern>_id) – so kann nie eine Zeile auf eine fremde Organisation zeigen.
| Gelöscht wird über die Runde (cascade). Verweise, die nicht löschen sollen, bleiben ohne Aktion (no action), weil
| SQLite kein «set null» für einzelne Spalten eines zusammengesetzten Schlüssels kennt.
|
| Ausnahme A5 (bis zum ersten produktiven Release): Diese Migration wird direkt angepasst statt ergänzt, solange keine
| Instanz mit echten Daten besteht. Delta Sek-Formular 2026-12-04: Frist Einteilungsgesuche, mehrere Klassenlehrpersonen
| je Klasse (transition_class_teachers statt responsible_teacher_id).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transition_rounds', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('name', 120);
            $t->integer('school_year_start');
            $t->date('submission_due_on');
            $t->date('second_submission_due_on')->nullable();
            $t->date('links_valid_until_on');
            // Einteilungsgesuche der Eltern (Formular der Sekundarschule, Rückseite)
            $t->date('placement_requests_due_on')->nullable();
            $t->string('status', 10)->default('draft');
            $t->timestamp('closed_at')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['organization_id', 'id'], 'transition_rounds_org_id_unique');
            $t->unique(['organization_id', 'school_year_start'], 'transition_rounds_org_year_unique');
        });
        StrictSchema::harden('transition_rounds', [
            'transition_rounds_status_check' => '"status" in (\'draft\', \'open\', \'closed\')',
            'transition_rounds_name_check' => 'length("name") between 1 and 120',
            'transition_rounds_year_check' => '"school_year_start" between 2000 and 2100',
        ]);

        Schema::create('sending_municipalities', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('name', 120);
            $t->uuid('platform_id')->nullable();
            // Spaltenprofil des letzten Imports: Zielfeld → Spaltenname der Datei (nur Namen, keine Werte)
            $t->text('import_column_map')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'sending_municipalities_org_id_unique');
            $t->unique(['organization_id', 'name'], 'sending_municipalities_org_name_unique');
        });
        StrictSchema::harden('sending_municipalities', [
            'sending_municipalities_name_check' => 'length("name") between 1 and 120',
        ]);

        Schema::create('sending_schools', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('sending_municipality_id');
            $t->string('name', 120);
            $t->uuid('platform_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'sending_schools_org_id_unique');
            $t->unique(['organization_id', 'sending_municipality_id', 'name'], 'sending_schools_org_municipality_name_unique');
            $t->foreign(['organization_id', 'sending_municipality_id'], 'sending_schools_municipality_fk')
                ->references(['organization_id', 'id'])->on('sending_municipalities')->cascadeOnDelete();
        });
        StrictSchema::harden('sending_schools', [
            'sending_schools_name_check' => 'length("name") between 1 and 120',
        ]);

        Schema::create('transition_teachers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->string('family_name', 100);
            $t->string('given_name', 100);
            $t->string('phone', 40)->nullable();
            $t->string('email', 254);
            $t->string('email_normalized', 254);
            $t->uuid('platform_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'transition_teachers_org_id_unique');
            $t->unique(['organization_id', 'transition_round_id', 'email_normalized'], 'transition_teachers_org_round_email_unique');
            $t->foreign(['organization_id', 'transition_round_id'], 'transition_teachers_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
        });
        StrictSchema::harden('transition_teachers', [
            'transition_teachers_family_name_check' => 'length("family_name") between 1 and 100',
            'transition_teachers_given_name_check' => 'length("given_name") between 1 and 100',
            'transition_teachers_email_check' => 'length("email") between 3 and 254',
        ]);

        Schema::create('transition_classes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('sending_school_id');
            $t->string('name', 40);
            $t->string('status', 20)->default('pending');
            $t->uuid('platform_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'transition_classes_org_id_unique');
            $t->unique(['organization_id', 'transition_round_id', 'sending_school_id', 'name'], 'transition_classes_org_round_school_name_unique');
            $t->index(['organization_id', 'sending_school_id'], 'transition_classes_school_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'transition_classes_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'sending_school_id'], 'transition_classes_school_fk')
                ->references(['organization_id', 'id'])->on('sending_schools');
        });
        StrictSchema::harden('transition_classes', [
            'transition_classes_status_check' => '"status" in (\'pending\', \'link_sent\', \'in_progress\', \'submitted\')',
            'transition_classes_name_check' => 'length("name") between 1 and 40',
        ]);

        // Klassenlehrpersonen je Klasse (Stellenteilung möglich), Formular «Name Klassenlehrperson(en)»
        Schema::create('transition_class_teachers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_class_id');
            $t->uuid('transition_teacher_id');
            $t->timestamps();
            $t->unique(['organization_id', 'transition_class_id', 'transition_teacher_id'], 'transition_class_teachers_unique');
            $t->index(['organization_id', 'transition_teacher_id'], 'transition_class_teachers_teacher_index');
            $t->foreign(['organization_id', 'transition_class_id'], 'transition_class_teachers_class_fk')
                ->references(['organization_id', 'id'])->on('transition_classes')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_teacher_id'], 'transition_class_teachers_teacher_fk')
                ->references(['organization_id', 'id'])->on('transition_teachers')->cascadeOnDelete();
        });
        StrictSchema::harden('transition_class_teachers');
    }

    public function down(): void
    {
        Schema::dropIfExists('transition_class_teachers');
        Schema::dropIfExists('transition_classes');
        Schema::dropIfExists('transition_teachers');
        Schema::dropIfExists('sending_schools');
        Schema::dropIfExists('sending_municipalities');
        Schema::dropIfExists('transition_rounds');
    }
};
