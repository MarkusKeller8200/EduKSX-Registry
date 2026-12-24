<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Meldung des Übertritts an EduKSX-Ident (#510 Paket 3, KONZEPT-IDENT UT2, UT3, UT8, Auflagen 1509, 1511):
| - reporting_since: ab wann dieser Übertritt an Ident gemeldet wird. Leer heisst nie; ein späteres Ausschalten leert die Spalte nicht,
|   damit ein ausstehender Abschluss weiter hinausgeht.
| - confirmed_sequence: Nummer des Standes, den Ident zuletzt bestätigt hat (schreibt erst Paket 4).
| Bestehende Übertritte bleiben ohne Meldung. Additiv: Früherer Code kennt die Spalten nicht.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_scopes', function (Blueprint $t): void {
            $t->timestamp('reporting_since')->nullable();
            $t->integer('confirmed_sequence')->nullable();
        }, ['confirmed_sequence' => ['transition_scopes_confirmed_sequence_check', '"confirmed_sequence" is null or "confirmed_sequence" >= 1']]);
    }

    public function down(): void
    {
        Schema::table('transition_scopes', fn (Blueprint $t) => $t->dropColumn(['reporting_since', 'confirmed_sequence']));
    }
};
