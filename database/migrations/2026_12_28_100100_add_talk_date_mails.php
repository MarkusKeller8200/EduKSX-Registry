<?php

use App\Support\SqliteSchemaEdit;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Datum des Standortgesprächs per E-Mail (#744, U103):
|
| - parent_accesses.talk_mail_at, talk_mail_for: wann die Mail an diese Person ausgelöst wurde und für welches Datum
| - transition_forms.talk_notice_at, talk_notice_for: dasselbe für die Lehrperson der Sek, ohne die Person zu nennen
| - second_talk_teachers.joins_location_talks: von der Schulleitung Sek dafür freigegeben, Vorgabe nein
| - email_dispatches.message_type: zusätzlich «parent_talk_date» und «talk_date_notice»
|
| Läuft nach 2026_12_28_090200 (sucht deren CHECK als festen Ausdruck). down() bricht ab, solange Einträge dieser Arten bestehen.
*/
return new class extends Migration
{
    private const NAME = 'email_dispatches_type_check';

    private const TYPES = ['parent_talk_date', 'talk_date_notice'];

    /** Stand nach 2026_12_28_090200 */
    private const BEFORE = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\', \'parent_class\', \'access_code\')';

    private const AFTER = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\', \'parent_appointment\', \'signature_reminder\', \'parent_one_time_code\', \'task_reminder\', \'query_notice\', \'parent_class\', \'access_code\', \'parent_talk_date\', \'talk_date_notice\')';

    public function up(): void
    {
        StrictSchema::addColumns('parent_accesses', function (Blueprint $t): void {
            $t->timestamp('talk_mail_at')->nullable();
            $t->date('talk_mail_for')->nullable();
        });
        StrictSchema::addColumns('transition_forms', function (Blueprint $t): void {
            $t->timestamp('talk_notice_at')->nullable();
            $t->date('talk_notice_for')->nullable();
        });
        StrictSchema::addColumns('second_talk_teachers', function (Blueprint $t): void {
            $t->boolean('joins_location_talks')->default(false);
        });
        $this->types(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('email_dispatches')->whereIn('message_type', self::TYPES)->exists()) {
            throw new RuntimeException('Versandprotokoll enthält Mails zum Standortgespräch; zuerst löschen oder die Einschulung entfernen.');
        }
        $this->types(self::AFTER, self::BEFORE);
        Schema::table('second_talk_teachers', fn (Blueprint $t) => $t->dropColumn('joins_location_talks'));
        Schema::table('transition_forms', fn (Blueprint $t) => $t->dropColumn(['talk_notice_at', 'talk_notice_for']));
        Schema::table('parent_accesses', fn (Blueprint $t) => $t->dropColumn(['talk_mail_at', 'talk_mail_for']));
    }

    private function types(string $from, string $to): void
    {
        if (DB::getDriverName() === 'sqlite') {
            SqliteSchemaEdit::edit('email_dispatches', fn (string $sql): string => SqliteSchemaEdit::replaceOnce($sql, $from, $to));

            return;
        }
        DB::statement(sprintf('alter table "email_dispatches" drop constraint "%s"', self::NAME));
        DB::statement(sprintf('alter table "email_dispatches" add constraint "%s" check (%s)', self::NAME, $to));
    }
};
