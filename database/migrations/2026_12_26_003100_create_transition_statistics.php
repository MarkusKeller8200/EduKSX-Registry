<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Statistik je Schuljahr, die nach der Löschung der Kinder bleibt (#615), und Ende der Zugänge der Primarschulen.
|
| - transition_statistics: nur Zahlen je Einschulung (App\Statistics\StatisticsArchive), keine Namen von Personen und kein
|   Verweis auf ein Kind. Namen von Schulgemeinde, Schulhaus und Klasse als Text, damit spätere Änderungen nichts verfälschen
| - users.primary_access_ends_on, primary_access_end: angekündigtes Ende des Zugangs einer Schulverwaltung Primar und ob er
|   ausgesetzt («pause») oder gelöscht («delete») wird
| - users.primary_access_paused_at: Zugang ausgesetzt, ohne Angaben zur Person; die nächste Einladung öffnet ihn wieder
|
| Additiv. down() bricht ab, sobald eine Statistik festgehalten ist: Sie lässt sich nicht neu berechnen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transition_statistics', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->string('metric', 30);
            $t->string('value_key', 60)->nullable();
            $t->string('municipality_name', 200)->nullable();
            $t->string('school_name', 200)->nullable();
            $t->string('class_name', 200)->nullable();
            $t->integer('students_count');
            $t->timestamps();
            $t->index(['organization_id', 'transition_round_id'], 'transition_statistics_round_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'transition_statistics_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
        });
        StrictSchema::harden('transition_statistics', [
            'transition_statistics_metric_check' => 'length("metric") between 1 and 30',
            'transition_statistics_count_check' => '"students_count" >= 0',
        ]);
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->date('primary_access_ends_on')->nullable();
            $t->string('primary_access_end', 10)->nullable();
            $t->timestamp('primary_access_paused_at')->nullable();
        }, [
            'primary_access_end' => ['users_primary_access_end_check', '"primary_access_end" is null or "primary_access_end" in (\'pause\', \'delete\')'],
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('transition_statistics') && DB::table('transition_statistics')->exists()) {
            throw new RuntimeException('Es ist eine Statistik festgehalten. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('transition_statistics');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['primary_access_end', 'primary_access_ends_on', 'primary_access_paused_at']));
    }
};
