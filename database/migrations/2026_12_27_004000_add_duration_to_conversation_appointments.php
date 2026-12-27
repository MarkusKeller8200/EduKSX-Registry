<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Dauer des Zuteilungsgesprächs in Minuten (#676), wie bei den Gesprächsfenstern 5 bis 240. Additiv und nullable: Ohne Angabe gilt
| die Dauer des gebuchten Fensters, sonst 30 Minuten (ConversationAppointment::minutes).
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('conversation_appointments', function (Blueprint $t): void {
            $t->integer('duration_minutes')->nullable();
        }, [
            'duration_minutes' => ['conversation_appointments_duration_check', '"duration_minutes" is null or "duration_minutes" between 5 and 240'],
        ]);
    }

    public function down(): void
    {
        Schema::table('conversation_appointments', function (Blueprint $t): void {
            $t->dropColumn('duration_minutes');
        });
    }
};
