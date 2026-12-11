<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Formular der Klassenlehrperson in Schritten (#193, Paket Z2 aus #189): Vermerk «Mit den Eltern geprüft» im Schritt
| «Daten prüfen». Nur der Zeitpunkt, keine Kopie der geprüften Angaben (Auflage 602). Gesetzt und gelöscht mit dem
| normalen Speichern; das Wiederöffnen durch die Verwaltung behält ihn. Additiv, PostgreSQL und SQLite.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->timestamp('data_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transition_forms', function (Blueprint $t): void {
            $t->dropColumn('data_checked_at');
        });
    }
};
