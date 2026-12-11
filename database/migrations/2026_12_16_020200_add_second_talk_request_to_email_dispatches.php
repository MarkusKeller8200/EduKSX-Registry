<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Versandprotokoll zum Zweitgespräch (#229, #230, Auflagen 719, 726): erweitert nur die erlaubten Werte von
| email_dispatches.message_type um «second_talk_request» (Mitteilung an Schulleitung bzw. Verwaltung Sek über eine neue
| Anfrage, ohne Personendaten) und «second_talk_invite» (Einladung der Eltern, nur mit eingeschalteter
| Elternmail). Keine neuen Spalten; der Eintrag hält wie bisher nur Adresse (Eltern: gekürzt), Zeit, Art, Status und
| Versandweg fest, ohne Bezug zum Kind.
|
| Läuft nach 2026_12_14_060100 (decision_pdf_parents), weil sie den bisherigen CHECK als festen Ausdruck sucht. SQLite
| wie dort (writable_schema). down() bricht ab, solange Einträge dieser Arten bestehen.
*/
return new class extends Migration
{
    private const NAME = 'email_dispatches_type_check';

    /** Stand nach Z6 (2026_12_14_060100: PDF an die Eltern) */
    private const BEFORE = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\')';

    private const AFTER = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\')';

    public function up(): void
    {
        $this->apply(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('email_dispatches')->whereIn('message_type', ['second_talk_request', 'second_talk_invite'])->exists()) {
            throw new RuntimeException('Versandprotokoll enthält Mitteilungen zu Anfragen bzw. Einladungen zum Zweitgespräch; zuerst löschen oder die Einschulung entfernen.');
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
