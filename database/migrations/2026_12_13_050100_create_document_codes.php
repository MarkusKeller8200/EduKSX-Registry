<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Dokumentcodes (#199, Paket Z5 aus #189, Entscheid D3, Auflagen 614–618): je Kind, Dokument und Stand ein zufälliger
| Code, der unten auf jeder Seite des PDFs steht und unter «Papier zuordnen» ein von Hand unterschriebenes Blatt dem
| richtigen Kind und Stand zuordnet.
|
| - document: formular, rueckseite, ze1, ze2 (CHECK)
| - state_hash: HMAC-SHA256 (App-Schlüssel) über die Einträge des Dokuments ohne die Angaben der Schule. Gleiche
|   Einträge = gleicher Stand = gleicher Code (erneut drucken); geänderte Einträge = neuer Stand = neuer Code. Kein
|   Inhalt, nur der Abgleich «aktueller Stand?»
| - code: der Code selbst, verschlüsselt (wie die übrigen schützenswerten Felder), damit derselbe Stand beim erneuten
|   Drucken denselben Code trägt; code_hash: HMAC-SHA256 des Codes für die Suche (UNIQUE je Organisation). Gesucht
|   wird nie über den Klartext.
| - Kind: (organization_id, transition_student_id) → transition_students «cascade» (gelöscht mit dem Kind bzw. der
|   Einschulung); «nicht eintretend» löscht im Code (NotEnteringService)
| - ältere Stände bleiben bis dahin stehen, damit «Papier zuordnen» einen veralteten Code erkennt (Auflage 615)
|
| down() bricht ab, sobald Codes bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_codes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->string('document', 20);
            $t->char('state_hash', 64);
            // verschlüsselt
            $t->text('code');
            $t->char('code_hash', 64);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'document_codes_org_id_unique');
            $t->unique(['organization_id', 'code_hash'], 'document_codes_code_unique');
            // deckt auch den Fremdschlüssel auf das Kind ab (DB-Standard E5: führende Spalten)
            $t->unique(['organization_id', 'transition_student_id', 'document', 'state_hash'], 'document_codes_state_unique');
            $t->foreign(['organization_id', 'transition_student_id'], 'document_codes_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
        });
        StrictSchema::harden('document_codes', [
            'document_codes_document_check' => '"document" in (\'formular\', \'rueckseite\', \'ze1\', \'ze2\')',
            'document_codes_state_hash_check' => 'length("state_hash") = 64',
            'document_codes_code_hash_check' => 'length("code_hash") = 64',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('document_codes') && DB::table('document_codes')->exists()) {
            throw new RuntimeException('Es bestehen Dokumentcodes. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('document_codes');
    }
};
