<?php

use App\Support\SqliteSchemaEdit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Versandprotokoll (#723): erweitert nur die erlaubten Werte von email_dispatches.message_type um «parent_address_notice» (Hinweis an die
| Klassenlehrperson, dass eine neue E-Mail-Adresse von Eltern zu bestätigen ist). Keine neuen Spalten. Läuft nach 2026_12_28_100100_add_talk_date_mails (sucht deren
| CHECK als festen Ausdruck). down() bricht ab, solange Einträge dieser Art bestehen.
*/
return new class extends Migration
{
    private const NAME = 'email_dispatches_type_check';

    private const TYPES = ['parent_address_notice'];

    /** Stand nach 2026_12_28_100100_add_talk_date_mails */
    private const BEFORE = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\', \'parent_class\', \'access_code\', \'parent_talk_date\', \'talk_date_notice\')';

    private const AFTER = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\', \'parent_class\', \'access_code\', \'parent_talk_date\', \'talk_date_notice\', \'parent_address_notice\')';

    public function up(): void
    {
        $this->apply(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('email_dispatches')->whereIn('message_type', self::TYPES)->exists()) {
            throw new RuntimeException('Versandprotokoll enthält Hinweise auf neue E-Mail-Adressen von Eltern; zuerst löschen oder die Einschulung entfernen.');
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
