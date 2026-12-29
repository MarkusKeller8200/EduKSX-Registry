<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Bildverwendung (#878, U125): Antworten je erziehungsberechtigte Person. null = nicht beantwortet, also nichts erlaubt.
| Bei der Person statt beim Elternzugang, weil dieser beim Abschluss der Einschulung gelöscht wird.
|
| down() verwirft die Antworten: Ohne Antwort ist nichts erlaubt (sicherer Fall).
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_guardians', function (Blueprint $t): void {
            $t->boolean('image_recording')->nullable();
            $t->boolean('image_sharing')->nullable();
            $t->timestamp('image_answered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transition_guardians', fn (Blueprint $t) => $t->dropColumn(['image_recording', 'image_sharing', 'image_answered_at']));
    }
};
