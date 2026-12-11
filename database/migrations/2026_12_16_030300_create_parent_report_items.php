<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Meldungen der Eltern zu den Personalien (#225, Paket E2, Auflagen 741, 738): je Feld eine Zeile, nie eine Änderung der
| Personalien. Erst das Sekretariat übernimmt (ändert die Personalien) oder verwirft; beim Entscheid wird der Wert
| geleert, die Zeile 30 Tage nach dem Entscheid gelöscht (registry:elternmeldungen-aufraeumen).
|
| - target: student (Kind), guardian (eigene Angaben der meldenden Person), second_guardian (zweite erziehungsberechtigte
|   Person, nur wenn keine erfasst ist). field: Allowlist (nie AHV, Rückseite K4, besondere Angaben K5, Abteilung);
|   die zweite Person nur mit bestehenden Spalten von transition_guardians (Name, Vorname, Beziehung, E-Mail, Mobile).
| - new_value: verschlüsselt (App-Schlüssel), nur solange offen.
| - transition_guardian_id: die betroffene Person (eigene Angaben bzw. die beim Übernehmen angelegte zweite Person);
|   Fremdschlüssel (organization_id, transition_student_id, transition_guardian_id) «cascade» (null = nicht geprüft).
| - parent_access_id: wer gemeldet hat (für den Stand bei den Eltern), «set null» beim Löschen des Zugangs.
|   Nicht zusammengesetzt mit dem Kind (sonst leerte «set null» auch die übrigen Spalten); Kind und Einschulung setzt
|   ParentReports::create immer aus dem Zugang (Abschlussprüfung DB3, Migration 030800).
|
| Gelöscht mit dem Kind bzw. der Einschulung (cascade), sofort bei «nicht eintretend» und beim Abschluss der Einschulung.
| down() bricht ab, sobald Meldungen bestehen.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parent_report_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('transition_student_id');
            $t->uuid('transition_guardian_id')->nullable();
            $t->uuid('parent_access_id')->nullable();
            $t->string('target', 20);
            $t->string('field', 40);
            $t->text('new_value')->nullable();
            $t->string('status', 10)->default('open');
            $t->timestamp('decided_at')->nullable();
            $t->uuid('decided_by_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'parent_report_items_org_id_unique');
            $t->index(['organization_id', 'transition_round_id', 'status'], 'parent_report_items_round_status_index');
            $t->index(['organization_id', 'transition_student_id', 'transition_guardian_id'], 'parent_report_items_student_guardian_index');
            $t->index('parent_access_id', 'parent_report_items_access_index');
            $t->index('decided_by_id', 'parent_report_items_decided_by_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'parent_report_items_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_student_id'], 'parent_report_items_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign(['organization_id', 'transition_student_id', 'transition_guardian_id'], 'parent_report_items_guardian_fk')
                ->references(['organization_id', 'transition_student_id', 'id'])->on('transition_guardians')->cascadeOnDelete();
            // nicht zusammengesetzt, sonst würde «set null» auch organization_id leeren
            $t->foreign('parent_access_id', 'parent_report_items_access_fk')->references('id')->on('parent_accesses')->nullOnDelete();
            $t->foreign('decided_by_id', 'parent_report_items_decided_by_fk')->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('parent_report_items', [
            'parent_report_items_target_check' => '"target" in (\'student\', \'guardian\', \'second_guardian\')',
            'parent_report_items_field_check' => '"field" in (\'family_name\', \'given_name\', \'born_on\', \'street_address\', \'postal_code\', \'locality\', \'phone\', \'last_name\', \'first_name\', \'relationship_type\', \'email\', \'mobile_phone\')',
            'parent_report_items_status_check' => '"status" in (\'open\', \'accepted\', \'rejected\')',
            // offen: Wert vorhanden, nicht entschieden; entschieden: Wert geleert, Zeitpunkt gesetzt (Auflage 741)
            'parent_report_items_value_check' => '("status" = \'open\' and "new_value" is not null and "decided_at" is null) or ("status" <> \'open\' and "new_value" is null and "decided_at" is not null)',
            'parent_report_items_student_target_check' => '"target" <> \'student\' or "transition_guardian_id" is null',
            'parent_report_items_guardian_target_check' => '"target" <> \'guardian\' or "transition_guardian_id" is not null',
            'parent_report_items_lock_version_check' => '"lock_version" >= 0',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('parent_report_items') && DB::table('parent_report_items')->exists()) {
            throw new RuntimeException('Es bestehen Meldungen der Eltern. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        Schema::dropIfExists('parent_report_items');
    }
};
