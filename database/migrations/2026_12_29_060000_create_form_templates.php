<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Übertrittsformulare (#933, U146, Auflagen 2330–2339): Fassungen der Formulare V8 je Dokument. Ohne `version` ist die Zeile ein
| Entwurf (höchstens einer je Dokument), es gilt die höchste Version. `content` = bereinigtes PDF (Base64), leer = mitgelieferter
| Hintergrund; `layout` = Stellen der Felder, leer = Standard. Zurückgezogene Fassungen haben beides nicht mehr.
| document_codes.form_template_id: Fassung des gedruckten Blatts, leer = Standard. Der Verweis enthält Organisation und Dokument.
| document_codes.signed_at: Dieses Blatt wurde zuletzt unterschrieben (vor Ort, DeepSign, Papier); seine Fassung gilt für das Dokument weiter.
| Keine Personendaten vorgesehen. Additiv; down() bricht ab, sobald Fassungen bestehen.
*/
return new class extends Migration
{
    private const FK = 'constraint "document_codes_form_template_fk" foreign key ("organization_id", "form_template_id", "document") references "form_templates" ("organization_id", "id", "document")';

    public function up(): void
    {
        Schema::create('form_templates', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('document', 20);
            $t->integer('version')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->timestamp('withdrawn_at')->nullable();
            $t->longText('content')->nullable();
            $t->char('sha256', 64)->nullable();
            $t->json('layout')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id', 'document'], 'form_templates_org_id_document_unique');
            $t->unique(['organization_id', 'document', 'version'], 'form_templates_version_unique');
        });
        StrictSchema::harden('form_templates', [
            'form_templates_document_check' => '"document" in (\'personaldaten\', \'ze1\', \'ze2\', \'rueckseite\')',
            'form_templates_release_check' => '("released_at" is null) = ("version" is null)',
            'form_templates_version_check' => '"version" is null or "version" >= 1',
            'form_templates_content_check' => '("content" is null) = ("sha256" is null)',
            'form_templates_sha256_check' => '"sha256" is null or length("sha256") = 64',
            'form_templates_withdrawn_check' => '"withdrawn_at" is null or ("version" is not null and "content" is null and "layout" is null)',
            'form_templates_lock_check' => '"lock_version" >= 0',
        ]);
        DB::statement('create unique index "form_templates_draft_unique" on "form_templates" ("organization_id", "document") where "version" is null');

        StrictSchema::addColumns('document_codes', function (Blueprint $t): void {
            $t->uuid('form_template_id')->nullable();
            $t->timestamp('signed_at')->nullable();
        });
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('document_codes', fn (string $sql): string => SqliteSchemaEdit::appendConstraint($sql, self::FK));
        } else {
            $db->statement('alter table "document_codes" add '.self::FK);
        }
        Schema::table('document_codes', function (Blueprint $t): void {
            $t->index(['organization_id', 'form_template_id', 'document'], 'document_codes_form_template_index');
        });
    }

    public function down(): void
    {
        if (DB::table('form_templates')->exists()) {
            throw new RuntimeException('Es bestehen Fassungen der Übertrittsformulare. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('document_codes', fn (string $sql): string => SqliteSchemaEdit::replaceOnce($sql, ', '.self::FK, ''));
        } else {
            $db->statement('alter table "document_codes" drop constraint "document_codes_form_template_fk"');
        }
        Schema::table('document_codes', fn (Blueprint $t) => $t->dropIndex('document_codes_form_template_index'));
        Schema::table('document_codes', fn (Blueprint $t) => $t->dropColumn(['form_template_id', 'signed_at']));
        Schema::dropIfExists('form_templates');
    }
};
