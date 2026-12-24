<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Meldung zum Übertritt an EduKSX-Ident (#510 Paket 3, KONZEPT-IDENT UT3, UT8, Auflagen 1509, 1511, 1512):
| - reported_at: erster Versuch einer Meldung. Leer heisst: Ident kennt den Übertritt sicher nicht.
| - confirmed_sequence, confirmed_at: zuletzt von Ident bestätigte Nummer.
| - final_report: letzter Stand beim Abschluss, nur zufällige Kennungen ohne Zuordnung zu Klasse oder Gemeinde. So bleibt eine wiederholte
|   Meldung gleich, auch wenn die Schule die Einschulung wieder öffnet und Klassen ändert.
| Additiv: Früherer Code kennt die Spalten nicht.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_scopes', function (Blueprint $t): void {
            $t->timestamp('reported_at')->nullable();
            $t->integer('confirmed_sequence')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->text('final_report')->nullable();
        }, [
            'confirmed_sequence' => ['transition_scopes_confirmed_sequence_check', '"confirmed_sequence" is null or "confirmed_sequence" >= 1'],
        ]);
    }

    public function down(): void
    {
        Schema::table('transition_scopes', fn (Blueprint $t) => $t->dropColumn(['reported_at', 'confirmed_sequence', 'confirmed_at', 'final_report']));
    }
};
