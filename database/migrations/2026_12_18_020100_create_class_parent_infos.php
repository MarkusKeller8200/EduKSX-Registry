<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Elterninfo der Klassenlehrperson (#291, Paket L5, Entscheide F1/F4 Markus 14.12.2026, Auflagen 1110, 1120–1122): je
| Klasse höchstens ein Eintrag.
|
| - subject, intro: Betreff und Einleitung der Einladung, frei formuliert von der KLP (Hinweis «keine Namen, Noten»).
|   Verschlüsselt (App-Schlüssel), weil Freitext; Länge prüft der Dienst. Der feste Rahmen (Anrede, Link, Gültigkeit,
|   Code-Hinweis, «nicht weiterleiten») kommt immer aus der Vorlage.
| - provisional_released_at: Freigabe der provisorischen Zuteilung für die Eltern dieser Klasse (F1); wirkt nur mit dem
|   Systemschalter in den Haupteinstellungen. Widerrufbar (null).
|
| Gelöscht beim Abschluss der Einschulung und mit Klasse bzw. Einschulung (cascade). down() bricht ab, sobald Einträge
| bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_parent_infos', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('transition_class_id');
            $t->text('subject')->nullable();
            $t->text('intro')->nullable();
            $t->timestamp('provisional_released_at')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'class_parent_infos_org_id_unique');
            $t->unique(['organization_id', 'transition_class_id'], 'class_parent_infos_class_unique');
            $t->index(['organization_id', 'transition_round_id'], 'class_parent_infos_round_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'class_parent_infos_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_class_id'], 'class_parent_infos_class_fk')
                ->references(['organization_id', 'id'])->on('transition_classes')->cascadeOnDelete();
        });
        StrictSchema::harden('class_parent_infos', [
            'class_parent_infos_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('class_parent_infos') && DB::table('class_parent_infos')->exists()) {
            throw new RuntimeException('Es bestehen Elterninfos der Klassen. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('class_parent_infos');
    }
};
