<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Rolle «Schulverwaltung Primarschule – Admin» (primary_office_admin, #159 Teil A): wie primary_office an genau eine
| Primarschulgemeinde gebunden, dazu das Recht primary_staff.manage (Personen der eigenen Gemeinde erfassen). Erweitert
| zuerst die Regel «Primar-Rolle ⇔ Gemeinde gesetzt» (users_municipality_check, Auflage 253) und dann den Rollen-CHECK
| (Vorgehen wie 2026_12_09_070100; der Teil test_all bleibt unverändert). Keine automatische Admin-Vergabe an bestehende
| Konten (Auflage 435): Admin setzt die Schulverwaltung Sek auf «Schulen erfassen».
*/
return new class extends Migration
{
    private const ROLE_BEFORE = '"role" in (\'admin\', \'editor\', \'primary_office\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\') or ("role" = \'test_all\' and "is_test_persona")';

    private const ROLE_AFTER = '"role" in (\'admin\', \'editor\', \'primary_office\', \'primary_office_admin\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\') or ("role" = \'test_all\' and "is_test_persona")';

    private const MUNICIPALITY_BEFORE = '("role" = \'primary_office\') = ("sending_municipality_id" is not null)';

    private const MUNICIPALITY_AFTER = '("role" in (\'primary_office\', \'primary_office_admin\')) = ("sending_municipality_id" is not null)';

    public function up(): void
    {
        $this->replaceCheck('users_municipality_check', self::MUNICIPALITY_BEFORE, self::MUNICIPALITY_AFTER);
        $this->replaceCheck('users_role_check', self::ROLE_BEFORE, self::ROLE_AFTER);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'primary_office_admin')->update(['role' => 'primary_office']);
        $this->replaceCheck('users_role_check', self::ROLE_AFTER, self::ROLE_BEFORE);
        $this->replaceCheck('users_municipality_check', self::MUNICIPALITY_AFTER, self::MUNICIPALITY_BEFORE);
    }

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
