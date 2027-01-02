<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Beilage «Fördermassnahmen» im Zugang ohne Konto (#1044, KONZEPT-IDENT UT9): eine Fassung je Kind, Klasse und abgebende Lehrperson. Die
| bisherigen Spalten in transition_forms und transition_measures rechnet die Registry daraus. origin = unknown: Angaben von vor der
| Umstellung, für Lehrpersonen unsichtbar. Der Inhalt steht verschlüsselt in einer Spalte. down() bricht ab, sobald es eine Fassung gibt.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transition_special_needs', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->string('origin', 20);
            $t->uuid('transition_class_id')->nullable();
            $t->uuid('transition_teacher_id')->nullable();
            $t->text('content');
            $t->timestamp('completed_at')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'transition_special_needs_org_id_unique');
            $t->index(['organization_id', 'transition_student_id'], 'transition_special_needs_student_index');
            $t->index('transition_class_id', 'transition_special_needs_class_index');
            $t->index('transition_teacher_id', 'transition_special_needs_teacher_index');
            $t->foreign(['organization_id', 'transition_student_id'], 'transition_special_needs_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign('transition_class_id', 'transition_special_needs_class_fk')->references('id')->on('transition_classes')->nullOnDelete();
            $t->foreign('transition_teacher_id', 'transition_special_needs_teacher_fk')->references('id')->on('transition_teachers')->nullOnDelete();
        });
        StrictSchema::harden('transition_special_needs', [
            'transition_special_needs_origin_check' => '"origin" in (\'sending_teacher\', \'unknown\')',
            'transition_special_needs_author_check' => '"origin" = \'sending_teacher\' or ("transition_class_id" is null and "transition_teacher_id" is null)',
        ]);
        DB::statement('create unique index "transition_special_needs_author_unique" on "transition_special_needs" ("transition_student_id", "transition_class_id", "transition_teacher_id") where "origin" = \'sending_teacher\'');
        DB::statement('create unique index "transition_special_needs_unknown_unique" on "transition_special_needs" ("transition_student_id") where "origin" = \'unknown\'');
    }

    public function down(): void
    {
        if (DB::table('transition_special_needs')->exists()) {
            throw new RuntimeException('Es gibt Fassungen der Beilage «Fördermassnahmen». Ohne diese Tabelle wäre nicht mehr bekannt, wer was erfasst hat.');
        }
        Schema::drop('transition_special_needs');
    }
};
