<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Übertragung ins Escola-Dossier (#17, KONZEPT-UEBERTRITT U20/U24, Plan #16/#17 mit Nachtrag, Auflagen 150, 156–161):
| - transition_students: bestätigte Zuordnung zur Escola-ID (eindeutig je Organisation), Zeitpunkt und bestätigende
|   Person (einfacher Fremdschlüssel, SET NULL). Additiv über StrictSchema::addColumns; die Regel «ID ⇔ bestätigt» als
|   Spalten-CHECK (SQLite kennt bei ADD COLUMN nur Spalten-CHECKs, der Ausdruck darf die zuvor angelegte Spalte nennen).
| - escola_transfers: Protokoll je Dokument und Versuch, ohne Namen, Inhalte, Fremdtexte (nur feste Fehlercodes,
|   Auflage 160). Verweise auf Kind, signiertes Dokument und Personen als einfacher Fremdschlüssel mit SET NULL
|   (zusammengesetzt würde auch organization_id leeren); das Protokoll überlebt das Löschen des PDF.
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('transition_students', function (Blueprint $t): void {
            $t->integer('escola_student_id')->nullable();
            $t->timestamp('escola_link_confirmed_at')->nullable();
            $t->uuid('escola_link_confirmed_by_id')->nullable();
            $t->unique(['organization_id', 'escola_student_id'], 'transition_students_escola_unique');
            $t->index('escola_link_confirmed_by_id', 'transition_students_escola_confirmed_by_index');
        }, [
            'escola_student_id' => ['transition_students_escola_id_check', '"escola_student_id" is null or "escola_student_id" > 0'],
            'escola_link_confirmed_at' => ['transition_students_escola_confirmed_check', '("escola_student_id" is null and "escola_link_confirmed_at" is null) or ("escola_student_id" is not null and "escola_link_confirmed_at" is not null)'],
        ], [
            'escola_link_confirmed_by_id' => ['users', 'set null'],
        ]);

        Schema::create('escola_transfers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_student_id')->nullable();
            $t->uuid('signed_document_id')->nullable();
            $t->string('document_kind', 20);
            $t->integer('escola_student_id');
            $t->integer('escola_file_id')->nullable();
            $t->boolean('dry_run')->default(false);
            $t->string('status', 20);
            $t->string('error_code', 40)->nullable();
            $t->uuid('performed_by_id')->nullable();
            $t->timestamp('performed_at');
            $t->timestamp('undone_at')->nullable();
            $t->uuid('undone_by_id')->nullable();
            $t->timestamps();
            $t->index(['organization_id', 'transition_student_id'], 'escola_transfers_student_index');
            $t->index('transition_student_id', 'escola_transfers_student_fk_index');
            $t->index('signed_document_id', 'escola_transfers_document_index');
            $t->index('performed_by_id', 'escola_transfers_performed_by_index');
            $t->index('undone_by_id', 'escola_transfers_undone_by_index');
            $t->index('performed_at', 'escola_transfers_performed_at_index');
            $t->foreign('transition_student_id', 'escola_transfers_student_fk')
                ->references('id')->on('transition_students')->nullOnDelete();
            $t->foreign('signed_document_id', 'escola_transfers_document_fk')
                ->references('id')->on('signed_documents')->nullOnDelete();
            $t->foreign('performed_by_id', 'escola_transfers_performed_by_fk')
                ->references('id')->on('users')->nullOnDelete();
            $t->foreign('undone_by_id', 'escola_transfers_undone_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
        // feste Fehlercodes wie App\Escola\EscolaException::CODES (Stand dieser Migration, Auflage 160)
        $codes = implode(', ', array_map(fn (string $c): string => "'{$c}'", [
            'not_configured',
            'not_allowed',
            'login_failed',
            'login_not_possible',
            'code_invalid',
            'session_expired',
            'forbidden',
            'not_found',
            'invalid_request',
            'rate_limited',
            'provider_error',
            'unreachable',
            'invalid_response',
            'folder_not_configured',
            'folder_missing',
            'folder_visible',
            'folder_visibility_unknown',
            'file_exists',
            'document_invalid',
            'not_recorded',
        ]));
        StrictSchema::harden('escola_transfers', [
            'escola_transfers_kind_check' => '"document_kind" in (\'form\', \'special_needs\')',
            'escola_transfers_status_check' => '"status" in (\'succeeded\', \'failed\', \'undone\')',
            'escola_transfers_dry_run_check' => '"dry_run" in (0, 1)',
            'escola_transfers_escola_id_check' => '"escola_student_id" > 0',
            'escola_transfers_file_id_check' => '"escola_file_id" is null or "escola_file_id" > 0',
            // Probelauf ohne Datei; echte, gelungene bzw. rückgängig gemachte Übertragung mit Datei
            'escola_transfers_dry_run_file_check' => '(not "dry_run" or "escola_file_id" is null) and ("dry_run" or "status" = \'failed\' or "escola_file_id" is not null)',
            'escola_transfers_undone_check' => '("status" = \'undone\' and "undone_at" is not null and not "dry_run") or ("status" <> \'undone\' and "undone_at" is null and "undone_by_id" is null)',
            'escola_transfers_error_check' => '("status" = \'failed\' and "error_code" in ('.$codes.')) or ("status" <> \'failed\' and "error_code" is null)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('escola_transfers');
        Schema::table('transition_students', function (Blueprint $t): void {
            $t->dropUnique('transition_students_escola_unique');
            $t->dropIndex('transition_students_escola_confirmed_by_index');
            $t->dropColumn(['escola_student_id', 'escola_link_confirmed_at', 'escola_link_confirmed_by_id']);
        });
    }
};
