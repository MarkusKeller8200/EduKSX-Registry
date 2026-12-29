<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Angaben im Elternzugang, zweite Runde (#874, U124):
|
| - transition_students.schooling_reviewed_at: Zeitpunkt, an dem die Klassenlehrperson «Schule und Unterricht» geprüft hat.
| - transition_guardians.address_released_at: Haken der Schulverwaltung Primar «Darf die Adresse des Kindes sehen», ohne Grund.
|
| down() verwirft beides: Ohne Haken bleibt die Adresse verborgen (sicherer Fall).
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_students', function (Blueprint $t): void {
            $t->timestamp('schooling_reviewed_at')->nullable();
        });
        StrictSchema::addColumns('transition_guardians', function (Blueprint $t): void {
            $t->timestamp('address_released_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transition_guardians', fn (Blueprint $t) => $t->dropColumn('address_released_at'));
        Schema::table('transition_students', fn (Blueprint $t) => $t->dropColumn('schooling_reviewed_at'));
    }
};
