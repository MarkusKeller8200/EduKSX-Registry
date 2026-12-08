<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Lieferung der Listen durch die Primarschulgemeinden (#111, Schritte 2 und 3 des Assistenten #110):
| - municipality_deliveries: je Einschulung und Gemeinde höchstens eine Einladung mit Frist, eingeladener Person,
|   letzter Erinnerung und letzter Lieferung (Importlauf). Ohne Zeile gilt «nicht eingeladen». Keine Personendaten
|   ausser Konto-IDs (Auflage 256); gelöscht mit der Einschulung (cascade). Personen und Importlauf als einfacher
|   Fremdschlüssel mit SET NULL (zusammengesetzt würde auch organization_id leeren).
| - email_dispatches: neue Arten delivery_invitation, delivery_reminder, delivery_received im Versandprotokoll
|   (Auflage 254). CHECK wie in 2026_12_06_000200 ersetzt (PostgreSQL drop/add, SQLite writable_schema).
*/
return new class extends Migration
{
    private const TYPES_BEFORE = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\')';

    private const TYPES_AFTER = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\')';

    public function up(): void
    {
        Schema::create('municipality_deliveries', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('transition_round_id');
            $t->uuid('sending_municipality_id');
            $t->date('due_on');
            $t->timestamp('invited_at');
            $t->uuid('invited_by_id')->nullable();
            $t->uuid('invited_user_id')->nullable();
            $t->timestamp('last_reminded_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->uuid('delivered_by_id')->nullable();
            $t->uuid('import_run_id')->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'municipality_deliveries_org_id_unique');
            $t->unique(['organization_id', 'transition_round_id', 'sending_municipality_id'], 'municipality_deliveries_round_municipality_unique');
            $t->index(['organization_id', 'sending_municipality_id'], 'municipality_deliveries_municipality_index');
            $t->index('invited_by_id', 'municipality_deliveries_invited_by_index');
            $t->index('invited_user_id', 'municipality_deliveries_invited_user_index');
            $t->index('delivered_by_id', 'municipality_deliveries_delivered_by_index');
            $t->index('import_run_id', 'municipality_deliveries_import_run_index');
            $t->foreign(['organization_id', 'transition_round_id'], 'municipality_deliveries_round_fk')
                ->references(['organization_id', 'id'])->on('transition_rounds')->cascadeOnDelete();
            $t->foreign(['organization_id', 'sending_municipality_id'], 'municipality_deliveries_municipality_fk')
                ->references(['organization_id', 'id'])->on('sending_municipalities');
            $t->foreign('invited_by_id', 'municipality_deliveries_invited_by_fk')->references('id')->on('users')->nullOnDelete();
            $t->foreign('invited_user_id', 'municipality_deliveries_invited_user_fk')->references('id')->on('users')->nullOnDelete();
            $t->foreign('delivered_by_id', 'municipality_deliveries_delivered_by_fk')->references('id')->on('users')->nullOnDelete();
            $t->foreign('import_run_id', 'municipality_deliveries_import_run_fk')->references('id')->on('import_runs')->nullOnDelete();
        });
        StrictSchema::harden('municipality_deliveries', [
            'municipality_deliveries_delivered_by_check' => '"delivered_by_id" is null or "delivered_at" is not null',
            'municipality_deliveries_import_run_check' => '"import_run_id" is null or "delivered_at" is not null',
            'municipality_deliveries_reminded_check' => '"last_reminded_at" is null or "last_reminded_at" >= "invited_at"',
            'municipality_deliveries_lock_version_check' => '"lock_version" >= 0',
        ]);

        $this->replaceTypeCheck(self::TYPES_BEFORE, self::TYPES_AFTER);
    }

    public function down(): void
    {
        DB::table('email_dispatches')->whereIn('message_type', ['delivery_invitation', 'delivery_reminder', 'delivery_received'])->delete();
        $this->replaceTypeCheck(self::TYPES_AFTER, self::TYPES_BEFORE);
        Schema::dropIfExists('municipality_deliveries');
    }

    private function replaceTypeCheck(string $from, string $to): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('alter table "email_dispatches" drop constraint "email_dispatches_type_check"');
            DB::statement('alter table "email_dispatches" add constraint "email_dispatches_type_check" check ('.$to.')');

            return;
        }
        $version = (int) DB::selectOne('pragma schema_version')->schema_version;
        DB::statement('pragma writable_schema = on');
        try {
            $changed = DB::update(
                'update sqlite_master set sql = replace(sql, ?, ?) where tbl_name = ? and type = ? and instr(sql, ?) > 0',
                [$from, $to, 'email_dispatches', 'table', $from],
            );
            if ($changed === 0) {
                throw new RuntimeException('CHECK email_dispatches_type_check nicht gefunden.');
            }
            DB::statement('pragma schema_version = '.($version + 1));
        } finally {
            DB::statement('pragma writable_schema = off');
        }
        if (DB::selectOne('pragma integrity_check')->integrity_check !== 'ok') {
            throw new RuntimeException('Schema nach dem Ändern des CHECKs der Versandarten nicht in Ordnung.');
        }
    }
};
