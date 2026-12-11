<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Ziel des zusammengesetzten Fremdschlüssels der Klasseneinteilung (#31): (organization_id, transition_round_id, id)
| eindeutig, damit die Einteilung nur Kinder derselben Einschulung wie die Klasse aufnimmt. id ist ohnehin eindeutig,
| der Index ändert keine Daten. Ein Neuaufbau von transition_students unter SQLite (Paket H, #180) muss ihn erhalten.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transition_students', function (Blueprint $t): void {
            $t->unique(['organization_id', 'transition_round_id', 'id'], 'transition_students_round_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('transition_students', function (Blueprint $t): void {
            $t->dropUnique('transition_students_round_id_unique');
        });
    }
};
