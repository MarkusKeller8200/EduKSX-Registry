<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Schulleitung je Schulhaus der Sekundarschule (#221, Kontrollpunkt 1.3, Auflagen 700–703): ordnet Konten mit der Rolle
| school_head einem Sek-Schulhaus zu. Grundlage für die Weiterleitung von Anfragen an die zuständige Schulleitung (#229).
| Nur Bezug Konto ↔ Schulhaus, keine weiteren Angaben. Die Rolle prüft die App (App\Transition\ClassAssignment\
| SecondarySchoolHouseHeads), weil sie sich am Konto ändern kann; Konten ohne Rolle school_head zählen nie.
|
| - Schulhaus und Konto über (organization_id, id): keine Zuordnung über Schulen hinweg
| - gelöscht mit dem Schulhaus bzw. mit dem Konto («cascade»)
|
| down() bricht ab, sobald Zuordnungen bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secondary_school_house_heads', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('secondary_school_house_id');
            $t->uuid('user_id');
            $t->timestamps();
            $t->unique(['organization_id', 'secondary_school_house_id', 'user_id'], 'secondary_school_house_heads_unique');
            $t->index(['organization_id', 'user_id'], 'secondary_school_house_heads_user_index');
            $t->foreign(['organization_id', 'secondary_school_house_id'], 'secondary_school_house_heads_house_fk')
                ->references(['organization_id', 'id'])->on('secondary_school_houses')->cascadeOnDelete();
            $t->foreign(['organization_id', 'user_id'], 'secondary_school_house_heads_user_fk')
                ->references(['organization_id', 'id'])->on('users')->cascadeOnDelete();
        });
        StrictSchema::harden('secondary_school_house_heads', []);
    }

    public function down(): void
    {
        if (Schema::hasTable('secondary_school_house_heads') && DB::table('secondary_school_house_heads')->exists()) {
            throw new RuntimeException('Es bestehen Zuordnungen von Schulleitungen zu Schulhäusern. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('secondary_school_house_heads');
    }
};
