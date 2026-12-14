<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Verzicht der Eltern auf einen Gesprächstermin (#294, Paket L8, Auflage 1132): je Kind höchstens ein Eintrag, nur der
| Zeitpunkt, keine Person und kein Grund (Datensparsamkeit). Die KLP sieht «Eltern verzichten» in «Gespräche planen»
| und kann trotzdem einen Termin setzen. Die Eltern können den Verzicht zurücknehmen.
|
| Gelöscht bei «nicht eintretend», beim Abschluss der Einschulung, mit Kind bzw. Einschulung (cascade) und spätestens
| mit K2 im Lösch-Job (#22). down() bricht ab, sobald Einträge bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_waivers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('transition_student_id');
            $t->timestamp('waived_at');
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'conversation_waivers_org_id_unique');
            $t->unique(['organization_id', 'transition_student_id'], 'conversation_waivers_student_unique');
            $t->index(['organization_id', 'transition_round_id'], 'conversation_waivers_round_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'conversation_waivers_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_student_id'], 'conversation_waivers_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
        });
        StrictSchema::harden('conversation_waivers', []);
    }

    public function down(): void
    {
        if (Schema::hasTable('conversation_waivers') && DB::table('conversation_waivers')->exists()) {
            throw new RuntimeException('Es bestehen Verzichte auf Gespräche. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('conversation_waivers');
    }
};
