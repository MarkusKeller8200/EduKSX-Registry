<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Regel «Primarschulhaus → Sek-Schulhaus» je Einschulung (#223, Kontrollpunkt 1.5, Auflagen 708–711): optional. Die
| Einteilungsseite schlägt bei Kindern ohne Einteilung das Sek-Schulhaus aus der Regel vor; gespeichert wird nur, was
| die Verwaltung Sek selbst wählt (kein automatisches Einteilen, Auflage 709). Keine Personendaten.
|
| - eine Regel je Einschulung und Primarschulhaus
| - Einschulung «cascade» (gelöscht mit der Einschulung); Primarschulhaus und Sek-Schulhaus «cascade» (eine Regel ohne
|   eines der beiden ist wertlos)
|
| down() bricht ab, sobald Regeln bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secondary_house_rules', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('sending_school_id');
            $t->uuid('secondary_school_house_id');
            $t->timestamps();
            $t->unique(['organization_id', 'transition_round_id', 'sending_school_id'], 'secondary_house_rules_unique');
            $t->index(['organization_id', 'sending_school_id'], 'secondary_house_rules_school_index');
            $t->index(['organization_id', 'secondary_school_house_id'], 'secondary_house_rules_house_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'secondary_house_rules_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'sending_school_id'], 'secondary_house_rules_school_fk')
                ->references(['organization_id', 'id'])->on('sending_schools')->cascadeOnDelete();
            $t->foreign(['organization_id', 'secondary_school_house_id'], 'secondary_house_rules_house_fk')
                ->references(['organization_id', 'id'])->on('secondary_school_houses')->cascadeOnDelete();
        });
        StrictSchema::harden('secondary_house_rules', []);
    }

    public function down(): void
    {
        if (Schema::hasTable('secondary_house_rules') && DB::table('secondary_house_rules')->exists()) {
            throw new RuntimeException('Es bestehen Regeln Primarschulhaus → Sek-Schulhaus. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('secondary_house_rules');
    }
};
