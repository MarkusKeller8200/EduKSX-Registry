<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Anmeldung an einer Sportschule im Übertrittsformular (#324, U67) neben Gymnasium und Privatschule. Wie diese ohne
| Wert in der Historie und bei «nicht eintretend» zurückgesetzt (Auflagen 203, 1230). Additiv mit Vorgabe false.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->boolean('is_registered_sport_school')->default(false);
        }, []);
    }

    public function down(): void
    {
        Schema::table('transition_forms', function (Blueprint $t): void {
            $t->dropColumn('is_registered_sport_school');
        });
    }
};
