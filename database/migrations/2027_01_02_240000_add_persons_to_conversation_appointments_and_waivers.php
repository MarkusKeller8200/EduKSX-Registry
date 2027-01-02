<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Termine bei geschützten Kontaktangaben (#1074, EduKSX-Architektur RO21 d, Auflagen 2734–2738): wer den Termin gebucht hat bzw. mit wem
| ihn die Klassenlehrperson vereinbart hat, und wer verzichtet. Nur dafür, gelöscht mit dem Termin bzw. Verzicht. Immer gespeichert, weil
| der Schutz auch nach der Buchung dazukommen kann.
|
| - restricted: Der Schutz bestand, seit es den Termin bzw. Verzicht gibt. Danach bleibt er nur für diese Person sichtbar, auch wenn der Schutz endet.
| - lifted_at: Verzicht, den die Buchung der anderen Person überholt hat; die Klassenlehrperson klärt ihn, die Person sieht ihn unverändert.
| - Bestehende Termine und Verzichte: Person unbekannt. Bei Schutz sieht sie online niemand.
| - Verzicht neu je Person statt je Kind.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('conversation_appointments', function (Blueprint $t): void {
            $t->uuid('booked_by_guardian_id')->nullable();
            $t->uuid('agreed_with_guardian_id')->nullable();
            $t->boolean('restricted')->default(false);
            $t->index('booked_by_guardian_id', 'conversation_appointments_booked_by_index');
            $t->index('agreed_with_guardian_id', 'conversation_appointments_agreed_with_index');
        }, references: ['booked_by_guardian_id' => ['transition_guardians', 'set null'], 'agreed_with_guardian_id' => ['transition_guardians', 'set null']]);
        StrictSchema::addColumns('conversation_waivers', function (Blueprint $t): void {
            $t->uuid('transition_guardian_id')->nullable();
            $t->boolean('restricted')->default(false);
            $t->timestamp('lifted_at')->nullable();
            $t->index('transition_guardian_id', 'conversation_waivers_guardian_index');
        }, references: ['transition_guardian_id' => ['transition_guardians', 'set null']]);
        Schema::table('conversation_waivers', function (Blueprint $t): void {
            $t->dropUnique('conversation_waivers_student_unique');
            $t->unique(['organization_id', 'transition_student_id', 'transition_guardian_id'], 'conversation_waivers_person_unique');
        });
        // Kinder, deren Kontaktangaben schon geschützt sind: Termin und Verzicht bleiben auch nach dem Ende des Schutzes je Person
        foreach (['conversation_appointments', 'conversation_waivers'] as $table) {
            DB::table($table)->where(fn (Builder $q) => $q
                ->whereIn('transition_student_id', DB::table('transition_students')->whereNotNull('contact_protected_at')->select('id'))
                ->orWhereIn('transition_student_id', DB::table('transition_guardians')->whereNotNull('no_delivery_at')->select('transition_student_id'))
                ->orWhereIn('transition_student_id', DB::table('parent_accesses')->whereNotNull('no_access_at')->select('transition_student_id')))
                ->update(['restricted' => true]);
        }
    }

    public function down(): void
    {
        if (DB::table('conversation_waivers')->where('restricted', true)->exists() || DB::table('conversation_appointments')->where('restricted', true)->exists()) {
            throw new RuntimeException('Es bestehen geschützte Verzichte oder geschützte Termine. Rückgängig machen würde sie allen zeigen – abgebrochen.');
        }
        Schema::table('conversation_waivers', function (Blueprint $t): void {
            $t->dropUnique('conversation_waivers_person_unique');
            $t->unique(['organization_id', 'transition_student_id'], 'conversation_waivers_student_unique');
            $t->dropIndex('conversation_waivers_guardian_index');
            $t->dropColumn(['transition_guardian_id', 'restricted', 'lifted_at']);
        });
        Schema::table('conversation_appointments', function (Blueprint $t): void {
            $t->dropIndex('conversation_appointments_booked_by_index');
            $t->dropIndex('conversation_appointments_agreed_with_index');
            $t->dropColumn(['booked_by_guardian_id', 'agreed_with_guardian_id', 'restricted']);
        });
    }
};
