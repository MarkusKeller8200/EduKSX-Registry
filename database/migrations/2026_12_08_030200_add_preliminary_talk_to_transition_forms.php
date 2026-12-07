<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Gespräch voraussichtliche Zuteilung (#66, U34, Plan P3): Datum je Kind, erfasst von der Klassenlehrperson. Gehört zu
| keiner Stufe des Zuteilungsentscheids; nur in der Detailansicht, nie in Listen. Abweichung von Datenschutz-Auflage 94
| (Entscheid U34, erneut prüfen in #45). Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->date('preliminary_talk_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transition_forms', function (Blueprint $t): void {
            $t->dropColumn('preliminary_talk_on');
        });
    }
};
