<?php

use App\Support\TableChecks;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Verzicht auf das Übertrittsgespräch (#879, U135): Schalter je Schulgemeinde, Vorgabe aus, und neue Art «waived» beim ZE1. Wie auf dem
| Korrespondenzweg gibt es dann weder Gesprächsdatum noch Anwesenheit. Bestehende Zeilen bleiben unverändert.
| Der Rückweg macht aus «waived» wieder «correspondence»: Die frühere Regel kennt den Wert nicht.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('sending_municipalities', function (Blueprint $t): void {
            $t->boolean('talk_waiver_allowed')->default(false);
        }, []);
        TableChecks::replace('placement_decisions', self::checks("in ('correspondence', 'waived')", "not in ('correspondence', 'waived')"));
    }

    public function down(): void
    {
        DB::table('placement_decisions')->where('conversation_mode', 'waived')->update(['conversation_mode' => 'correspondence']);
        TableChecks::replace('placement_decisions', self::checks("= 'correspondence'", "<> 'correspondence'"));
        Schema::table('sending_municipalities', function (Blueprint $t): void {
            $t->dropColumn('talk_waiver_allowed');
        });
    }

    /** @return array<string, string> */
    private static function checks(string $without, string $with): array
    {
        return [
            'placement_decisions_conversation_mode_check' => '"conversation_mode" is null or ("stage" = 1 and ("conversation_mode" = \'in_person\' or ("conversation_mode" '.$without.' and "conversation_held_on" is null)))',
            'placement_decisions_guardians_present_check' => '"guardians_present" is null or ("stage" in (1, 2) and "guardians_present" in (\'1\', \'2\', \'1,2\') and ("conversation_mode" is null or "conversation_mode" '.$with.'))',
        ];
    }
};
