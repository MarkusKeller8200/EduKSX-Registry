<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Schulhäuser der Sekundarschule für die Klasseneinteilung (#31, K1, Entscheid F1): dauerhaft je Schule, befristete
| Ausnahme zu KONZEPT-REGISTRY R6, bis connect Schulhäuser liefert (platform_id für den Abgleich).
|
| - name_key: normalisierter Name (App\Transition\NameKey), eindeutig je Organisation
| - Schulhäuser mit Klassen werden nicht gelöscht, sondern archiviert (archived_at); der Fremdschlüssel der Klassen
|   («no action») verhindert das Löschen zusätzlich
| - sort_order für die Reihenfolge in Listen und Übersicht
|
| down() bricht ab, sobald Schulhäuser bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secondary_school_houses', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('name', 120);
            $t->string('name_key', 120);
            $t->integer('sort_order')->default(0);
            $t->timestamp('archived_at')->nullable();
            // Schulhaus in connect (Core C7), leer bis zur Synchronisation
            $t->uuid('platform_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'secondary_school_houses_org_id_unique');
            $t->unique(['organization_id', 'name_key'], 'secondary_school_houses_name_key_unique');
            $t->unique(['organization_id', 'platform_id'], 'secondary_school_houses_platform_unique');
        });
        StrictSchema::harden('secondary_school_houses', [
            'secondary_school_houses_name_check' => 'length("name") between 1 and 120',
            'secondary_school_houses_name_key_check' => 'length("name_key") between 1 and 120',
            'secondary_school_houses_sort_order_check' => '"sort_order" >= 0',
            'secondary_school_houses_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('secondary_school_houses') && DB::table('secondary_school_houses')->exists()) {
            throw new RuntimeException('Es bestehen Sek-Schulhäuser. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('secondary_school_houses');
    }
};
