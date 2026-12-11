<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Scans unterschriebener Blätter (#231, Paket P, Entscheid Markus 11.12.2026 «verschlüsselt speichern mit Löschfrist»,
| Auflagen 770–779): je Kind und Dokument der zuletzt eingelesene Scan als PDF, verschlüsselt wie signed_documents.
|
| - document: formular, rueckseite, ze1, ze2 (CHECK); je Kind und Dokument höchstens ein Scan (UNIQUE, neuer ersetzt)
| - key_ref: app (APP_KEY) bzw. special_needs (K4-Schlüssel, Rückseite, U14); content = encryptString des PDF
| - document_code_id: Code-Zeile, über die der Scan zugeordnet wurde (Stand); null, sobald die Codes gelöscht sind
| - uploaded_by_id: Konto, das den Scan abgelegt hat (nullOnDelete)
| - delete_after: Löschfrist (Auflage 773; wie signierte Dokumente, Löschjob registry:scans-aufraeumen)
| - Kind: (organization_id, transition_student_id) → transition_students «cascade»; Wiederöffnen, Rückseite verwerfen
|   und «nicht eintretend» löschen im Code (PaperScans::forget)
|
| down() bricht ab, sobald Scans bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paper_scans', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->string('document', 20);
            $t->uuid('document_code_id')->nullable();
            $t->string('key_ref', 20);
            // encryptString des PDF; nie in Listen laden
            $t->longText('content');
            $t->char('sha256', 64);
            $t->integer('size_bytes');
            $t->smallInteger('pages');
            $t->uuid('uploaded_by_id')->nullable();
            $t->timestamp('delete_after');
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'paper_scans_org_id_unique');
            // deckt auch den Fremdschlüssel auf das Kind ab (DB-Standard E5: führende Spalten)
            $t->unique(['organization_id', 'transition_student_id', 'document'], 'paper_scans_document_unique');
            $t->index(['delete_after'], 'paper_scans_delete_after_index');
            $t->index(['document_code_id'], 'paper_scans_document_code_index');
            $t->index(['uploaded_by_id'], 'paper_scans_uploaded_by_index');
            $t->foreign(['organization_id', 'transition_student_id'], 'paper_scans_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            // nur über die ID (nullOnDelete); gesetzt wird der Wert nur aus der Code-Zeile desselben Mandanten
            $t->foreign('document_code_id', 'paper_scans_document_code_fk')->references('id')->on('document_codes')->nullOnDelete();
            $t->foreign('uploaded_by_id', 'paper_scans_uploaded_by_fk')->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('paper_scans', [
            'paper_scans_document_check' => '"document" in (\'formular\', \'rueckseite\', \'ze1\', \'ze2\')',
            'paper_scans_key_ref_check' => '"key_ref" in (\'app\', \'special_needs\')',
            'paper_scans_sha256_check' => 'length("sha256") = 64',
            'paper_scans_size_check' => '"size_bytes" between 1 and 22020096',
            'paper_scans_pages_check' => '"pages" between 1 and 20',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('paper_scans') && DB::table('paper_scans')->exists()) {
            throw new RuntimeException('Es bestehen Scans. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('paper_scans');
    }
};
