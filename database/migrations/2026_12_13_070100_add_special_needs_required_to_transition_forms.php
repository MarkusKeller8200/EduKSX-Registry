<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Zusatzformular «Sonderpädagogische Massnahmen» nur wenn erforderlich (Z7 aus #189, #202, Entscheid U47): Schalter je
| Kind, den die Klassenlehrperson im Formular setzt. Nur wirksam, wenn die Einschulung die Rückseite verwendet
| (transition_rounds.special_needs_page). Schon «erforderlich» ist K4 (Auflage 632): Datenklasse S, Historie ohne Wert.
|
| Bestand: Kinder, für die schon Angaben der Rückseite vorliegen (abgeschlossen, Entwurf mit Werten oder Massnahmen),
| bekommen «erforderlich», damit nichts verborgen oder verloren geht. Dokumentcodes der Rückseite aller übrigen Kinder
| werden gelöscht (Prüfung #202). Sonst additiv, PostgreSQL und SQLite; down() stellt gelöschte Codes nicht wieder her.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->boolean('special_needs_required')->default(false);
        });

        DB::table('transition_forms')
            ->where(function ($q): void {
                $q->whereNotNull('special_needs_completed_at')
                    ->orWhereNotNull('disadvantage_compensation')
                    ->orWhereNotNull('disadvantage_compensation_note')
                    ->orWhereNotNull('special_attention')
                    ->orWhereNotNull('special_attention_note')
                    ->orWhereNotNull('special_needs_teacher_signed_on')
                    ->orWhereNotNull('parents_confirmed_completeness_on')
                    ->orWhereNotNull('records_access_status')
                    ->orWhereNotNull('records_access_acknowledged_on')
                    ->orWhereNotNull('paper_signature_confirmed_at')
                    ->orWhereExists(fn ($m) => $m->select(DB::raw(1))->from('transition_measures')
                        ->whereColumn('transition_measures.transition_student_id', 'transition_forms.transition_student_id'));
            })
            ->update(['special_needs_required' => true]);

        // Dokumentcodes der Rückseite von Kindern ohne «erforderlich» (Prüfung #202, S2): ohne Rückseite gibt es keinen
        // Code dafür; ein übriger Code verriete über «Papier zuordnen», dass einmal eine Rückseite gedruckt wurde. Nur
        // Codes, keine Angaben (die gibt es bei diesen Kindern nicht, sonst wären sie oben «erforderlich»).
        DB::table('document_codes')
            ->where('document', 'rueckseite')
            ->whereNotIn('transition_student_id', DB::table('transition_forms')->where('special_needs_required', true)->select('transition_student_id'))
            ->delete();
    }

    public function down(): void
    {
        // nur der Schalter fällt weg; die Angaben der Rückseite bleiben (ohne Schalter ist sie wieder für alle Pflicht)
        Schema::table('transition_forms', function (Blueprint $t): void {
            $t->dropColumn('special_needs_required');
        });
    }
};
