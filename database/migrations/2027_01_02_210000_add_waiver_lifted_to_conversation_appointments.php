<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Eine Buchung der Eltern hebt einen Verzicht auf das Gespräch auf (RO21 c, #1046). Das steht danach im Elternzugang, in der
| Mail und in der Terminplanung, ohne zu nennen, wer gebucht oder verzichtet hat. Additiv; am Termin statt an der Buchung, damit der Hinweis bleibt,
| wenn die Klassenlehrperson umplant; gelöscht mit dem Termin.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('conversation_appointments', function (Blueprint $t): void {
            $t->boolean('waiver_lifted')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('conversation_appointments', function (Blueprint $t): void {
            $t->dropColumn('waiver_lifted');
        });
    }
};
