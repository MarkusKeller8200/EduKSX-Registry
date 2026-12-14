<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Kalender-Abo der Klassenlehrperson (#290, Paket L4, Entscheid F2 Markus 14.12.2026, Auflage 1142): Adresse des
| veröffentlichten Kalenders (z. B. Outlook «Kalender veröffentlichen», ICS-Link). Geheim (wer die Adresse kennt, sieht den
| Kalender), deshalb verschlüsselt mit dem App-Schlüssel und Datenklasse X (Historie ohne Wert). Die Registry holt den
| Kalender nur auf Anfrage der KLP ab, gibt nur belegte Zeiten weiter und speichert vom Inhalt nichts. Gelöscht von der
| KLP («Entfernen») und beim Abschluss der Einschulung. Additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_teachers', function (Blueprint $t): void {
            $t->text('calendar_feed_url')->nullable();
        }, []);
    }

    public function down(): void
    {
        Schema::table('transition_teachers', function (Blueprint $t): void {
            $t->dropColumn('calendar_feed_url');
        });
    }
};
