<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Standortgespräch bei geschützten Kontaktangaben (#1080, EduKSX-Architektur RO21 d, Auflage 2742): mit wem das geplante Datum vereinbart
| ist. Nur dafür, leer mit dem Datum.
|
| - preliminary_talk_restricted: Der Schutz galt, seit es das Datum gibt. Es bleibt danach nur für diese Person sichtbar.
| - Bestehende Daten: Person unbekannt. Bei Schutz sieht es online niemand.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->uuid('preliminary_talk_guardian_id')->nullable();
            $t->boolean('preliminary_talk_restricted')->default(false);
            $t->index('preliminary_talk_guardian_id', 'transition_forms_talk_guardian_index');
        }, references: ['preliminary_talk_guardian_id' => ['transition_guardians', 'set null']]);
        DB::table('transition_forms')->whereNotNull('preliminary_talk_planned_on')->where(fn (Builder $q) => $q
            ->whereIn('transition_student_id', DB::table('transition_students')->whereNotNull('contact_protected_at')->select('id'))
            ->orWhereIn('transition_student_id', DB::table('transition_guardians')->whereNotNull('no_delivery_at')->select('transition_student_id'))
            ->orWhereIn('transition_student_id', DB::table('parent_accesses')->whereNotNull('no_access_at')->select('transition_student_id')))
            ->update(['preliminary_talk_restricted' => true]);
    }

    public function down(): void
    {
        if (DB::table('transition_forms')->where('preliminary_talk_restricted', true)->exists()) {
            throw new RuntimeException('Es bestehen geschützte Daten von Standortgesprächen. Rückgängig machen würde sie allen zeigen – abgebrochen.');
        }
        Schema::table('transition_forms', function (Blueprint $t): void {
            $t->dropIndex('transition_forms_talk_guardian_index');
            $t->dropColumn(['preliminary_talk_guardian_id', 'preliminary_talk_restricted']);
        });
    }
};
