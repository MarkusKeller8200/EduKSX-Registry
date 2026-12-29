<?php

use App\Support\TableChecks;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Wer von zwei erfassten Personen am Gespräch zum ZE1 bzw. ZE2 dabei war (#831, U129, Auflage 2243): Position 1, 2 oder beide.
| Additiv und nullable: leer heisst unbekannt, dann braucht es wie bisher die Unterschriften aller erfassten Personen.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('placement_decisions', function (Blueprint $t): void {
            $t->string('guardians_present', 3)->nullable();
        }, [
            'guardians_present' => ['placement_decisions_guardians_present_check', '"guardians_present" is null or ("stage" in (1, 2) and "guardians_present" in (\'1\', \'2\', \'1,2\') and ("conversation_mode" is null or "conversation_mode" <> \'correspondence\'))'],
        ]);
    }

    public function down(): void
    {
        // SQLite: Nach 020300 steht die Regel an der Tabelle statt an der Spalte und hielte sie fest
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            TableChecks::replace('placement_decisions', ['placement_decisions_guardians_present_check' => '1 = 1']);
        }
        Schema::table('placement_decisions', function (Blueprint $t): void {
            $t->dropColumn('guardians_present');
        });
    }
};
