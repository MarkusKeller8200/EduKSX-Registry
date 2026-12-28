<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Kurzer Hinweis der Eltern zum Grund ihres Einteilungsgesuchs (#746, U102): verschlüsselt, nur aus dem Elternzugang, nur
| zusammen mit einem Grund aus der Liste und nie zu «nicht mit Kind». Additiv und nullable. down() bricht ab, solange es
| Hinweise gibt.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('placement_wishes', function (Blueprint $t): void {
            // verschlüsselt
            $t->text('reason_note')->nullable();
        }, [
            'reason_note' => ['placement_wishes_reason_note_check', '"reason_note" is null or ("source" = \'parent\' and "reason_code" is not null and "kind" <> \'not_with_student\')'],
        ]);
    }

    public function down(): void
    {
        if (DB::table('placement_wishes')->whereNotNull('reason_note')->exists()) {
            throw new RuntimeException('Es bestehen Hinweise der Eltern zu Einteilungsgesuchen. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::table('placement_wishes', fn (Blueprint $t) => $t->dropColumn('reason_note'));
    }
};
