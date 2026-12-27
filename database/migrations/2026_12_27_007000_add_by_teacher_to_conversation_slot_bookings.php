<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Gesprächsfenster durch die Klassenlehrperson belegt (#684): Wählt sie auf «Gespräche planen» eines ihrer Fenster, ist es
| wie bei einer Buchung der Eltern vergeben. Das Kennzeichen hält auseinander, wer gebucht hat: Einen Termin der
| Lehrperson ändern oder sagen die Eltern nicht online ab. Additiv; bestehende Buchungen stammen von den Eltern.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('conversation_slot_bookings', function (Blueprint $t): void {
            $t->boolean('by_teacher')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('conversation_slot_bookings', function (Blueprint $t): void {
            $t->dropColumn('by_teacher');
        });
    }
};
