<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Grund, warum vor dem Entscheid der Schulpflege keine Anhörung festgehalten ist (#830, U126), nur bei Stufe 3 und nur ohne Datum
| der Anhörung. Additiv und nullable: Entscheide von früher bleiben ohne Grund gültig.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('placement_decisions', function (Blueprint $t): void {
            $t->string('hearing_absence', 20)->nullable();
        }, [
            'hearing_absence' => ['placement_decisions_hearing_absence_check', '"hearing_absence" is null or ("stage" = 3 and "hearing_held_on" is null and "hearing_absence" in (\'waived\', \'not_attended\'))'],
        ]);
    }

    public function down(): void
    {
        Schema::table('placement_decisions', function (Blueprint $t): void {
            $t->dropColumn('hearing_absence');
        });
    }
};
