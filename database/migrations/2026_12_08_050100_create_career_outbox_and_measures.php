<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Schullaufbahn ausbauen (Paket E, Meilenstein 0.2.0):
|
| #81 Übernahme aus der Einschulung: Kinder einer abgeschlossenen Einschulung werden als Lernende mit Eintritt übernommen.
|     transition_students.learner_id verknüpft das Kind mit der Person der Schullaufbahn (einfacher Fremdschlüssel mit
|     «set null»: ein zusammengesetzter würde auch organization_id leeren; gleiche Organisation prüft der Code).
|     career_transferred_at hält fest, wann übernommen wurde (bleibt stehen, wenn die Person gelöscht wird).
|     transition_rounds.career_transferred_at = erste Übernahme; ab ihr läuft der Löschvorschlag (R9).
| #82 Outbox: Ereignisse registry.* in derselben Transaktion wie die Änderung, nur IDs (Auflage 216). Kein Fremdschlüssel
|     auf learners: ein «deleted»-Ereignis muss die Person überdauern.
| #83 Sonderpädagogische Massnahmen je Person: alle Werte mit eigenem Schlüssel verschlüsselt (SpecialNeedsEncrypted),
|     auch die Daten (keine Klartext-Flags), deshalb ohne CHECK; Prüfung im Code.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_students', function (Blueprint $t): void {
            $t->uuid('learner_id')->nullable();
            $t->timestamp('career_transferred_at')->nullable();
            $t->index('learner_id', 'transition_students_learner_index');
        }, [], [
            'learner_id' => ['learners', 'set null'],
        ]);

        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->timestamp('career_transferred_at')->nullable();
        });

        Schema::create('outbox_events', function (Blueprint $t) {
            // = CloudEvent-ID (UUID v7)
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('type', 80);
            // Person der Schullaufbahn (Reihenfolge je Person)
            $t->uuid('subject_id');
            // JSON, nur IDs
            $t->text('payload');
            $t->timestamp('occurred_at');
            $t->integer('attempts')->default(0);
            $t->timestamp('next_attempt_at');
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('failed_at')->nullable();
            $t->string('last_error', 20)->nullable();
            $t->timestamps();
            $t->index(['delivered_at', 'failed_at', 'next_attempt_at'], 'outbox_events_due_index');
            $t->index(['subject_id', 'occurred_at', 'id'], 'outbox_events_subject_index');
            $t->index('created_at', 'outbox_events_created_index');
        });
        StrictSchema::harden('outbox_events', [
            'outbox_events_type_check' => '"type" in (\'registry.learner.enrolled\', \'registry.learner.updated\', \'registry.career_event.created\', \'registry.career_event.updated\', \'registry.career_event.deleted\')',
            'outbox_events_attempts_check' => '"attempts" between 0 and 12',
            'outbox_events_error_check' => '"last_error" is null or "last_error" in (\'http_4xx\', \'http_5xx\', \'timeout\', \'connection\', \'config\')',
            'outbox_events_final_check' => 'not ("delivered_at" is not null and "failed_at" is not null)',
        ]);

        Schema::create('career_measures', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('learner_id');
            // alle Werte verschlüsselt (eigener Schlüssel)
            $t->text('measure_type');
            $t->text('detail')->nullable();
            $t->text('starts_on');
            $t->text('ends_on')->nullable();
            $t->uuid('recorded_by_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'career_measures_org_id_unique');
            $t->index(['organization_id', 'learner_id'], 'career_measures_learner_index');
            $t->index('recorded_by_id', 'career_measures_recorded_by_index');
            $t->foreign(['organization_id', 'learner_id'], 'career_measures_learner_fk')
                ->references(['organization_id', 'id'])->on('learners')->cascadeOnDelete();
            $t->foreign('recorded_by_id', 'career_measures_recorded_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('career_measures');
    }

    public function down(): void
    {
        Schema::dropIfExists('career_measures');
        Schema::dropIfExists('outbox_events');
        Schema::table('transition_rounds', fn (Blueprint $t) => $t->dropColumn('career_transferred_at'));
        Schema::table('transition_students', function (Blueprint $t): void {
            $t->dropIndex('transition_students_learner_index');
        });
        Schema::table('transition_students', fn (Blueprint $t) => $t->dropColumn(['learner_id', 'career_transferred_at']));
    }
};
