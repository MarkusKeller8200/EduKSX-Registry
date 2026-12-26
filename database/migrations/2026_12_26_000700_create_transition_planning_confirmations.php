<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Bestätigung der Planung vor dem Eröffnen (#571): höchstens eine Zeile je Einschulung und Punkt, mit Person, Zeit und
| Prüfwert (HMAC) über die bestätigten Angaben. Der Stand ergibt sich beim Lesen aus dem Vergleich mit den heutigen
| Angaben. Gelöscht mit der Einschulung; die Person als einfacher Fremdschlüssel mit SET NULL.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transition_planning_confirmations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->string('point', 30);
            $t->uuid('confirmed_by_id')->nullable();
            $t->timestamp('confirmed_at');
            $t->char('fingerprint', 64);
            $t->timestamps();
            $t->unique(['organization_id', 'transition_round_id', 'point'], 'transition_planning_confirmations_unique');
            $t->index('confirmed_by_id', 'transition_planning_confirmations_confirmed_by_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'transition_planning_confirmations_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign('confirmed_by_id', 'transition_planning_confirmations_confirmed_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('transition_planning_confirmations', [
            'transition_planning_confirmations_point_check' => '"point" in (\'schedule\', \'school_model\', \'administration_contact\', \'technology_contact\', \'mail_server\')',
            'transition_planning_confirmations_fingerprint_check' => 'length("fingerprint") = 64',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('transition_planning_confirmations');
    }
};
