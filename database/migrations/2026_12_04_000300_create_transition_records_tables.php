<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Übertritt Primar → Sek, Etappe 1: Importläufe mit Zwischenstand, Kinder, Zugänge der Klassenlehrpersonen, Einmalcodes,
| Zuteilungsentscheide (ZE1/ZE2 in einer Tabelle, U8) und Versandprotokoll. Regeln wie in ..._000200.
|
| Datensparsamkeit (U7, Datenschutz-Auflagen 17, 18): Kinder nur mit Name, Vorname, Jahrgang und Klasse – keine Spalten
| für Geschlecht, Geburtsdatum, Adresse, Elternkontakt oder AHV-Nummer. Keine Anforderungsstufen (U9).
| Besonders schützenswerte Felder (Abteilung, Elternerklärung, Bemerkungen) und der Zwischenstand des Imports sind per
| Eloquent-Cast `encrypted` verschlüsselt (B6) und haben deshalb keinen CHECK; geprüft wird im Code (Enums, Tests).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('sending_municipality_id');
            $t->uuid('started_by_id')->nullable();
            // Datei selbst wird nie gespeichert (Auflage 22): nur Prüfsumme und Format
            $t->char('file_sha256', 64);
            $t->string('file_format', 10);
            $t->string('file_encoding', 20);
            $t->string('status', 20)->default('mapping');
            // Spaltennamen der Datei und Zuordnung (keine Werte)
            $t->text('source_columns');
            $t->text('column_map')->nullable();
            $t->integer('row_count')->default(0);
            $t->integer('error_count')->default(0);
            $t->integer('duplicate_count')->default(0);
            $t->integer('created_count')->default(0);
            $t->timestamp('applied_at')->nullable();
            $t->timestamp('discarded_at')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'import_runs_org_id_unique');
            $t->index(['organization_id', 'transition_round_id'], 'import_runs_round_index');
            $t->index(['organization_id', 'sending_municipality_id'], 'import_runs_municipality_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'import_runs_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'sending_municipality_id'], 'import_runs_municipality_fk')
                ->references(['organization_id', 'id'])->on('sending_municipalities');
        });
        StrictSchema::harden('import_runs', [
            'import_runs_status_check' => '"status" in (\'mapping\', \'preview\', \'applied\', \'discarded\')',
            'import_runs_format_check' => '"file_format" in (\'csv\', \'xlsx\')',
            'import_runs_encoding_check' => '"file_encoding" in (\'utf-8\', \'windows-1252\', \'binary\')',
            'import_runs_sha_check' => 'length("file_sha256") = 64',
            'import_runs_row_count_check' => '"row_count" between 0 and 100000',
        ]);

        Schema::create('transition_students', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('transition_class_id');
            $t->uuid('import_run_id')->nullable();
            $t->string('family_name', 100);
            $t->string('given_name', 100);
            $t->integer('birth_year');
            // Kennung der Gemeinde (falls vorhanden); nie die AHV-Nummer (Auflage 18)
            $t->string('external_ref', 64)->nullable();
            $t->uuid('platform_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'transition_students_org_id_unique');
            $t->index(['organization_id', 'transition_round_id', 'external_ref'], 'transition_students_round_ref_index');
            $t->index(['organization_id', 'transition_class_id'], 'transition_students_class_index');
            $t->index(['organization_id', 'import_run_id'], 'transition_students_import_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'transition_students_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_class_id'], 'transition_students_class_fk')
                ->references(['organization_id', 'id'])->on('transition_classes')->cascadeOnDelete();
            $t->foreign(['organization_id', 'import_run_id'], 'transition_students_import_fk')
                ->references(['organization_id', 'id'])->on('import_runs');
        });
        StrictSchema::harden('transition_students', [
            'transition_students_family_name_check' => 'length("family_name") between 1 and 100',
            'transition_students_given_name_check' => 'length("given_name") between 1 and 100',
            'transition_students_birth_year_check' => '"birth_year" between 1990 and 2100',
        ]);

        Schema::create('import_rows', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('import_run_id');
            $t->integer('line_number');
            // Zeile der Datei, verschlüsselt; nach der Zuordnung nur noch die übernommenen Felder
            $t->text('values');
            $t->text('error_codes')->nullable();
            $t->string('duplicate_kind', 10)->nullable();
            // Verweis ohne Fremdschlüssel: Zwischenstand lebt höchstens 24 Stunden
            $t->uuid('existing_student_id')->nullable();
            $t->text('difference_codes')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'import_run_id', 'line_number'], 'import_rows_run_line_unique');
            $t->index('created_at', 'import_rows_created_index');
            $t->foreign(['organization_id', 'import_run_id'], 'import_rows_run_fk')
                ->references(['organization_id', 'id'])->on('import_runs')->cascadeOnDelete();
        });
        StrictSchema::harden('import_rows', [
            'import_rows_line_check' => '"line_number" between 1 and 100000',
            'import_rows_duplicate_check' => '"duplicate_kind" in (\'in_file\', \'existing\')',
        ]);

        Schema::create('access_links', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_class_id');
            $t->uuid('transition_teacher_id');
            // nur der SHA-256-Hash des Tokens (256 Bit Zufall, Konzept §3)
            $t->char('token_hash', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamp('locked_at')->nullable();
            $t->integer('failed_code_attempts')->default(0);
            $t->timestamp('last_used_at')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'access_links_org_id_unique');
            $t->index(['organization_id', 'transition_class_id'], 'access_links_class_index');
            $t->index(['organization_id', 'transition_teacher_id'], 'access_links_teacher_index');
            $t->foreign(['organization_id', 'transition_class_id'], 'access_links_class_fk')
                ->references(['organization_id', 'id'])->on('transition_classes')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_teacher_id'], 'access_links_teacher_fk')
                ->references(['organization_id', 'id'])->on('transition_teachers')->cascadeOnDelete();
        });
        StrictSchema::harden('access_links', [
            'access_links_token_check' => 'length("token_hash") = 64',
            'access_links_attempts_check' => '"failed_code_attempts" between 0 and 1000',
        ]);
        // Nur ein aktiver Link je Klasse und Lehrperson (teilweiser Index: gleiche Schreibweise in SQLite und PostgreSQL)
        DB::statement('create unique index "access_links_active_unique" on "access_links" ("organization_id", "transition_class_id", "transition_teacher_id") where "revoked_at" is null');

        Schema::create('one_time_codes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('access_link_id');
            // HMAC-SHA256 mit dem App-Schlüssel, nie der Code selbst
            $t->char('code_hash', 64);
            $t->timestamp('expires_at');
            $t->integer('attempt_count')->default(0);
            $t->timestamp('consumed_at')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'access_link_id'], 'one_time_codes_link_index');
            $t->index('created_at', 'one_time_codes_created_index');
            $t->foreign(['organization_id', 'access_link_id'], 'one_time_codes_link_fk')
                ->references(['organization_id', 'id'])->on('access_links')->cascadeOnDelete();
        });
        StrictSchema::harden('one_time_codes', [
            'one_time_codes_hash_check' => 'length("code_hash") = 64',
            'one_time_codes_attempts_check' => '"attempt_count" between 0 and 5',
        ]);

        Schema::create('placement_decisions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->integer('stage');
            $t->string('status', 20)->default('draft');
            // verschlüsselt (B6, Auflage 12): Abteilung A/B/C, Bemerkungen, Erklärung der Eltern
            $t->text('division')->nullable();
            $t->text('remark')->nullable();
            $t->date('conversation_held_on')->nullable();
            $t->text('conversation_remark')->nullable();
            $t->text('parent_consent')->nullable();
            $t->date('parents_declared_on')->nullable();
            $t->date('decided_on')->nullable();
            // nur ZE2 (U10): Namen als Text
            $t->string('school_head_name', 200)->nullable();
            $t->string('secondary_teacher_name', 200)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->date('signed_form_received_on')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'placement_decisions_org_id_unique');
            $t->unique(['organization_id', 'transition_student_id', 'stage'], 'placement_decisions_student_stage_unique');
            $t->foreign(['organization_id', 'transition_student_id'], 'placement_decisions_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
        });
        StrictSchema::harden('placement_decisions', [
            'placement_decisions_stage_check' => '"stage" in (1, 2)',
            'placement_decisions_status_check' => '"status" in (\'draft\', \'submitted\', \'signed_received\')',
        ]);

        Schema::create('email_dispatches', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('access_link_id')->nullable();
            $t->string('message_type', 20);
            // nie Inhalt, Token oder Code
            $t->string('recipient_email', 254);
            $t->string('status', 10)->default('queued');
            $t->string('smtp_message_id', 255)->nullable();
            $t->string('error_code', 60)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'transition_round_id'], 'email_dispatches_round_index');
            $t->index(['organization_id', 'access_link_id'], 'email_dispatches_link_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'email_dispatches_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'access_link_id'], 'email_dispatches_link_fk')
                ->references(['organization_id', 'id'])->on('access_links')->cascadeOnDelete();
        });
        StrictSchema::harden('email_dispatches', [
            'email_dispatches_type_check' => '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\')',
            'email_dispatches_status_check' => '"status" in (\'queued\', \'sent\', \'failed\')',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('email_dispatches');
        Schema::dropIfExists('placement_decisions');
        Schema::dropIfExists('one_time_codes');
        Schema::dropIfExists('access_links');
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('transition_students');
        Schema::dropIfExists('import_runs');
    }
};
