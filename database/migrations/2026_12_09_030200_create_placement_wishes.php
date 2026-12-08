<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Ein- und Umteilungswünsche der Eltern (#115, Schritt 10, Paket P3): Art (Schulhaus, Klasse, mit wem), Wunsch,
| eingegangen am, Ergebnis (offen, berücksichtigt, nicht berücksichtigt) mit Grund. Grundlage der Klasseneinteilung (#31).
|
| - content und outcome_reason verschlüsselt (der Wunsch kann Namen anderer Kinder enthalten, Auflage 265); kind,
|   received_on und outcome im Klartext mit CHECK
| - ein Grund nur bei einem Ergebnis ausser «offen»
| - Fremdschlüssel zusammengesetzt auf transition_students mit «cascade» (gelöscht mit dem Kind bzw. der Einschulung;
|   «nicht eintretend» löscht sofort, Auflage 267); created_by_id einfacher Fremdschlüssel auf users, «set null»
|
| down() bricht ab, sobald Wünsche bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('placement_wishes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->string('kind', 20);
            // verschlüsselt
            $t->text('content');
            $t->date('received_on')->nullable();
            $t->string('outcome', 20)->default('open');
            // verschlüsselt
            $t->text('outcome_reason')->nullable();
            $t->uuid('created_by_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'placement_wishes_org_id_unique');
            $t->index(['organization_id', 'transition_student_id'], 'placement_wishes_student_index');
            $t->index('created_by_id', 'placement_wishes_created_by_index');
            $t->foreign(['organization_id', 'transition_student_id'], 'placement_wishes_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign('created_by_id', 'placement_wishes_created_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('placement_wishes', [
            'placement_wishes_kind_check' => '"kind" in (\'school_house\', \'class\', \'companion\')',
            'placement_wishes_outcome_check' => '"outcome" in (\'open\', \'considered\', \'not_considered\')',
            'placement_wishes_reason_check' => '"outcome_reason" is null or "outcome" <> \'open\'',
            'placement_wishes_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('placement_wishes') && DB::table('placement_wishes')->exists()) {
            throw new RuntimeException('Es bestehen Einteilungswünsche. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('placement_wishes');
    }
};
