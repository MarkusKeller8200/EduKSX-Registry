<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Übertritt Etappe 2 (#18–#21, Stories C3, D4, G2, H1, H2): Erinnerung je Einschulung, Fristverlängerung je Klasse,
| Wiederöffnen eines abgeschlossenen Formulars. Additiv über StrictSchema::addColumns (keine Neuanlage der Tabellen).
|
| - transition_rounds.reminder_days_before: Erinnerung so viele Tage vor der Frist (leer = keine automatische)
| - transition_classes.deadline_extended_until: verlängerte Frist der Klasse (H1, leer = Frist der Einschulung)
| - transition_forms.reopened_at / reopen_reason: letztes Wiederöffnen durch die Verwaltung (D4); Begründung
|   verschlüsselt mit dem App-Schlüssel, weil sie Angaben zum Kind enthalten kann
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->integer('reminder_days_before')->nullable();
        }, [
            'reminder_days_before' => ['transition_rounds_reminder_days_check', '"reminder_days_before" is null or "reminder_days_before" between 1 and 30'],
        ]);

        StrictSchema::addColumns('transition_classes', function (Blueprint $t): void {
            $t->date('deadline_extended_until')->nullable();
        });

        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->timestamp('reopened_at')->nullable();
            $t->text('reopen_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transition_forms', function (Blueprint $t): void {
            $t->dropColumn(['reopened_at', 'reopen_reason']);
        });
        Schema::table('transition_classes', function (Blueprint $t): void {
            $t->dropColumn('deadline_extended_until');
        });
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropColumn('reminder_days_before');
        });
    }
};
