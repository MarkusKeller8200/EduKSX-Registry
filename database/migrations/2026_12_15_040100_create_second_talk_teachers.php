<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Lehrpersonen der Sekundarschule für Zweitgespräche (#216, Entscheid U52, Auflagen 681–684): Die Schulleitung der Sek
| meldet je Einschulung, wer für Zweitgespräche zur Verfügung steht; die ZE2-Planung wählt daraus. Befristete Ausnahme
| zum Nichtziel «Stammdaten führt connect» (U52): nur Name und dienstliche Adresse, keine weiteren Merkmale.
|
| - email verschlüsselt; email_hash = HMAC-SHA256 mit dem App-Schlüssel über die kleingeschriebene Adresse (Auflage 682),
|   eindeutig je Einschulung
| - Einschulung: (organization_id, transition_round_id) → transition_rounds «cascade» (gelöscht mit der Einschulung);
|   kein Bezug zu second_talk_plans: Entfernen aus der Liste ändert keine Planung (Auflage 684)
|
| down() bricht ab, sobald Einträge bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('second_talk_teachers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->string('name', 200);
            // verschlüsselt
            $t->text('email');
            $t->string('email_hash', 64);
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'second_talk_teachers_org_id_unique');
            // deckt auch den Fremdschlüssel auf die Einschulung ab (führende Spalten)
            $t->unique(['organization_id', 'transition_round_id', 'email_hash'], 'second_talk_teachers_email_unique');
            $t->foreign(['organization_id', 'transition_round_id'], 'second_talk_teachers_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
        });
        StrictSchema::harden('second_talk_teachers', [
            'second_talk_teachers_name_check' => 'length("name") between 1 and 200',
            'second_talk_teachers_email_hash_check' => 'length("email_hash") = 64',
            'second_talk_teachers_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('second_talk_teachers') && DB::table('second_talk_teachers')->exists()) {
            throw new RuntimeException('Es bestehen Lehrpersonen für Zweitgespräche. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('second_talk_teachers');
    }
};
