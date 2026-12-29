<?php

use App\Support\TableChecks;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Einigung auf dem Korrespondenzweg (#66, U35, Plan P4): placement_decisions.conversation_mode «in_person» (Gespräch)
| oder «correspondence» (Korrespondenzweg), nur beim ZE1 (Stufe 1). Klartext, weil es ZE1 nur bei Einigkeit gibt und der
| Wert nichts Neues verrät. CHECK: Werte, nur Stufe 1, beim Korrespondenzweg kein Gesprächsdatum (eine Regel je Spalte,
| SQLite kennt bei ADD COLUMN nur Spalten-CHECKs). Bestehende ZE1 mit Gesprächsdatum erhalten «in_person».
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('placement_decisions', function (Blueprint $t): void {
            $t->string('conversation_mode', 20)->nullable();
        }, [
            'conversation_mode' => [
                'placement_decisions_conversation_mode_check',
                '"conversation_mode" is null or ("stage" = 1 and ("conversation_mode" = \'in_person\' or ("conversation_mode" = \'correspondence\' and "conversation_held_on" is null)))',
            ],
        ]);
        DB::table('placement_decisions')->where('stage', 1)->whereNotNull('conversation_held_on')->update(['conversation_mode' => 'in_person']);
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            DB::statement('alter table "placement_decisions" drop constraint if exists "placement_decisions_conversation_mode_check"');
        } else {
            // SQLite: Nach 2026_12_29_020300 steht die Regel an der Tabelle statt an der Spalte und hielte sie fest
            TableChecks::replace('placement_decisions', ['placement_decisions_conversation_mode_check' => '1 = 1']);
        }
        Schema::table('placement_decisions', function (Blueprint $t): void {
            $t->dropColumn('conversation_mode');
        });
    }
};
