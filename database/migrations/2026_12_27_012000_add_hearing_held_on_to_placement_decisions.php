<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Datum der durchgeführten Anhörung vor der Schulpflege (#706, U92), nur bei Stufe 3. Additiv und nullable, ohne Inhalt, Begründung
| oder Akten. Der geplante Termin (board_hearings) wird weiterhin mit dem Entscheid gelöscht; das Datum bleibt im Verfahrensverlauf.
| Die Reihenfolge der Daten prüft BoardDecisionService.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('placement_decisions', function (Blueprint $t): void {
            $t->date('hearing_held_on')->nullable();
        }, [
            'hearing_held_on' => ['placement_decisions_hearing_held_check', '"hearing_held_on" is null or "stage" = 3'],
        ]);
    }

    public function down(): void
    {
        Schema::table('placement_decisions', function (Blueprint $t): void {
            $t->dropColumn('hearing_held_on');
        });
    }
};
