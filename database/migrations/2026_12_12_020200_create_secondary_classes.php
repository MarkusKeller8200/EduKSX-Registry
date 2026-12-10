<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Geplante 1.-Sek-Klassen je Einschulung (#31, K1, Entscheid F1): von Hand erfasst bzw. aus der letzten Einschulung
| übernommen, bis connect Klassen liefert (platform_id).
|
| - Einschulung «cascade» (mit der Einschulung gelöscht), Schulhaus «no action» (Schulhaus mit Klassen nicht löschbar;
|   NO ACTION statt RESTRICT, damit die Kaskade beim Löschen der Einschulung gelingt)
| - name_key eindeutig je Organisation, Einschulung und Schulhaus («1a» und «1 A» sind dieselbe Klasse)
| - division: Abteilung der Klasse, optional (Entscheid F6: nur Warnung bei Abweichung); im Klartext mit CHECK, angezeigt
|   nur mit placement_decisions.read_sensitive (Auflage 524)
| - UNIQUE (organization_id, transition_round_id, id) und (organization_id, secondary_school_house_id, id) als Ziel der
|   zusammengesetzten Fremdschlüssel der Einteilung (gleiche Einschulung, gleiches Schulhaus)
|
| down() bricht ab, sobald Klassen bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secondary_classes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('secondary_school_house_id');
            $t->string('name', 40);
            $t->string('name_key', 40);
            $t->string('division', 1)->nullable();
            $t->integer('sort_order')->default(0);
            // Klasse in connect (Core C7), leer bis zur Synchronisation
            $t->uuid('platform_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'secondary_classes_org_id_unique');
            $t->unique(['organization_id', 'transition_round_id', 'id'], 'secondary_classes_round_id_unique');
            $t->unique(['organization_id', 'secondary_school_house_id', 'id'], 'secondary_classes_house_id_unique');
            $t->unique(['organization_id', 'transition_round_id', 'secondary_school_house_id', 'name_key'], 'secondary_classes_name_key_unique');
            $t->unique(['organization_id', 'platform_id'], 'secondary_classes_platform_unique');
            $t->foreign(['organization_id', 'transition_round_id'], 'secondary_classes_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'secondary_school_house_id'], 'secondary_classes_house_fk')
                ->references(['organization_id', 'id'])->on('secondary_school_houses')->noActionOnDelete();
        });
        StrictSchema::harden('secondary_classes', [
            'secondary_classes_name_check' => 'length("name") between 1 and 40',
            'secondary_classes_name_key_check' => 'length("name_key") between 1 and 40',
            'secondary_classes_division_check' => '"division" is null or "division" in (\'A\', \'B\', \'C\')',
            'secondary_classes_sort_order_check' => '"sort_order" >= 0',
            'secondary_classes_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('secondary_classes') && DB::table('secondary_classes')->exists()) {
            throw new RuntimeException('Es bestehen Sek-Klassen. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('secondary_classes');
    }
};
