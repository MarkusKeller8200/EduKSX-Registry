<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Digitale Unterschrift über Deepsign (#16, KONZEPT-UEBERTRITT U18–U23, Plan #16/#17 mit Nachtrag 2026-12-06,
| Datenschutz-Auflagen 147–166):
| - signature_requests: ein Auftrag je Kind und Dokument (form = Formular mit ZE1 und ggf. ZE2, special_needs =
|   Rückseite K4). Höchstens ein aktiver Auftrag je Kind und Dokument (teilweiser Index). Webhook-Token nur als
|   SHA-256-Hash. Initiierende Stelle ohne polymorphe Spalte: Zugangslink der Klassenlehrperson oder Benutzerkonto,
|   beide als einfacher Fremdschlüssel mit SET NULL (zusammengesetzt würde auch organization_id leeren).
| - signature_signees: unterzeichnende Personen ohne E-Mail und Mobilnummer; die Adresse wird bei jedem Versand neu
|   aus den Stammdaten gelesen (Lehrperson, Erziehungsberechtigte, ZE2-Adressen in placement_decisions).
| - signed_documents: signiertes PDF verschlüsselt (Formular APP_KEY, Rückseite K4-Schlüssel; key_ref), Prüfsumme,
|   Löschfrist (delete_after, Auflage 154) und Zeitpunkt der Übertragung nach Escola (#17).
| Nachweis (signed_sha256, completed_at) bleibt in signature_requests, auch wenn das PDF gelöscht ist.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signature_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id');
            $t->string('document_kind', 20);
            $t->boolean('includes_second_stage')->default(false);
            $t->string('status', 20)->default('prepared');
            $t->string('provider', 20);
            $t->string('provider_document_id', 64)->nullable();
            $t->string('webhook_token_hash', 64)->nullable();
            $t->string('sent_sha256', 64)->nullable();
            $t->string('signed_sha256', 64)->nullable();
            $t->string('initiated_by_type', 20);
            $t->uuid('initiated_by_access_link_id')->nullable();
            $t->uuid('initiated_by_user_id')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('stored_at')->nullable();
            $t->timestamp('remote_deleted_at')->nullable();
            $t->timestamp('withdrawn_at')->nullable();
            $t->timestamp('last_polled_at')->nullable();
            $t->timestamp('next_poll_at')->nullable();
            $t->string('failure_code', 40)->nullable();
            $t->integer('attempts')->default(0);
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'signature_requests_org_id_unique');
            $t->unique(['provider', 'provider_document_id'], 'signature_requests_provider_document_unique');
            $t->unique('webhook_token_hash', 'signature_requests_webhook_token_unique');
            $t->index(['organization_id', 'transition_student_id', 'document_kind'], 'signature_requests_student_index');
            $t->index('initiated_by_access_link_id', 'signature_requests_access_link_index');
            $t->index('initiated_by_user_id', 'signature_requests_user_index');
            $t->foreign(['organization_id', 'transition_student_id'], 'signature_requests_student_fk')
                ->references(['organization_id', 'id'])->on('transition_students')->cascadeOnDelete();
            $t->foreign('initiated_by_access_link_id', 'signature_requests_access_link_fk')
                ->references('id')->on('access_links')->nullOnDelete();
            $t->foreign('initiated_by_user_id', 'signature_requests_user_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('signature_requests', [
            'signature_requests_kind_check' => '"document_kind" in (\'form\', \'special_needs\')',
            'signature_requests_second_stage_check' => 'not "includes_second_stage" or "document_kind" = \'form\'',
            'signature_requests_status_check' => '"status" in (\'prepared\', \'sending\', \'sent\', \'partially_signed\', \'completed\', \'stored\', \'withdrawn\', \'failed\', \'declined\', \'expired\', \'superseded\')',
            'signature_requests_provider_check' => '"provider" in (\'connectors\', \'fake\', \'sign\')',
            'signature_requests_initiated_type_check' => '"initiated_by_type" in (\'access_link\', \'user\')',
            'signature_requests_initiated_one_check' => '"initiated_by_access_link_id" is null or "initiated_by_user_id" is null',
            'signature_requests_token_check' => '"webhook_token_hash" is null or length("webhook_token_hash") = 64',
            'signature_requests_sent_sha_check' => '"sent_sha256" is null or length("sent_sha256") = 64',
            'signature_requests_signed_sha_check' => '"signed_sha256" is null or length("signed_sha256") = 64',
            'signature_requests_sent_at_check' => '"status" <> \'sent\' or "sent_at" is not null',
            'signature_requests_completed_check' => '"status" not in (\'completed\', \'stored\') or "completed_at" is not null',
            'signature_requests_stored_check' => '"status" <> \'stored\' or ("stored_at" is not null and "signed_sha256" is not null)',
            'signature_requests_withdrawn_check' => '"status" <> \'withdrawn\' or "withdrawn_at" is not null',
            'signature_requests_failure_check' => '"failure_code" is null or "status" in (\'failed\', \'declined\', \'expired\')',
            'signature_requests_attempts_check' => '"attempts" between 0 and 1000',
            'signature_requests_lock_check' => '"lock_version" >= 0',
        ]);
        // Höchstens ein aktiver Auftrag je Kind und Dokument; Abgleich nur über fällige Aufträge (gleiche Schreibweise
        // in SQLite und PostgreSQL, nach harden angelegt)
        DB::statement('create unique index "signature_requests_active_unique" on "signature_requests" ("organization_id", "transition_student_id", "document_kind") where "status" in (\'prepared\', \'sending\', \'sent\', \'partially_signed\', \'completed\', \'stored\')');
        DB::statement('create index "signature_requests_due_index" on "signature_requests" ("status", "next_poll_at") where "next_poll_at" is not null');

        Schema::create('signature_signees', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('signature_request_id');
            $t->string('role', 20);
            $t->uuid('transition_teacher_id')->nullable();
            $t->uuid('transition_guardian_id')->nullable();
            $t->integer('signing_order')->default(1);
            $t->string('signature_field', 40);
            $t->string('provider_signee_ref', 64)->nullable();
            $t->timestamp('signed_at')->nullable();
            $t->timestamp('declined_at')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'signature_request_id'], 'signature_signees_request_index');
            $t->index('transition_teacher_id', 'signature_signees_teacher_index');
            $t->index('transition_guardian_id', 'signature_signees_guardian_index');
            $t->foreign(['organization_id', 'signature_request_id'], 'signature_signees_request_fk')
                ->references(['organization_id', 'id'])->on('signature_requests')->cascadeOnDelete();
            $t->foreign('transition_teacher_id', 'signature_signees_teacher_fk')
                ->references('id')->on('transition_teachers')->nullOnDelete();
            $t->foreign('transition_guardian_id', 'signature_signees_guardian_fk')
                ->references('id')->on('transition_guardians')->nullOnDelete();
        });
        StrictSchema::harden('signature_signees', [
            'signature_signees_role_check' => '"role" in (\'teacher\', \'guardian\', \'secondary_teacher\', \'school_head\')',
            // Verweis passt zur Rolle; SET NULL bleibt möglich (kein CHECK «Verweis gesetzt»)
            'signature_signees_teacher_check' => '"role" = \'teacher\' or "transition_teacher_id" is null',
            'signature_signees_guardian_check' => '"role" = \'guardian\' or "transition_guardian_id" is null',
            'signature_signees_order_check' => '"signing_order" between 1 and 50',
            'signature_signees_field_check' => 'length("signature_field") between 1 and 40',
            'signature_signees_outcome_check' => '"signed_at" is null or "declined_at" is null',
        ]);

        Schema::create('signed_documents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('signature_request_id');
            // Schlüssel der Verschlüsselung: app (APP_KEY, Formular) oder special_needs (K4-Schlüssel, Rückseite)
            $t->string('key_ref', 20);
            // encryptString des PDF (nicht zusätzlich base64); nie in Listen laden
            $t->text('content');
            $t->string('sha256', 64);
            $t->integer('size_bytes');
            $t->timestamp('signed_at');
            $t->timestamp('delete_after');
            $t->timestamp('transferred_at')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'signature_request_id'], 'signed_documents_request_unique');
            $t->index('delete_after', 'signed_documents_delete_after_index');
            $t->foreign(['organization_id', 'signature_request_id'], 'signed_documents_request_fk')
                ->references(['organization_id', 'id'])->on('signature_requests')->cascadeOnDelete();
        });
        StrictSchema::harden('signed_documents', [
            'signed_documents_key_check' => '"key_ref" in (\'app\', \'special_needs\')',
            'signed_documents_sha_check' => 'length("sha256") = 64',
            'signed_documents_size_check' => '"size_bytes" between 1 and 20971520',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('signed_documents');
        Schema::dropIfExists('signature_signees');
        Schema::dropIfExists('signature_requests');
    }
};
