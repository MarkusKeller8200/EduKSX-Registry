<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Schullaufbahn (#32, Konzept registry §2): Lernende und Ereignisse ihrer Schullaufbahn (Eintritt, Übertritt, Promotion,
| Repetition, Wechsel, Austritt) mit Datum, Stufe und Klasse (Jahrgang), Herkunft bzw. Ziel.
|
| Lernende: Personen führt `connect` (Nichtziel, R6). Bis zur Synchronisation hält registry nur, was zum Erkennen der
| Person nötig ist (Name, Vorname, Geburtsdatum) und die Referenz `platform_id` auf die Person in connect (C7).
| Abteilung (A/B/C) und Bemerkung sind besonders schützenswert: verschlüsselt mit dem App-Schlüssel (B6), lesen nur mit
| career_events.read_sensitive und Leseprotokoll. Verschlüsselte Spalten ohne CHECK (Prüfung im Code).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learners', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('family_name', 100);
            $t->string('given_name', 100);
            $t->date('born_on');
            // Person in connect (Core C7), leer bis zur Synchronisation
            $t->uuid('platform_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'learners_org_id_unique');
            $t->unique(['organization_id', 'platform_id'], 'learners_platform_unique');
            $t->index(['organization_id', 'family_name', 'given_name'], 'learners_name_index');
        });
        StrictSchema::harden('learners', [
            'learners_family_name_check' => 'length("family_name") between 1 and 100',
            'learners_given_name_check' => 'length("given_name") between 1 and 100',
        ]);

        Schema::create('career_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('learner_id');
            $t->string('event_type', 20);
            $t->date('occurred_on');
            // Startjahr des Schuljahres (Stichtag 1. August), abgeleitet aus dem Datum
            $t->integer('school_year_start');
            $t->string('school_level', 20)->nullable();
            $t->integer('grade')->nullable();
            // verschlüsselt (A/B/C), nur Sekundarstufe
            $t->text('division')->nullable();
            $t->string('origin_school', 120)->nullable();
            $t->string('destination_school', 120)->nullable();
            // verschlüsselt, höchstens 500 Zeichen
            $t->text('note')->nullable();
            $t->uuid('recorded_by_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'career_events_org_id_unique');
            $t->index(['organization_id', 'learner_id', 'occurred_on'], 'career_events_learner_index');
            $t->index(['organization_id', 'school_year_start', 'event_type'], 'career_events_year_index');
            $t->index('recorded_by_id', 'career_events_recorded_by_index');
            $t->foreign(['organization_id', 'learner_id'], 'career_events_learner_fk')
                ->references(['organization_id', 'id'])->on('learners')->cascadeOnDelete();
            // nicht zusammengesetzt, sonst leert «set null» auch organization_id
            $t->foreign('recorded_by_id', 'career_events_recorded_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('career_events', [
            'career_events_type_check' => '"event_type" in (\'entry\', \'transfer\', \'promotion\', \'repetition\', \'change\', \'exit\')',
            'career_events_school_year_check' => '"school_year_start" between 2000 and 2100',
            'career_events_level_check' => '"school_level" is null or "school_level" in (\'kindergarten\', \'primary\', \'secondary\')',
            'career_events_grade_check' => '("school_level" is null and "grade" is null) or ("school_level" = \'kindergarten\' and "grade" between 1 and 2) or ("school_level" = \'primary\' and "grade" between 1 and 6) or ("school_level" = \'secondary\' and "grade" between 1 and 3)',
            // Austritt ohne Stufe, alle anderen Ereignisse mit Stufe und Jahrgang
            'career_events_level_required_check' => '("event_type" = \'exit\') = ("school_level" is null)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('career_events');
        Schema::dropIfExists('learners');
    }
};
