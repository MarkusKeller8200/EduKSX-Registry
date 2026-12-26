<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Vorinformation an Primarschulen und Lehrpersonen im Terminplan (#577). Nur ein Termin, keine Personendaten. Additiv und
| nullable: bestehende Einschulungen bleiben unverändert.
*/
return new class extends Migration
{
    private const COLUMNS = ['pre_information_on'];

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
