<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Unterschriebene Blätter im Original (#833, Entscheid 30.12.2026, U157, Auflagen 2434–2442).
|
| signed_originals: vor Ort unterschriebene Blätter (geltend und ersetzt) sowie ersetzte Scans und Dokumente von Deepsign.
| Geltende Scans und Dokumente von Deepsign bleiben in paper_scans und signed_documents.
| - source: onsite, scan, deepsign; version: je Kind und Dokument fortlaufend
| - superseded_at: null = gilt; je Kind und Dokument höchstens ein geltendes Blatt, nur vor Ort. Eine ersetzte Beilage
|   «Fördermassnahmen» (rueckseite) gibt es nie (CHECK, Auflage 2434)
| - key_ref, content, sha256: verschlüsselt wie paper_scans; beim Ersetzen unverändert übernommen
| - document_code_id: gedruckter Code mit Fassung des Formulars und der Rechtsgrundlagen; null, sobald die Codes gelöscht sind
| - transferred_at: liegt im Escola-Dossier, vom Dokument von Deepsign übernommen; dann gilt die Rekurs-Sperre hier nicht
| - delete_after: Löschfrist des Blatts, beim Ersetzen nie verlängert
|
| keep_replaced und keep_sheet: Wer vor diesem Update unterschrieben hat, dem war das sofortige Löschen beim Wiederöffnen
| zugesagt. Bestehende Zeilen bleiben darum auf false (Auflage 2435).
*/
return new class extends Migration
{
    private const COLUMNS = ['paper_scans' => 'keep_replaced', 'onsite_signatures' => 'keep_sheet'];

    public function up(): void
    {
        Schema::create('signed_originals', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->string('document', 20);
            $t->string('source', 20);
            $t->smallInteger('version');
            $t->string('key_ref', 20);
            // encryptString des PDF; nie in Listen laden
            $t->longText('content');
            $t->char('sha256', 64);
            $t->integer('size_bytes');
            $t->uuid('document_code_id')->nullable();
            $t->timestamp('signed_at');
            $t->timestamp('superseded_at')->nullable();
            $t->timestamp('transferred_at')->nullable();
            $t->timestamp('delete_after');
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'signed_originals_org_id_unique');
            // deckt auch den Fremdschlüssel auf das Kind ab
            $t->unique(['organization_id', 'transition_student_id', 'document', 'version'], 'signed_originals_version_unique');
            $t->index(['delete_after'], 'signed_originals_delete_after_index');
            $t->index(['document_code_id'], 'signed_originals_document_code_index');
            $t->foreign(['organization_id', 'transition_student_id'], 'signed_originals_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign('document_code_id', 'signed_originals_document_code_fk')->references('id')->on('document_codes')->nullOnDelete();
        });
        StrictSchema::harden('signed_originals', [
            'signed_originals_document_check' => '"document" in (\'formular\', \'rueckseite\', \'ze1\', \'ze2\')',
            'signed_originals_source_check' => '"source" in (\'onsite\', \'scan\', \'deepsign\')',
            'signed_originals_version_check' => '"version" >= 1',
            'signed_originals_key_ref_check' => '("document" = \'rueckseite\') = ("key_ref" = \'special_needs\') and "key_ref" in (\'app\', \'special_needs\')',
            'signed_originals_sha256_check' => 'length("sha256") = 64',
            'signed_originals_size_check' => '"size_bytes" between 1 and 22020096',
            'signed_originals_transferred_check' => '"transferred_at" is null or "source" = \'deepsign\'',
            'signed_originals_state_check' => '("superseded_at" is null and "source" = \'onsite\') or ("superseded_at" is not null and "document" <> \'rueckseite\')',
        ]);
        DB::statement('create unique index "signed_originals_current_unique" on "signed_originals" ("organization_id", "transition_student_id", "document") where "superseded_at" is null');
        foreach (self::COLUMNS as $table => $column) {
            StrictSchema::addColumns($table, function (Blueprint $t) use ($column): void {
                $t->boolean($column)->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('signed_originals') && DB::table('signed_originals')->exists()) {
            throw new RuntimeException('Es bestehen unterschriebene Blätter. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
        }
        Schema::dropIfExists('signed_originals');
    }
};
