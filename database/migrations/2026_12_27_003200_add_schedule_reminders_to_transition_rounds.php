<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Fristen, an die die verantwortliche Person erinnert ist (#668): Terminfeld → Datum der Frist, ohne Person.
| Additiv und nullable: bestehende Einschulungen beginnen ohne Vermerk.
*/
return new class extends Migration
{
    private const COLUMNS = ['schedule_reminders'];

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
