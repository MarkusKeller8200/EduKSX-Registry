<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Unterschrift vor Ort (#201, Paket Z4 aus #189, Entscheid U44, Auflagen 606–613): einfache elektronische Unterschrift
| der Erziehungsberechtigten und der Klassenlehrperson im Gespräch, je Kind, Dokument und Person eine Zeile.
|
| - document: formular, ze1, ze2, rueckseite (wie document_codes, CHECK)
| - signer_role: guardian_1, guardian_2 (Position der erziehungsberechtigten Person im Formular), teacher (CHECK)
| - image: Unterschrift als PNG (serverseitig neu kodiert, ohne Metadaten und ohne Schreibdynamik, Auflage 606),
|   verschlüsselt (Rückseite mit dem K4-Schlüssel, sonst APP_KEY, Auflage 607); typed_name: Tastatur-Alternative
|   (WCAG 2.1.1), ebenfalls verschlüsselt. Genau eines von beiden ist gesetzt (CHECK).
| - Kind: (organization_id, transition_student_id) → transition_students «cascade» (gelöscht mit dem Kind bzw. der
|   Einschulung); Wiederöffnen und «nicht eintretend» löschen im Code (Auflage 608)
|
| down() bricht ab, sobald Unterschriften bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onsite_signatures', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->string('document', 20);
            $t->string('signer_role', 20);
            // verschlüsselt
            $t->text('image')->nullable();
            $t->text('typed_name')->nullable();
            $t->timestamp('signed_at');
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'onsite_signatures_org_id_unique');
            // deckt auch den Fremdschlüssel auf das Kind ab (DB-Standard E5: führende Spalten)
            $t->unique(['organization_id', 'transition_student_id', 'document', 'signer_role'], 'onsite_signatures_signer_unique');
            $t->foreign(['organization_id', 'transition_student_id'], 'onsite_signatures_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
        });
        StrictSchema::harden('onsite_signatures', [
            'onsite_signatures_document_check' => '"document" in (\'formular\', \'rueckseite\', \'ze1\', \'ze2\')',
            'onsite_signatures_signer_role_check' => '"signer_role" in (\'guardian_1\', \'guardian_2\', \'teacher\')',
            'onsite_signatures_content_check' => '("image" is null) <> ("typed_name" is null)',
            'onsite_signatures_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('onsite_signatures') && DB::table('onsite_signatures')->exists()) {
            throw new RuntimeException('Es bestehen Unterschriften vor Ort. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('onsite_signatures');
    }
};
