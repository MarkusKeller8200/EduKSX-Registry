<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Abteilungswunsch der Eltern beim ZE1 ohne Einigung (#214, Entscheid U50, Auflagen 672–675): die Abteilung, welche die
| Eltern statt des Antrags wünschen, zur Vorbereitung des zweiten Gesprächs (Lehrperson der Sek mit passender
| Abteilung). Nur Stufe 1, nur bei «nicht einverstanden» (sonst leert das Modell den Wert). Verschlüsselt wie
| «division» (Datenklasse S), deshalb ohne CHECK; Werte prüft der Code gegen das Sek-Modell der Einschulung.
| Gelöscht mit dem Entscheid bzw. dem Kind. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('placement_decisions', function (Blueprint $t): void {
            // verschlüsselt
            $t->text('parent_division')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('placement_decisions', function (Blueprint $t): void {
            $t->dropColumn('parent_division');
        });
    }
};
