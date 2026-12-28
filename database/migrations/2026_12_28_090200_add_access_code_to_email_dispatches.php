<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Versandprotokoll (#510 Paket 6e): erweitert nur die erlaubten Werte von email_dispatches.message_type um «access_code» (Code zum Einlösen bei
| EduKSX-Ident an eine vorgeschlagene Lehrperson). Keine neuen Spalten, nie der Code. Läuft nach 2026_12_27_016000 (sucht deren CHECK als festen
| Ausdruck). down() bricht ab, solange Einträge dieser Art bestehen.
*/
return new class extends Migration
{
    private const NAME = 'email_dispatches_type_check';

    private const TYPES = ['access_code'];

    /** Stand nach 2026_12_27_016000 */
    private const BEFORE = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\')';

    private const AFTER = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\', \'access_code\')';

    public function up(): void
    {
        $this->apply(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('email_dispatches')->whereIn('message_type', self::TYPES)->exists()) {
            throw new RuntimeException('Versandprotokoll enthält Codes zum Einlösen; zuerst löschen oder die Einschulung entfernen.');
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
