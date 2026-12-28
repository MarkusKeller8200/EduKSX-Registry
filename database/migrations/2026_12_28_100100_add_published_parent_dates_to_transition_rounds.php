<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Termine auf der öffentlichen Seite für Eltern (#724, U106): additiv und nullable.
|
| - info_event_place: Zeit und Ort der Infoveranstaltung, öffentlich, keine Angaben zu Personen
| - parent_dates_published_at: seit wann die Termine öffentlich sind; leer = nicht freigegeben
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->string('info_event_place', 200)->nullable();
            $t->timestamp('parent_dates_published_at')->nullable();
        }, []);
    }

    public function down(): void
    {
        Schema::table('transition_rounds', fn (Blueprint $t) => $t->dropColumn(['info_event_place', 'parent_dates_published_at']));
    }
};
