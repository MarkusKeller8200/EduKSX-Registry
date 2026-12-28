<?php

use App\Support\SqliteSchemaEdit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Versandprotokoll (#510 Paket 6e): erweitert nur die erlaubten Werte von email_dispatches.message_type um «access_code» (Code zum Einlösen bei
| EduKSX-Ident an eine vorgeschlagene Lehrperson). Keine neuen Spalten, nie der Code. Läuft nach 2026_12_28_000300 (sucht deren CHECK als festen
| Ausdruck). down() bricht ab, solange Einträge dieser Art bestehen.
*/
return new class extends Migration
{
    private const NAME = 'email_dispatches_type_check';

    private const TYPES = ['access_code'];

    /** Stand nach 2026_12_28_000300 */
    private const BEFORE = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\', \'parent_class\')';

    private const AFTER = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\', \'parent_class\', \'access_code\')';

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
        if (DB::getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('email_dispatches', fn (string $sql): string => SqliteSchemaEdit::replaceOnce($sql, $from, $to));

            return;
        }
        DB::statement(sprintf('alter table "email_dispatches" drop constraint "%s"', self::NAME));
        DB::statement(sprintf('alter table "email_dispatches" add constraint "%s" check (%s)', self::NAME, $to));
    }
};
