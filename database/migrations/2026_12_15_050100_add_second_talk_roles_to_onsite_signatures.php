<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Unterschrift vor Ort auch für Schulleitung und Lehrperson der Sekundarschule (#217, Entscheid U53, Auflagen 685–688):
| Am Zweitgespräch unterschreiben alle Beteiligten. signer_role neu auch secondary_teacher und school_head (nur ZE2 bzw.
| Formular mit ZE2; der Code lässt sie für andere Dokumente nicht zu). CHECK ersetzen; SQLite über sqlite_master.
|
| down() bricht ab, sobald Unterschriften dieser Rollen bestehen.
*/
return new class extends Migration
{
    private const NAME = 'onsite_signatures_signer_role_check';

    /** Stand nach Z4 (2026_12_13_040100) */
    private const BEFORE = '"signer_role" in (\'guardian_1\', \'guardian_2\', \'teacher\')';

    private const AFTER = '"signer_role" in (\'guardian_1\', \'guardian_2\', \'teacher\', \'secondary_teacher\', \'school_head\')';

    public function up(): void
    {
        $this->apply(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('onsite_signatures')->whereIn('signer_role', ['secondary_teacher', 'school_head'])->exists()) {
            throw new RuntimeException('Es bestehen Unterschriften vor Ort von Schulleitung oder Lehrperson Sek; zuerst Formulare wieder öffnen.');
        }
        $this->apply(self::AFTER, self::BEFORE);
    }

    private function apply(string $from, string $to): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(sprintf('alter table "onsite_signatures" drop constraint "%s"', self::NAME));
            DB::statement(sprintf('alter table "onsite_signatures" add constraint "%s" check (%s)', self::NAME, $to));

            return;
        }
        $version = (int) DB::selectOne('pragma schema_version')->schema_version;
        DB::statement('pragma writable_schema = on');
        try {
            $changed = DB::update(
                'update sqlite_master set sql = replace(sql, ?, ?) where type = \'table\' and tbl_name = ? and instr(sql, ?) > 0',
                [$from, $to, 'onsite_signatures', $from],
            );
            if ($changed === 0) {
                throw new RuntimeException('CHECK '.self::NAME.' nicht gefunden.');
            }
            DB::statement('pragma schema_version = '.($version + 1));
        } finally {
            DB::statement('pragma writable_schema = off');
        }
        if (DB::selectOne('pragma integrity_check')->integrity_check !== 'ok') {
            throw new RuntimeException('Schema nach dem Ändern von '.self::NAME.' nicht in Ordnung.');
        }
    }
};
