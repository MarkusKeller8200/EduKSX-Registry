<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Zusatzrolle «Auskunft» über den Vier-Augen-Antrag (#261 Teil A, Auflagen 925–929): role_requests.requested_role
| erlaubt neu auch `subject_access`. Kein neues Verfahren und keine neue Spalte: previous_role hält die Hauptrolle, die
| beim Bestätigen unverändert bleibt; gesetzt wird nur users.subject_access_at. Erweitert nur die erlaubten Werte des
| CHECKs role_requests_role_check; keine Personendaten.
|
| PostgreSQL: CHECK löschen und neu anlegen. SQLite (Tests, lokal): Ausdruck im gespeicherten Schema ersetzen
| (writable_schema) und Schemaversion erhöhen, wie 2026_12_06_000200_add_secretariat_role. Findet die Migration den
| Ausdruck nicht, bricht sie ab. down() bricht ab, solange Anträge auf die Zusatzrolle bestehen.
*/
return new class extends Migration
{
    private const TABLE = 'role_requests';

    private const NAME = 'role_requests_role_check';

    private const BEFORE = '"requested_role" in (\'admin\', \'school_head\', \'secretariat\', \'special_needs\')';

    private const AFTER = '"requested_role" in (\'admin\', \'school_head\', \'secretariat\', \'special_needs\', \'subject_access\')';

    public function up(): void
    {
        $this->apply(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        if (DB::table(self::TABLE)->where('requested_role', 'subject_access')->exists()) {
            throw new RuntimeException('Anträge auf die Zusatzrolle «Auskunft» bestehen noch; zuerst löschen bzw. verfallen lassen.');
        }
        $this->apply(self::AFTER, self::BEFORE);
    }

    private function apply(string $from, string $to): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(sprintf('alter table "%s" drop constraint "%s"', self::TABLE, self::NAME));
            DB::statement(sprintf('alter table "%s" add constraint "%s" check (%s)', self::TABLE, self::NAME, $to));

            return;
        }
        $version = (int) DB::selectOne('pragma schema_version')->schema_version;
        DB::statement('pragma writable_schema = on');
        try {
            $changed = DB::update(
                'update sqlite_master set sql = replace(sql, ?, ?) where tbl_name = ? and instr(sql, ?) > 0',
                [$from, $to, self::TABLE, $from],
            );
            if ($changed === 0) {
                throw new RuntimeException('CHECK '.self::NAME.' nicht gefunden.');
            }
            DB::statement('pragma schema_version = '.($version + 1));
        } finally {
            DB::statement('pragma writable_schema = off');
        }
        if (DB::selectOne('pragma integrity_check')->integrity_check !== 'ok') {
            throw new RuntimeException('Schema nach dem Ändern des Rollen-CHECKs nicht in Ordnung.');
        }
    }
};
