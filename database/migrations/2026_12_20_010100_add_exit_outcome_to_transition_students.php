<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Resultat nach dem Abschluss (#324, U65/U66, Auflagen 1230–1233): Gymiprüfung bestanden bzw. nicht bestanden, Eintritt
| Sportschule oder Privatschule. Erfasst die Sek-Verwaltung nach Meldung der Lehrperson, ohne das Formular wieder zu
| öffnen (Unterschriften bleiben gültig). Ausser «nicht bestanden» gilt das Kind als «nicht einzuteilen». Wer und wann:
| exit_outcome_at/exit_outcome_by_id. Klartext (kein Freitext, feste Werte), Historie ohne Wert (Klasse S). Zurückgesetzt
| bei «nicht eintretend» (Auflage 1230, wie 203). Additiv und nullable.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_students', function (Blueprint $t): void {
            $t->string('exit_outcome', 30)->nullable();
            $t->timestamp('exit_outcome_at')->nullable();
            $t->uuid('exit_outcome_by_id')->nullable();
            $t->index('exit_outcome_by_id', 'transition_students_exit_outcome_by_index');
        }, [
            'exit_outcome' => ['transition_students_exit_outcome_check', '"exit_outcome" is null or "exit_outcome" in (\'gymnasium_passed\', \'gymnasium_failed\', \'sport_school\', \'private_school\')'],
            'exit_outcome_at' => ['transition_students_exit_outcome_at_check', '("exit_outcome" is null) = ("exit_outcome_at" is null)'],
        ], [
            'exit_outcome_by_id' => ['users', 'set null'],
        ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('transition_students', 'exit_outcome') && DB::table('transition_students')->whereNotNull('exit_outcome')->exists()) {
            throw new RuntimeException('Es bestehen Resultate nach dem Abschluss. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::table('transition_students', function (Blueprint $t): void {
            $t->dropIndex('transition_students_exit_outcome_by_index');
        });
        // zuerst die Spalte, deren CHECK auf exit_outcome verweist (SQLite)
        Schema::table('transition_students', fn (Blueprint $t) => $t->dropColumn('exit_outcome_at'));
        Schema::table('transition_students', fn (Blueprint $t) => $t->dropColumn(['exit_outcome', 'exit_outcome_by_id']));
    }
};
