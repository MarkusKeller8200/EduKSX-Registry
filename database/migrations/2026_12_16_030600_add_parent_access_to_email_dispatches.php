<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Versandprotokoll des Elternzugangs (#224–#227, Paket E, Auflage 740): erweitert nur die erlaubten Werte von
| email_dispatches.message_type um «parent_email_confirm» (Bestätigung der Adresse, E1a), «parent_access_link»
| (Zugangslink, E1b), «parent_invitation» (Einladung zum Gespräch, E3) und «parent_booking» (Bestätigung einer Buchung,
| E4). Keine neuen Spalten; der Eintrag hält nur die gekürzte Adresse (z. B. «e…@eltern.example»), Zeit, Art, Status
| und Versandweg fest, ohne Bezug zum Kind, ohne Link und ohne Code.
|
| Läuft nach 2026_12_16_020200 (sucht deren CHECK als festen Ausdruck). Muster 2026_12_14_060100: PostgreSQL CHECK löschen und neu anlegen; SQLite Ausdruck im gespeicherten Schema ersetzen
| (writable_schema) und Schemaversion erhöhen. Findet die Migration den Ausdruck nicht, bricht sie ab. down() bricht
| ab, solange Einträge dieser Arten bestehen.
*/
return new class extends Migration
{
    private const NAME = 'email_dispatches_type_check';

    private const TYPES = ['parent_email_confirm', 'parent_access_link', 'parent_invitation', 'parent_booking'];

    /** Stand nach 2026_12_16_020200 (Anfrage und Einladung Zweitgespräch, #229/#230) */
    private const BEFORE = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\')';

    private const AFTER = '"message_type" in (\'access_link\', \'one_time_code\', \'reminder\', \'delivery_invitation\', \'delivery_reminder\', \'delivery_received\', \'second_talk_notice\', \'hearing_invitation\', \'decision_pdf_parents\', \'second_talk_request\', \'second_talk_invite\', \'parent_email_confirm\', \'parent_access_link\', \'parent_invitation\', \'parent_booking\')';

    public function up(): void
    {
        $this->apply(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table('email_dispatches')->whereIn('message_type', self::TYPES)->exists()) {
            throw new RuntimeException('Versandprotokoll enthält Mails des Elternzugangs; zuerst löschen oder die Einschulung entfernen.');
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
