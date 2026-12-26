<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Interner Hinweis je Termin (#573): Terminfeld → kurzer Freitext. Nur für die Verwaltung Sek. Additiv und nullable:
| bestehende Einschulungen bleiben ohne Hinweise.
*/
return new class extends Migration
{
    private const COLUMNS = ['schedule_notes'];

    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            foreach (self::COLUMNS as $column) {
                $t->json($column)->nullable();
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
