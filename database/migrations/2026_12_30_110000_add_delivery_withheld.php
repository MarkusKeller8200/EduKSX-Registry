<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Felder, deren Wert die Sekundarschule entfernt hat (#905, Auflage 2401): nur Feldnamen, nie Werte. Die Primarverwaltung sieht dort
| weiterhin «Nicht sichtbar» statt eines leeren Felds. Schon früher Entferntes bleibt ohne Vermerk.
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach (['transition_students', 'transition_guardians'] as $table) {
            if (! Schema::hasColumn($table, 'delivery_withheld')) {
                StrictSchema::addColumns($table, function (Blueprint $t): void {
                    $t->json('delivery_withheld')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['transition_students', 'transition_guardians'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('delivery_withheld'));
        }
    }
};
