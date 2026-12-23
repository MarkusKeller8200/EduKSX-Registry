<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Konto durch ein neues ersetzt (#477, KONZEPT-ANMELDUNG §4a VK4 a): users.lock_reason kennt neu «replaced».
| Additiv: Ein früherer Code behandelt den neuen Grund wie «unused». Beim Rücknehmen bleibt das Konto gesperrt, ohne Grund.
*/
return new class extends Migration
{
    private const BEFORE = "\"lock_reason\" in ('role_ended', 'unused', 'not_returned')";

    private const AFTER = "\"lock_reason\" in ('role_ended', 'unused', 'not_returned', 'replaced')";

    public function up(): void
    {
        $this->replaceReasonCheck(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        DB::table('users')->where('lock_reason', 'replaced')->update(['lock_reason' => null]);
        $this->replaceReasonCheck(self::AFTER, self::BEFORE);
    }

    /** SQLite kennt kein ALTER für CHECK, und auf users zeigen Fremdschlüssel (wie 2026_12_09_070100). */
    private function replaceReasonCheck(string $from, string $to): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('alter table "users" drop constraint "users_lock_reason_check"');
            DB::statement('alter table "users" add constraint "users_lock_reason_check" check ("lock_reason" is null or '.$to.')');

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
                throw new RuntimeException('CHECK users_lock_reason_check nicht gefunden.');
            }
            DB::statement('pragma schema_version = '.($version + 1));
        } finally {
            DB::statement('pragma writable_schema = off');
        }
        if (DB::selectOne('pragma integrity_check')->integrity_check !== 'ok') {
            throw new RuntimeException('Schema nach dem Ändern des CHECKs nicht in Ordnung.');
        }
    }
};
