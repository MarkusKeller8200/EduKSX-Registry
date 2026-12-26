<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Weitere Termine des Terminplans (#563): Aufnahmeprüfung Gymnasium, Einteilung durch die Sekundarschule (von, bis).
| Nur Termine, keine Personendaten. Additiv und nullable; bestehende Einschulungen bleiben ohne Wert. «bis» nicht vor
| «von» prüft der Code beim Speichern des Terminplans.
*/
return new class extends Migration
{
    private const COLUMNS = ['gymnasium_exam_on', 'placement_from_on', 'placement_to_on'];

    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            foreach (self::COLUMNS as $column) {
                $t->date($column)->nullable();
            }
        }, []);
    }

    public function down(): void
    {
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropColumn(self::COLUMNS);
        });
    }
};
