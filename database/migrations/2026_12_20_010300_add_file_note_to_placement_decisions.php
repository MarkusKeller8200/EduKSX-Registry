<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Aktennotiz zum Zweitgespräch (#325, U68, Auflage 1234): Freitext der Klassenlehrperson am Zuteilungsentscheid 2,
| höchstens 1000 Zeichen (die Anwendung prüft), verschlüsselt mit dem App-Schlüssel wie die Gesprächsbemerkung, darum
| ohne CHECK auf den Inhalt. Historie ohne Wert (Klasse S), gelöscht mit dem Zuteilungsentscheid, bei «nicht
| eintretend» und im Lösch-Job mit den Zuteilungsdaten. down() bricht ab, solange Notizen bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('placement_decisions', function (Blueprint $t): void {
            $t->text('file_note')->nullable();
        }, []);
    }

    public function down(): void
    {
        if (Schema::hasColumn('placement_decisions', 'file_note') && DB::table('placement_decisions')->whereNotNull('file_note')->exists()) {
            throw new RuntimeException('Es bestehen Aktennotizen zum Zweitgespräch. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::table('placement_decisions', function (Blueprint $t): void {
            $t->dropColumn('file_note');
        });
    }
};
