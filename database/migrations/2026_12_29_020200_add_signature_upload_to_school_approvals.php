<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* Bestätigung «Dokumente von Hand bei DeepSign hochladen» (#847, Auflage 2196): neuer Gegenstand «signature_upload».
   Der Rückweg löscht dessen Einträge, auch zurückgezogene, weil die frühere Regel sie nicht zulässt. */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::replaceChecks('school_approvals', [
            'school_approvals_subject_check' => '"subject" in (\'digital_signature\', \'signature_upload\', \'board_letter\', \'class_letter\', \'primary_heads\')',
        ]);
    }

    public function down(): void
    {
        DB::table('school_approvals')->where('subject', 'signature_upload')->delete();
        StrictSchema::replaceChecks('school_approvals', [
            'school_approvals_subject_check' => '"subject" in (\'digital_signature\', \'board_letter\', \'class_letter\', \'primary_heads\')',
        ]);
    }
};
