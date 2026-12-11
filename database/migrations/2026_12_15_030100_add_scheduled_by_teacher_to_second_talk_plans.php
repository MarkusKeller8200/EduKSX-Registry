<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Termin des Zweitgesprächs durch die Klassenlehrperson (#215, Entscheid U51, Auflagen 676–680): Die Verwaltung Sek
| teilt die Lehrperson der Sek zu, den Termin legt die Klassenlehrperson nach dem Vorgespräch fest. scheduled_by_teacher
| hält fest, wer den aktuellen Termin eingetragen hat (Anzeige «von der Klassenlehrperson eingetragen»), ohne Person.
| secondary_notified_at: wann die Lehrperson der Sek zuletzt tatsächlich eine Mitteilung erhalten hat (Text «geändert»
| nur, wenn sie schon eine bekommen hat; verzögerte Mitteilungen der KLP werden zusammengefasst, Auflage 679).
| Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('second_talk_plans', function (Blueprint $t): void {
            $t->boolean('scheduled_by_teacher')->default(false);
            $t->timestamp('secondary_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('second_talk_plans', function (Blueprint $t): void {
            $t->dropColumn(['scheduled_by_teacher', 'secondary_notified_at']);
        });
    }
};
