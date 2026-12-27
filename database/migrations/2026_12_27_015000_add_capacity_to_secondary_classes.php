<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Kapazität einer Sek-Klasse (#710), freiwillig: Ohne Wert gilt die geplante Klassengrösse der Abteilung
| (transition_rounds.planned_class_sizes, #709). Keine Personendaten. Additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('secondary_classes', function (Blueprint $t): void {
            $t->smallInteger('capacity')->nullable();
        }, [
            'capacity' => ['secondary_classes_capacity_check', '"capacity" is null or "capacity" between 1 and 40'],
        ]);
    }

    public function down(): void
    {
        Schema::table('secondary_classes', function (Blueprint $t): void {
            $t->dropColumn('capacity');
        });
    }
};
