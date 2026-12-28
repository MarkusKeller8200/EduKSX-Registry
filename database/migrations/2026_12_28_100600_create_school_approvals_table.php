<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Bestätigungen der Schule und der Schulpflege (#780, Auflagen 2179–2181): wer (Funktion, kein Name), wann, worauf gestützt
| (Geschäftsnummer oder Protokoll) und, bei einem Brief, für welchen Wortlaut (SHA-256). Zurückgezogene bleiben als Nachweis
| stehen; je Gegenstand gilt höchstens eine. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_approvals', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('subject', 30);
            $t->string('scope', 20)->nullable();
            $t->string('approved_by', 20);
            $t->date('approved_on');
            $t->string('reference', 120);
            $t->char('text_hash', 64)->nullable();
            $t->uuid('recorded_by_id')->nullable();
            $t->timestamp('withdrawn_at')->nullable();
            $t->uuid('withdrawn_by_id')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'school_approvals_org_id_unique');
            $t->index(['organization_id', 'subject'], 'school_approvals_subject_index');
            $t->index('recorded_by_id', 'school_approvals_recorded_by_index');
            $t->index('withdrawn_by_id', 'school_approvals_withdrawn_by_index');
            $t->foreign('recorded_by_id', 'school_approvals_recorded_by_fk')->references('id')->on('users')->nullOnDelete();
            $t->foreign('withdrawn_by_id', 'school_approvals_withdrawn_by_fk')->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('school_approvals', [
            'school_approvals_subject_check' => '"subject" in (\'digital_signature\', \'board_letter\', \'class_letter\', \'primary_heads\')',
            'school_approvals_scope_check' => '("subject" = \'digital_signature\') = ("scope" is not null) and ("scope" is null or "scope" in (\'deepsign\', \'both\'))',
            'school_approvals_approved_by_check' => '"approved_by" in (\'school_head\', \'school_board\')',
            'school_approvals_reference_check' => 'length("reference") between 1 and 120',
            'school_approvals_text_check' => '("subject" in (\'board_letter\', \'class_letter\')) = ("text_hash" is not null)',
        ]);
        // je Gegenstand höchstens eine geltende Bestätigung (teilweiser Index: gleiche Schreibweise in SQLite und PostgreSQL)
        DB::statement('create unique index "school_approvals_current_unique" on "school_approvals" ("organization_id", "subject") where "withdrawn_at" is null');
    }

    public function down(): void
    {
        Schema::dropIfExists('school_approvals');
    }
};
