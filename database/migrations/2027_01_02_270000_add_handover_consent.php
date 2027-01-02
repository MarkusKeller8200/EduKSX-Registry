<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Einwilligung beim Übertritt (#1081, EduKSX-Architektur KONZEPT-IDENT UT13): je erziehungsberechtigte Person Antwort, Zeitpunkt und Fassung
| des Einwilligungstexts. Am Kind: wann die Eltern informiert wurden, ob ein Nein feststeht (ohne wer es sagte; bleibt auch, wenn die Person
| gelöscht wird) und wann die weiteren Angaben gelöscht wurden. Additiv; ohne Antwort gilt «gesperrt», auch für den Bestand.
|
| down() bricht ab, sobald etwas erfasst ist: Es ist der Nachweis.
*/
return new class extends Migration
{
    private const GUARDIAN = ['handover_consent', 'handover_answered_at', 'handover_text'];

    private const STUDENT = ['handover_informed_at', 'handover_refused_at', 'handover_erased_at'];

    public function up(): void
    {
        StrictSchema::addColumns('transition_guardians', function (Blueprint $t): void {
            $t->boolean('handover_consent')->nullable();
            $t->string('handover_text', 20)->nullable();
        });
        // ein Ja nur mit Zeitpunkt und Fassung; ein Nein ohne Zeitpunkt stammt von der früheren Person
        StrictSchema::addColumns('transition_guardians', function (Blueprint $t): void {
            $t->timestamp('handover_answered_at')->nullable();
        }, ['handover_answered_at' => ['transition_guardians_handover_check',
            '("handover_consent" is not null and "handover_answered_at" is not null and "handover_text" is not null) or ("handover_answered_at" is null and ("handover_consent" is null or not "handover_consent"))']]);
        StrictSchema::addColumns('transition_students', function (Blueprint $t): void {
            foreach (self::STUDENT as $column) {
                $t->timestamp($column)->nullable();
            }
        });
    }

    public function down(): void
    {
        $recorded = fn (string $table, array $columns): bool => DB::table($table)->where(function ($q) use ($columns): void {
            foreach ($columns as $column) {
                $q->orWhereNotNull($column);
            }
        })->exists();
        if ($recorded('transition_guardians', self::GUARDIAN) || $recorded('transition_students', self::STUDENT)) {
            throw new RuntimeException('Es sind Antworten zur Einwilligung beim Übertritt erfasst. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        // zuerst die Spalte mit dem CHECK
        Schema::table('transition_guardians', fn (Blueprint $t) => $t->dropColumn('handover_answered_at'));
        Schema::table('transition_guardians', fn (Blueprint $t) => $t->dropColumn(['handover_consent', 'handover_text']));
        Schema::table('transition_students', fn (Blueprint $t) => $t->dropColumn(self::STUDENT));
    }
};
