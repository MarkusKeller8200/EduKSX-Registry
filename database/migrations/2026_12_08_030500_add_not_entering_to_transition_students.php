<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Stand «nicht eintretend» (#67, U31, Plan P5): Zeitpunkt, ab dem ein Kind nicht in die Sekundarschule eintritt. Kein Grund
| gespeichert (Gymnasium, Privatschule, Wegzug sind heikel und für den Zweck nicht nötig, Datenschutz-Auflagen 93, 194).
| Index für Listen und Zählungen je Einschulung (eintretende Kinder: not_entering_at is null). Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_students', function (Blueprint $t): void {
            $t->timestamp('not_entering_at')->nullable();
            $t->index(['transition_round_id', 'not_entering_at'], 'transition_students_round_not_entering_index');
        });
    }

    public function down(): void
    {
        Schema::table('transition_students', function (Blueprint $t): void {
            $t->dropIndex('transition_students_round_not_entering_index');
        });
        Schema::table('transition_students', fn (Blueprint $t) => $t->dropColumn('not_entering_at'));
    }
};
