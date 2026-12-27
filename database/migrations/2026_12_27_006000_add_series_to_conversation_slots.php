<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Serie eines Gesprächsfensters (#680, Auflage 1854): Die Fenster eines Tages, die in einem Schritt entstanden sind, tragen
| dieselbe zufällige UUID und lassen sich gemeinsam verschieben oder löschen. Ohne Personenbezug, nie für Eltern sichtbar.
| Additiv und nullable: bestehende und einzelne Fenster gehören zu keiner Serie.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('conversation_slots', function (Blueprint $t): void {
            $t->uuid('series_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversation_slots', function (Blueprint $t): void {
            $t->dropColumn('series_id');
        });
    }
};
