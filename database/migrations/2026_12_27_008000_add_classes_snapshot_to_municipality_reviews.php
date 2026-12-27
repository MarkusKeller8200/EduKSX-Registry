<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Prüfstand je Bestätigung «Klassen und Lehrpersonen geprüft» (#690): zeigt später, was sich seither geändert hat. Enthält
| Klassennamen, IDs und Prüfwerte (HMAC) zu Name und Adresse der Lehrpersonen, nie Namen oder Adressen selbst.
| Additiv und nullable: bestehende Bestätigungen haben keinen Prüfstand und gelten weiter.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_municipality_reviews', function (Blueprint $t): void {
            $t->json('classes_snapshot')->nullable();
        }, []);
    }

    public function down(): void
    {
        Schema::table('transition_municipality_reviews', function (Blueprint $t): void {
            $t->dropColumn('classes_snapshot');
        });
    }
};
