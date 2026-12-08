<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Rolle «Schulverwaltung Primarschule» (primary_office, #111, Entscheid Markus 2026-12-08): eigenes Konto, an genau
| eine Primarschulgemeinde gebunden. Erweitert den Rollen-CHECK in users (wie 2026_12_06_000200; role_requests
| bleibt: die Rolle wird nie beantragt) und ergänzt users.sending_municipality_id (einfacher Fremdschlüssel, no action –
| Gemeinden werden archiviert, nicht gelöscht). Regel «primary_office ⇔ Gemeinde gesetzt» als Spalten-CHECK
| (Auflage 253); dass Konto und Gemeinde zur selben Organisation gehören, prüft die App.
*/
return new class extends Migration
{
    private const BEFORE = '"role" in (\'admin\', \'editor\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\')';

    private const AFTER = '"role" in (\'admin\', \'editor\', \'primary_office\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\')';

    public function up(): void
    {
        $this->replaceRoleCheck(self::BEFORE, self::AFTER);

        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->uuid('sending_municipality_id')->nullable();
            $t->index('sending_municipality_id', 'users_municipality_index');
        }, [
            'sending_municipality_id' => ['users_municipality_check', '("role" = \'primary_office\') = ("sending_municipality_id" is not null)'],
        ], [
            'sending_municipality_id' => ['sending_municipalities', 'no action'],
        ]);
    }

    public function down(): void
    {
        if (DB::table('users')->where('role', 'primary_office')->exists()) {
            throw new RuntimeException('Konten mit der Rolle primary_office bestehen noch; zuerst löschen.');
        }
        Schema::table('users', function (Blueprint $t): void {
            if (DB::getDriverName() !== 'sqlite') {
                $t->dropForeign(['sending_municipality_id']);
            }
            $t->dropIndex('users_municipality_index');
            $t->dropColumn('sending_municipality_id');
        });
        $this->replaceRoleCheck(self::AFTER, self::BEFORE);
    }

    private function replaceRoleCheck(string $from, string $to): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('alter table "users" drop constraint "users_role_check"');
            DB::statement('alter table "users" add constraint "users_role_check" check ('.$to.')');

            return;
        }
        $version = (int) DB::selectOne('pragma schema_version')->schema_version;
        DB::statement('pragma writable_schema = on');
        try {
            $changed = DB::update(
                'update sqlite_master set sql = replace(sql, ?, ?) where tbl_name = ? and type = ? and instr(sql, ?) > 0',
                [$from, $to, 'users', 'table', $from],
            );
            if ($changed === 0) {
                throw new RuntimeException('CHECK users_role_check nicht gefunden.');
            }
            DB::statement('pragma schema_version = '.($version + 1));
        } finally {
            DB::statement('pragma writable_schema = off');
        }
        if (DB::selectOne('pragma integrity_check')->integrity_check !== 'ok') {
            throw new RuntimeException('Schema nach dem Ändern des Rollen-CHECKs nicht in Ordnung.');
        }
    }
};
