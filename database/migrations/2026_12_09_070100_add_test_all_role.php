<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Testmodus (KONZEPT-ADMIN AD23, nur dev; Auflagen 410–419): Rolle «test_all» der Super-Testperson «Test Alle Rollen».
| Erweitert den Rollen-CHECK in users (wie 2026_12_09_020100) so, dass test_all nur bei einer Testperson
| (is_test_persona, damit auch nur in der reservierten Domain, users_test_persona_check) gespeichert werden kann
| (Auflage 411). role_requests bleibt: die Rolle wird nie beantragt. Rechte erhält die Rolle nur im eingeschalteten
| Testmodus (User::roleNames, Auflage 410).
*/
return new class extends Migration
{
    private const BEFORE = '"role" in (\'admin\', \'editor\', \'primary_office\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\')';

    private const AFTER = '"role" in (\'admin\', \'editor\', \'primary_office\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\') or ("role" = \'test_all\' and "is_test_persona")';

    public function up(): void
    {
        $this->replaceRoleCheck(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('users')->where('role', 'test_all')->exists()) {
            throw new RuntimeException('Testpersonen mit der Rolle test_all bestehen noch; zuerst löschen.');
        }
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
