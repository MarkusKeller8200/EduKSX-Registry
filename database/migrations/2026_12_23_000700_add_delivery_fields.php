<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Vermerk je Feld, welche Angaben die Primarverwaltung in der laufenden Lieferung selbst erfasst hat (#322 Paket 5c, DB-Standard
| RS9, Auflage 1421): nur Feldnamen, nie Werte. Bestehende Angaben bleiben ohne Vermerk und sind für sie nicht mehr sichtbar.
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach (['transition_students', 'transition_guardians'] as $table) {
            if (! Schema::hasColumn($table, 'delivery_fields')) {
                StrictSchema::addColumns($table, function (Blueprint $t): void {
                    $t->json('delivery_fields')->nullable();
                });
            }
        }
        // selbsttätig nach Ablauf der Frist geschlossen; completed_by_id wird auch leer, wenn das Konto gelöscht ist
        if (! Schema::hasColumn('municipality_deliveries', 'completed_automatically')) {
            StrictSchema::addColumns('municipality_deliveries', function (Blueprint $t): void {
                $t->boolean('completed_automatically')->default(false);
            });
        }
    }

    public function down(): void
    {
        Schema::table('municipality_deliveries', fn (Blueprint $t) => $t->dropColumn('completed_automatically'));
        foreach (['transition_students', 'transition_guardians'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('delivery_fields'));
        }
    }
};
