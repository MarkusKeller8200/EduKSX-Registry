<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Versandprotokoll der Einladung zum Anhörungstermin (#203, Paket Z8, Datenschutz-Auflage 638): erweitert nur die
| erlaubten Werte von email_dispatches.message_type um «hearing_invitation». Keine neuen Spalten; der Eintrag hält wie
| bisher nur dienstliche Adresse, Zeit, Art und Status fest, ohne Bezug zum Kind.
|
| PostgreSQL: CHECK löschen und neu anlegen. SQLite (Tests, lokal): Ausdruck im gespeicherten Schema ersetzen
| (writable_schema) und Schemaversion erhöhen, wie 2026_12_06_000200_add_secretariat_role. Findet die Migration den
| Ausdruck nicht, bricht sie ab. down() bricht ab, solange Einträge dieser Art bestehen.
*/
return new class extends Migration
{
    private const NAME = 'email_dispatches_type_check';

    /** Stand nach P3 (2026_12_09_030300: Mitteilung zum zweiten Gespräch) */
    private const BEFORE = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\')';

    private const AFTER = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\')';

    public function up(): void
    {
        $this->apply(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('email_dispatches')->where('message_type', 'hearing_invitation')->exists()) {
            throw new RuntimeException('Versandprotokoll enthält Einladungen zu Anhörungsterminen; zuerst löschen oder die Einschulung entfernen.');
        }
        $this->apply(self::AFTER, self::BEFORE);
    }

    private function apply(string $from, string $to): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(sprintf('alter table "email_dispatches" drop constraint "%s"', self::NAME));
            DB::statement(sprintf('alter table "email_dispatches" add constraint "%s" check (%s)', self::NAME, $to));

            return;
        }
        $version = (int) DB::selectOne('pragma schema_version')->schema_version;
        DB::statement('pragma writable_schema = on');
        try {
            $changed = DB::update(
                'update sqlite_master set sql = replace(sql, ?, ?) where type = \'table\' and tbl_name = ? and instr(sql, ?) > 0',
                [$from, $to, 'email_dispatches', $from],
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
