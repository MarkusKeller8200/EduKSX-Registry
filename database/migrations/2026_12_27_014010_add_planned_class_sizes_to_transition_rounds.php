<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Geplante Klassengrösse je Abteilung (#709): Abteilung bzw. «mixed» → Plätze je Klasse, für die Kapazität der
| Sek-Schulhäuser. Keine Personendaten. Additiv und nullable: Ohne Angabe zeigt die Seite keine Kapazität.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->json('planned_class_sizes')->nullable();
        }, []);
    }

    public function down(): void
    {
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropColumn('planned_class_sizes');
        });
    }
};
