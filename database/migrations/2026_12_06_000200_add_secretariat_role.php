<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Rolle «Sekretariat / Fachabteilung Lernende» (secretariat, #27): Entscheid 2026-12-06 zu K3 – die AHV-Nummer liest
| vorerst nur das Sekretariat, nicht mehr die Schulleitung. Die Rolle ist sensibel (Vier-Augen-Antrag mit
| Auftragsreferenz wie school_head und special_needs). Erweitert nur die erlaubten Werte der Rollen-CHECKs in users und
| role_requests; keine neuen Spalten, keine Personendaten.
|
| PostgreSQL: CHECK löschen und neu anlegen. SQLite (Tests, lokal): CHECKs lassen sich nicht ändern, daher wird der
| Ausdruck im gespeicherten Schema ersetzt (writable_schema) und die Schemaversion erhöht. Findet die Migration einen
| Ausdruck nicht, bricht sie ab, statt still eine Rolle ohne CHECK zu hinterlassen.
*/
return new class extends Migration
{
    /** @var array<string, array{table: string, before: string, after: string}> */
    private const CHECKS = [
        'users_role_check' => [
            'table' => 'users',
            'before' => '"role" in (\'admin\', \'editor\', \'reader\', \'school_head\', \'special_needs\')',
            'after' => '"role" in (\'admin\', \'editor\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\')',
        ],
        'role_requests_role_check' => [
            'table' => 'role_requests',
            'before' => '"requested_role" in (\'admin\', \'school_head\', \'special_needs\')',
            'after' => '"requested_role" in (\'admin\', \'school_head\', \'secretariat\', \'special_needs\')',
        ],
        'role_requests_previous_role_check' => [
            'table' => 'role_requests',
            'before' => '"previous_role" in (\'admin\', \'editor\', \'reader\', \'school_head\', \'special_needs\')',
            'after' => '"previous_role" in (\'admin\', \'editor\', \'reader\', \'school_head\', \'secretariat\', \'special_needs\')',
        ],
    ];

    public function up(): void
    {
        $this->apply('before', 'after');
    }

    public function down(): void
    {
        if (DB::table('users')->where('role', 'secretariat')->exists()
            || DB::table('role_requests')->where('requested_role', 'secretariat')->orWhere('previous_role', 'secretariat')->exists()) {
            throw new RuntimeException('Konten oder Anträge mit der Rolle secretariat bestehen noch; zuerst umstellen.');
        }
        $this->apply('after', 'before');
    }

    private function apply(string $from, string $to): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->applySqlite($from, $to);

            return;
        }
        foreach (self::CHECKS as $name => $check) {
            DB::statement(sprintf('alter table "%s" drop constraint "%s"', $check['table'], $name));
            DB::statement(sprintf('alter table "%s" add constraint "%s" check (%s)', $check['table'], $name, $check[$to]));
        }
    }

    private function applySqlite(string $from, string $to): void
    {
        $version = (int) DB::selectOne('pragma schema_version')->schema_version;
        DB::statement('pragma writable_schema = on');
        try {
            foreach (self::CHECKS as $name => $check) {
                $changed = DB::update(
                    'update sqlite_master set sql = replace(sql, ?, ?) where tbl_name = ? and instr(sql, ?) > 0',
                    [$check[$from], $check[$to], $check['table'], $check[$from]],
                );
                if ($changed === 0) {
                    throw new RuntimeException('CHECK '.$name.' nicht gefunden.');
                }
            }
            DB::statement('pragma schema_version = '.($version + 1));
        } finally {
            DB::statement('pragma writable_schema = off');
        }
        if (DB::selectOne('pragma integrity_check')->integrity_check !== 'ok') {
            throw new RuntimeException('Schema nach dem Ändern der Rollen-CHECKs nicht in Ordnung.');
        }
    }
};
