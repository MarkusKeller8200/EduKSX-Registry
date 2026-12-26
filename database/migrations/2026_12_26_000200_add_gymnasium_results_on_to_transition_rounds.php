<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Prüfungsentscheide Gymnasium im Terminplan (#569). Nur ein Termin, keine Personendaten. Additiv und nullable.
*/
return new class extends Migration
{
    private const COLUMNS = ['gymnasium_results_on'];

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
