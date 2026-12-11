<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Ziel des zusammengesetzten Fremdschlüssels der Elternzugänge (#224, Paket E): (organization_id, transition_student_id,
| id) eindeutig, damit ein Zugang nur eine erziehungsberechtigte Person desselben Kindes und desselben Mandanten nennt.
| id ist ohnehin eindeutig, der Index ändert keine Daten (Muster 2026_12_12_020300).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transition_guardians', function (Blueprint $t): void {
            $t->unique(['organization_id', 'transition_student_id', 'id'], 'transition_guardians_student_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('transition_guardians', function (Blueprint $t): void {
            $t->dropUnique('transition_guardians_student_id_unique');
        });
    }
};
