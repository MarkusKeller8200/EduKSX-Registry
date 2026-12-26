<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Übertrittsgespräche, Entscheid der Behörde bei Uneinigkeit und erster Umstufungstermin im Terminplan (#580). Nur
| Termine, keine Personendaten. Additiv und nullable: bestehende Einschulungen bleiben unverändert.
*/
return new class extends Migration
{
    private const COLUMNS = ['transfer_talks_from_on', 'transfer_talks_to_on', 'board_decision_due_on', 'first_regrading_on'];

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
