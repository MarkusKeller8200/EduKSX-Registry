<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Datenübernahme einer Einschulung (#645): letzter Download je Datei und die Bestätigung, dass die Daten im Zielsystem
| liegen. Höchstens eine Zeile je Einschulung und Art, nur Zeit und Anzahl. Wer es war, steht im Sicherheitsprotokoll.
| Gelöscht mit der Einschulung.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transition_data_transfers', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->string('kind', 20);
            $t->timestamp('recorded_at');
            $t->unsignedInteger('student_count')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'transition_round_id', 'kind'], 'transition_data_transfers_unique');
            $t->foreign(['organization_id', 'transition_round_id'], 'transition_data_transfers_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
        });
        StrictSchema::harden('transition_data_transfers', [
            'transition_data_transfers_kind_check' => '"kind" in (\'list\', \'cmi\', \'escola\', \'confirmed\')',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('transition_data_transfers');
    }
};
