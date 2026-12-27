<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Bestätigte Überschneidungen mit Ferien oder Wochenende (#666): Terminfeld → Prüfwert über Termin und Ferien, ohne Person.
| Additiv und nullable: bestehende Einschulungen beginnen ohne Bestätigung.
*/
return new class extends Migration
{
    private const COLUMNS = ['schedule_confirmations'];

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
