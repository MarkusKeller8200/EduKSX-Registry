<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Frist nach dem Öffnen durch den Bestandsabgleich mit EduKSX-Ident (#432, Auflage 1469, EduKSX-Architektur #388, GR11):
| - users.ident_login_due_on: bis zu diesem Tag braucht es eine Anmeldung mit passender Funktion; leer = keine Frist;
| - users.lock_reason: neuer Wert «not_returned», wenn sie abgelaufen ist.
| Additiv: Ein früherer Code behandelt den neuen Grund wie «unused».
*/
return new class extends Migration
{
    private const BEFORE = "\"lock_reason\" in ('role_ended', 'unused')";

    private const AFTER = "\"lock_reason\" in ('role_ended', 'unused', 'not_returned')";

    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->date('ident_login_due_on')->nullable();
        });
        $this->replaceReasonCheck(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        DB::table('users')->where('lock_reason', 'not_returned')->update(['lock_reason' => 'unused']);
        $this->replaceReasonCheck(self::AFTER, self::BEFORE);
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ident_login_due_on'));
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
