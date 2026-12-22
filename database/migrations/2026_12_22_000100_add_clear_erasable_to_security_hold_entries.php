<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leerbare Angabe unter einem Halt vormerken (#410). Bestehende Instanzen haben 2026_12_19_000100 schon ausgeführt, als
 * `security_hold_entries` noch fehlte; dort wurde `clear_erasable` übersprungen. Neue Instanzen haben die Spalte bereits.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('security_hold_entries') && ! Schema::hasColumn('security_hold_entries', 'clear_erasable')) {
            StrictSchema::addColumns('security_hold_entries', function (Blueprint $t) {
                $t->boolean('clear_erasable')->default(false);
            });
        }
    }

    public function down(): void
    {
        // Die Spalte gehört zu 2026_12_19_000100 und bleibt.
    }
};
