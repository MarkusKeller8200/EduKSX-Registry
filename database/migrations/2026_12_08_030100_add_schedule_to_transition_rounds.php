<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Terminplan je Einschulung nach Handreichung VSA (#66, U28, KONZEPT-UEBERTRITT § 9): Infoveranstaltung, Gespräch
| voraussichtliche Zuteilung, Gesamtbeurteilung, Promotionssitzung der Schulpflege, wirksam ab. Nur Termine, keine
| Personendaten. Die Reihenfolge prüft der Code als Hinweis (App\Transition\Process\RoundSchedule), nicht die
| Datenbank: Abweichungen sind erlaubt. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->date('info_event_on')->nullable();
            $t->date('preliminary_talk_due_on')->nullable();
            $t->date('assessment_due_on')->nullable();
            $t->date('board_meeting_on')->nullable();
            $t->date('effective_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transition_rounds', function (Blueprint $t): void {
            $t->dropColumn(['info_event_on', 'preliminary_talk_due_on', 'assessment_due_on', 'board_meeting_on', 'effective_on']);
        });
    }
};
