<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Klassenzuteilung im Elternzugang (#739, U105): additiv und nullable.
|
| - transition_rounds.class_announcement_on: ab wann Eltern die Klasse sehen; nur ein Datum
| - parent_accesses.class_announced_at: wann die Person zuletzt darüber benachrichtigt wurde
| - email_dispatches.message_type: zusätzlich «parent_class»
|
| down() bricht ab, solange Einträge dieser Mailart bestehen.
*/
return new class extends Migration
{
    private const NAME = 'email_dispatches_type_check';

    /** Stand nach 2026_12_27_016000 */
    private const BEFORE = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\')';

    private const AFTER = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\', \'parent_class\')';

    public function up(): void
    {
        StrictSchema::addColumns('transition_rounds', function (Blueprint $t): void {
            $t->date('class_announcement_on')->nullable();
        }, []);
        StrictSchema::addColumns('parent_accesses', function (Blueprint $t): void {
            $t->timestamp('class_announced_at')->nullable();
        }, []);
        $this->allow(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('email_dispatches')->where('message_type', 'parent_class')->exists()) {
            throw new RuntimeException('Versandprotokoll enthält Mails zur Klassenzuteilung; zuerst löschen oder die Einschulung entfernen.');
        }
        $this->allow(self::AFTER, self::BEFORE);
        Schema::table('parent_accesses', fn (Blueprint $t) => $t->dropColumn('class_announced_at'));
        Schema::table('transition_rounds', fn (Blueprint $t) => $t->dropColumn('class_announcement_on'));
    }

    private function allow(string $from, string $to): void
    {
        if (DB::getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('email_dispatches', fn (string $sql): string => SqliteSchemaEdit::replaceOnce($sql, $from, $to));

            return;
        }
        DB::statement(sprintf('alter table "email_dispatches" drop constraint "%s"', self::NAME));
        DB::statement(sprintf('alter table "email_dispatches" add constraint "%s" check (%s)', self::NAME, $to));
    }
};
