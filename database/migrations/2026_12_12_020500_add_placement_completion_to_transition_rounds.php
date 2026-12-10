<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Abschlussvermerk der Klasseneinteilung (#31, K7, Entscheid F8 «Vermerk»): «abgeschlossen am … durch …». Umteilungen
| bleiben danach erlaubt und werden markiert. Der Vermerk ist das Datum «nach der Klasseneinteilung» für U15 (Auflage
| 538) und Startpunkt späterer Fristen. Person als einfacher Verweis mit SET NULL; eine Person nur mit Datum.
|
| down() bricht ab, sobald ein Vermerk gesetzt ist.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->timestamp('placement_completed_at')->nullable();
            $t->uuid('placement_completed_by_id')->nullable();
            $t->index('placement_completed_by_id', 'transition_rounds_placement_completed_by_index');
        }, [
            'placement_completed_by_id' => ['transition_rounds_placement_completed_by_check', '"placement_completed_by_id" is null or "placement_completed_at" is not null'],
        ], [
            'placement_completed_by_id' => ['users', 'set null'],
        ]);
    }

    public function down(): void
    {
        if (DB::table('transition_rounds')->whereNotNull('placement_completed_at')->exists()) {
            throw new RuntimeException('Für eine Einschulung ist die Klasseneinteilung abgeschlossen. Rückgängig machen würde den Vermerk löschen – abgebrochen.');
        }
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropIndex('transition_rounds_placement_completed_by_index');
        });
        // einzeln und in dieser Reihenfolge: der CHECK von placement_completed_by_id nennt placement_completed_at
        Schema::table('transition_rounds', fn (Blueprint $t) => $t->dropColumn('placement_completed_by_id'));
        Schema::table('transition_rounds', fn (Blueprint $t) => $t->dropColumn('placement_completed_at'));
    }
};
