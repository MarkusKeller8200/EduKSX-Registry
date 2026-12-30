<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Varianten je Schulhaus (#801): leer = ganze Schule (wie bisher), sonst genau ein Schulhaus. Gelöscht mit dem Schulhaus.
|
| - Buchstabe je Einschulung und Schulhaus eindeutig: zwei Teilindizes, weil UNIQUE leere Werte nie gleich findet
| - left_count: wie viele Kinder seit dem letzten Speichern in ein anderes Schulhaus wechselten; nur die Anzahl (Auflage 2469)
| - Verweis einfach statt zusammengesetzt mit organization_id: SQLite müsste die Tabelle dafür neu aufbauen. Die Mandantengleichheit
|   sichert der Code (nur Schulhäuser aus dem Global Scope der Organisation), wie bei career_class_assignments
|
| down() bricht ab, sobald es Varianten eines Schulhauses gibt.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('class_assignment_variants', function (Blueprint $t): void {
            $t->uuid('secondary_school_house_id')->nullable();
            $t->integer('left_count')->default(0);
            $t->index('secondary_school_house_id', 'class_assignment_variants_house_index');
        }, ['left_count' => ['class_assignment_variants_left_count_check', '"left_count" >= 0']],
            ['secondary_school_house_id' => ['secondary_school_houses', 'cascade']]);
        Schema::table('class_assignment_variants', fn (Blueprint $t) => $t->dropUnique('class_assignment_variants_label_unique'));
        DB::statement('create unique index "class_assignment_variants_label_unique" on "class_assignment_variants" ("organization_id", "transition_round_id", "label") where "secondary_school_house_id" is null');
        DB::statement('create unique index "class_assignment_variants_house_label_unique" on "class_assignment_variants" ("organization_id", "transition_round_id", "secondary_school_house_id", "label") where "secondary_school_house_id" is not null');
    }

    public function down(): void
    {
        if (DB::table('class_assignment_variants')->whereNotNull('secondary_school_house_id')->exists()) {
            throw new RuntimeException('Es bestehen Varianten einzelner Schulhäuser. Rückgängig machen würde sie der ganzen Schule zuordnen – abgebrochen.');
        }
        DB::statement('drop index "class_assignment_variants_house_label_unique"');
        DB::statement('drop index "class_assignment_variants_label_unique"');
        Schema::table('class_assignment_variants', function (Blueprint $t): void {
            $t->unique(['organization_id', 'transition_round_id', 'label'], 'class_assignment_variants_label_unique');
            $t->dropIndex('class_assignment_variants_house_index');
        });
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('class_assignment_variants', fn (Blueprint $t) => $t->dropForeign('class_assignment_variants_secondary_school_house_id_foreign'));
        }
        Schema::table('class_assignment_variants', fn (Blueprint $t) => $t->dropColumn(['secondary_school_house_id', 'left_count']));
    }
};
