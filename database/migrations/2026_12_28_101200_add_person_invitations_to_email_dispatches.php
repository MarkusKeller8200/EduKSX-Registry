<?php

use App\Support\SqliteSchemaEdit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Versandprotokoll (#846): erweitert nur die erlaubten Werte von email_dispatches.message_type um «parent_person_invite» (Einladung an eine
| zweite erziehungsberechtigte Person) und «parent_person_code» (Code an die einladende Person). Keine neuen Spalten. Läuft nach
| 2026_12_28_100500_add_parent_new_address_to_email_dispatches (sucht deren CHECK als festen Ausdruck). down() bricht ab, solange
| Einträge dieser Art bestehen.
*/
return new class extends Migration
{
    private const NAME = 'email_dispatches_type_check';

    private const TYPES = ['parent_person_invite', 'parent_person_code'];

    /** Stand nach 2026_12_28_100500_add_parent_new_address_to_email_dispatches */
    private const BEFORE = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\', \'parent_class\', \'access_code\', \'parent_talk_date\', \'talk_date_notice\', \'parent_new_address\')';

    private const AFTER = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\', \'parent_class\', \'access_code\', \'parent_talk_date\', \'talk_date_notice\', \'parent_new_address\', \'parent_person_invite\', \'parent_person_code\')';

    public function up(): void
    {
        $this->apply(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('email_dispatches')->whereIn('message_type', self::TYPES)->exists()) {
            throw new RuntimeException('Versandprotokoll enthält Einladungen zweiter erziehungsberechtigter Personen; zuerst löschen oder die Einschulung entfernen.');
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
