<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Zeitplan für Gespräche ohne Einigung (#213, Entscheid U49, Auflage 670): «Meldung Gespräche ohne Einigung bis» und
| «Zweitgespräche ab», je Einschulung frei wählbar (lokale Vereinbarung zwischen Primar und Sek). Nur Termine, keine
| Personendaten. Die Reihenfolge prüft der Code als Hinweis (App\Transition\Process\RoundSchedule). Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->date('second_talk_report_due_on')->nullable();
            $t->date('second_talks_from_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropColumn(['second_talk_report_due_on', 'second_talks_from_on']);
        });
    }
};
