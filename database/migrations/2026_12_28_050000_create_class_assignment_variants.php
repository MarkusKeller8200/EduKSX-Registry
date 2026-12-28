<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Varianten der Klasseneinteilung (#757): Entwürfe, die nichts bewirken, bis eine Person sie übernimmt.
|
| - label A bis E statt eines Namens: kein Freitext über Personen, und das UNIQUE je Einschulung begrenzt auf fünf
| - Platz: Schulhaus ODER Klasse; das Schulhaus einer Klasse folgt aus der Klasse und kann ihr so nicht widersprechen
| - Alle Verweise der Plätze mit Kaskade: Ein Entwurf sperrt das Löschen einer Klasse nicht. SET NULL verletzte den CHECK.
|
| down() bricht ab, sobald Varianten bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_assignment_variants', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->string('label', 1);
            $t->string('origin', 20);
            $t->uuid('created_by_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'class_assignment_variants_org_id_unique');
            $t->unique(['organization_id', 'transition_round_id', 'id'], 'class_assignment_variants_round_id_unique');
            $t->unique(['organization_id', 'transition_round_id', 'label'], 'class_assignment_variants_label_unique');
            $t->index('created_by_id', 'class_assignment_variants_created_by_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'class_assignment_variants_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign('created_by_id', 'class_assignment_variants_created_by_fk')->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('class_assignment_variants', [
            'class_assignment_variants_label_check' => "\"label\" in ('A', 'B', 'C', 'D', 'E')",
            'class_assignment_variants_origin_check' => "\"origin\" in ('current', 'empty', 'suggestion')",
            'class_assignment_variants_lock_version_check' => '"lock_version" >= 0',
        ]);

        Schema::create('class_assignment_variant_places', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('class_assignment_variant_id');
            $t->uuid('transition_student_id');
            $t->uuid('secondary_school_house_id')->nullable();
            $t->uuid('secondary_class_id')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'class_assignment_variant_places_org_id_unique');
            $t->unique(['organization_id', 'transition_round_id', 'class_assignment_variant_id', 'transition_student_id'], 'class_assignment_variant_places_student_unique');
            $t->index(['organization_id', 'transition_round_id', 'transition_student_id'], 'class_assignment_variant_places_student_index');
            $t->index(['organization_id', 'transition_round_id', 'secondary_class_id'], 'class_assignment_variant_places_class_index');
            $t->index(['organization_id', 'secondary_school_house_id'], 'class_assignment_variant_places_house_index');
            $t->foreign(['organization_id', 'transition_round_id', 'class_assignment_variant_id'], 'class_assignment_variant_places_variant_fk')
                ->references(['organization_id', 'transition_round_id', 'id'])->on('class_assignment_variants')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_round_id', 'transition_student_id'], 'class_assignment_variant_places_student_fk')
                ->references(['organization_id', 'transition_round_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_round_id', 'secondary_class_id'], 'class_assignment_variant_places_class_fk')
                ->references(['organization_id', 'transition_round_id', 'id'])->on('secondary_classes')->cascadeOnDelete();
            $t->foreign(['organization_id', 'secondary_school_house_id'], 'class_assignment_variant_places_house_fk')
                ->references(['organization_id', 'id'])->on('secondary_school_houses')->cascadeOnDelete();
        });
        StrictSchema::harden('class_assignment_variant_places', [
            'class_assignment_variant_places_target_check' => '("secondary_school_house_id" is null) <> ("secondary_class_id" is null)',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('class_assignment_variants') && DB::table('class_assignment_variants')->exists()) {
            throw new RuntimeException('Es bestehen Varianten der Klasseneinteilung. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('class_assignment_variant_places');
        Schema::dropIfExists('class_assignment_variants');
    }
};
