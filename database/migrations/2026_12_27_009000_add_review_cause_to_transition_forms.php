<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Anlass der erneuten Prüfung (#691): 'query' nach einer Rückfrage, 'change' nach einer nachträglichen Änderung. Additiv
| und nullable. Bisher galt jedes Wiederöffnen als Rückfrage (#113); wieder geöffnete, ungeprüfte Formulare erhalten darum
| 'query'. Nur laufende Einschulungen: In älteren ist der Prüfstand schon gelöscht und darf nicht neu entstehen (Auflage
| 1901).
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->string('review_cause', 10)->nullable();
        }, [
            'review_cause' => ['transition_forms_review_cause_check', '"review_cause" is null or ("review_cause" in (\'query\', \'change\') and "reviewed_at" is null)'],
        ]);
        DB::table('transition_forms')->whereNotNull('reopened_at')->whereNull('reviewed_at')
            ->whereIn('transition_student_id', DB::table('transition_students')->select('id')
                ->whereIn('transition_round_id', DB::table('transition_rounds')->select('id')
                    ->where('status', 'open')->whereNull('reopened_at')))
            ->update(['review_cause' => 'query']);
    }

    public function down(): void
    {
        Schema::table('transition_forms', fn (Blueprint $t) => $t->dropColumn('review_cause'));
    }
};
