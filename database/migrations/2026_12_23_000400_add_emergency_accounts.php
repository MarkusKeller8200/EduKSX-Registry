<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Zwei Notfallkonten (#432 R21, docs/plan/PLAN-432-IDENT-ROLLEN-2026-12.md Abschnitt 9). Additiv:
| - users.emergency_no: 1 oder 2, je Schule einmal; nur zusammen mit der Rolle `emergency` und mit zweitem Faktor;
| - die Rolle `emergency` gibt in älteren Ständen der Anwendung keine Rechte.
| Keine Personendaten: Die Konten gehören keiner Person.
*/
return new class extends Migration
{
    private const ROLE_BEFORE = '"role" in (\'admin\', \'editor\', \'primary_office\', \'primary_office_admin\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\') or ("role" = \'test_all\' and "is_test_persona")';

    private const ROLE_AFTER = '"role" in (\'admin\', \'editor\', \'emergency\', \'primary_office\', \'primary_office_admin\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\') or ("role" = \'test_all\' and "is_test_persona")';

    public function up(): void
    {
        $this->replaceCheck('users_role_check', self::ROLE_BEFORE, self::ROLE_AFTER);
        StrictSchema::addColumns('users', function (Blueprint $t): void {
            $t->unsignedSmallInteger('emergency_no')->nullable();
            $t->unique(['organization_id', 'emergency_no'], 'users_emergency_no_unique');
        }, [
            'emergency_no' => ['users_emergency_check', '("role" = \'emergency\') = ("emergency_no" is not null) and ("emergency_no" is null or ("emergency_no" in (1, 2) and "two_factor_secret" is not null and "two_factor_confirmed_at" is not null and not "is_test_persona"))'],
        ]);
    }

    public function down(): void
    {
        if (DB::table('users')->where('role', 'emergency')->exists()) {
            throw new RuntimeException('Es bestehen Notfallkonten; zuerst mit registry:notfallkonto entfernen.');
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropUnique('users_emergency_no_unique'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('emergency_no'));
        $this->replaceCheck('users_role_check', self::ROLE_AFTER, self::ROLE_BEFORE);
    }

    /** Wie 2026_12_11_020100: Auf `users` verweisen andere Tabellen, darum in SQLite ohne Neuaufbau. */
    private function replaceCheck(string $name, string $from, string $to): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('alter table "users" drop constraint "'.$name.'"');
            DB::statement('alter table "users" add constraint "'.$name.'" check ('.$to.')');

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
                throw new RuntimeException('CHECK '.$name.' nicht gefunden.');
            }
            DB::statement('pragma schema_version = '.($version + 1));
        } finally {
            DB::statement('pragma writable_schema = off');
        }
        if (DB::selectOne('pragma integrity_check')->integrity_check !== 'ok') {
            throw new RuntimeException('Schema nach dem Ändern von '.$name.' nicht in Ordnung.');
        }
    }
};
