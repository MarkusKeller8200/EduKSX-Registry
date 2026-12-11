<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Vorinformation der Eltern vor dem Gespräch (#228, Paket E5, Auflage 743): je Zugang (Person) höchstens eine Antwort
| «einverstanden» bzw. «im Gespräch besprechen». Keine Rechtswirkung (massgebend ist die Unterschrift ZE1/ZE2), füllt
| keinen ZE1 vor, nie in Druck, Export, PDF, Escola oder Statistik (Auflage 601).
|
| - response: verschlüsselt (App-Schlüssel), Werte agreed / discuss (geprüft im Dienst, wegen der Verschlüsselung ohne
|   CHECK).
| - parent_access_id: UNIQUE – je Person eine Antwort; Fremdschlüssel «cascade» (Zugang gelöscht = Antwort gelöscht).
|   Kein zusammengesetzter Fremdschlüssel (organization_id, transition_student_id, parent_access_id): Kind und
|   Einschulung setzt ParentPreinformation::save immer aus dem Zugang (Abschlussprüfung DB3, Migration 030800).
|
| Gelöscht, sobald der ZE1 mit der Erklärung der Eltern erfasst ist, mit dem Kind bzw. der Einschulung (cascade),
| sofort bei «nicht eintretend» und beim Abschluss der Einschulung. down() bricht ab, sobald Antworten bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parent_preliminary_responses', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('transition_student_id');
            $t->uuid('parent_access_id');
            $t->text('response');
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'parent_preliminary_responses_org_id_unique');
            $t->unique(['organization_id', 'parent_access_id'], 'parent_preliminary_responses_access_unique');
            $t->index(['organization_id', 'transition_student_id'], 'parent_preliminary_responses_student_index');
            $t->index(['organization_id', 'transition_round_id'], 'parent_preliminary_responses_round_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'parent_preliminary_responses_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_student_id'], 'parent_preliminary_responses_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign(['organization_id', 'parent_access_id'], 'parent_preliminary_responses_access_fk')
                ->references(['organization_id', 'id'])->on('parent_accesses')->cascadeOnDelete();
        });
        StrictSchema::harden('parent_preliminary_responses', [
            'parent_preliminary_responses_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('parent_preliminary_responses') && DB::table('parent_preliminary_responses')->exists()) {
            throw new RuntimeException('Es bestehen Vorinformationen der Eltern. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('parent_preliminary_responses');
    }
};
