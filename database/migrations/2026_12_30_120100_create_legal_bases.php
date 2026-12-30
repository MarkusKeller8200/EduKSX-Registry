<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Rechtsgrundlagen je Einschulung (#832, U156, Auflage 2443).
| legal_bases: eigene Fassungen der Schule. Die Fassungen von EduKSX liegen in resources/legal.
| round_legal_bases: Freigaben je Einschulung mit Gültigkeitsdatum. `content` ist eine Kopie des freigegebenen Wortlauts und ändert sich nie;
| ohne Freigabe gilt der mitgelieferte Stand (resources/legal/1.json), der auf V8 gedruckt ist.
| document_codes.round_legal_basis_id: Rechtsstand des gedruckten Blatts, leer = mitgelieferter Stand. Eine Freigabe, mit der ein Blatt gedruckt ist, lässt
| sich nicht löschen; aufgeschoben geprüft, weil das Löschen der Einschulung beide Seiten entfernt.
| Keine Personendaten ausser der Kennung, wer erfasst und freigegeben hat. Additiv; down() bricht ab, sobald es Fassungen gibt.
*/
return new class extends Migration
{
    private const FK = 'constraint "document_codes_legal_basis_fk" foreign key ("organization_id", "round_legal_basis_id") references "round_legal_bases" ("organization_id", "id") deferrable initially deferred';

    public function up(): void
    {
        Schema::create('legal_bases', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('label', 120);
            $t->json('content');
            $t->date('checked_on');
            $t->integer('lock_version')->default(0);
            $t->foreignUuid('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'legal_bases_org_id_unique');
            $t->index('created_by_id');
            $t->index('updated_by_id');
        });
        StrictSchema::harden('legal_bases', [
            'legal_bases_label_check' => 'length("label") between 1 and 120',
            'legal_bases_lock_check' => '"lock_version" >= 0',
        ]);

        Schema::create('round_legal_bases', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->string('source', 10);
            $t->smallInteger('edition')->nullable();
            $t->string('label', 120);
            $t->json('content');
            $t->date('checked_on');
            $t->date('valid_from');
            $t->foreignUuid('released_by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('released_at');
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'round_legal_bases_org_id_unique');
            $t->unique(['organization_id', 'transition_round_id', 'valid_from'], 'round_legal_bases_valid_unique');
            $t->index('released_by_id');
            $t->foreign(['organization_id', 'transition_round_id'], 'round_legal_bases_round_fk')->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
        });
        StrictSchema::harden('round_legal_bases', [
            'round_legal_bases_source_check' => '"source" in (\'eduksx\', \'own\')',
            'round_legal_bases_edition_check' => '("source" = \'eduksx\') = ("edition" is not null)',
            'round_legal_bases_number_check' => '"edition" is null or "edition" >= 1',
            'round_legal_bases_label_check' => 'length("label") between 1 and 120',
        ]);

        StrictSchema::addColumns('document_codes', function (Blueprint $t): void {
            $t->uuid('round_legal_basis_id')->nullable();
        });
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('document_codes', fn (string $sql): string => SqliteSchemaEdit::appendConstraint($sql, self::FK));
        } else {
            $db->statement('alter table "document_codes" add '.self::FK);
        }
        Schema::table('document_codes', function (Blueprint $t): void {
            $t->index(['organization_id', 'round_legal_basis_id'], 'document_codes_legal_basis_index');
        });
    }

    public function down(): void
    {
        if (DB::table('legal_bases')->exists() || DB::table('round_legal_bases')->exists()) {
            throw new RuntimeException('Es bestehen Fassungen der Rechtsgrundlagen. Rückgängig machen würde sie löschen – abgebrochen.');
        }
        /** @var Connection $db */
        $db = Schema::getConnection();
        if ($db->getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('document_codes', fn (string $sql): string => SqliteSchemaEdit::replaceOnce($sql, ', '.self::FK, ''));
        } else {
            $db->statement('alter table "document_codes" drop constraint "document_codes_legal_basis_fk"');
        }
        Schema::table('document_codes', function (Blueprint $t): void {
            $t->dropIndex('document_codes_legal_basis_index');
        });
        Schema::table('document_codes', fn (Blueprint $t) => $t->dropColumn('round_legal_basis_id'));
        Schema::drop('round_legal_bases');
        Schema::drop('legal_bases');
    }
};
