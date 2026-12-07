<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Zeitzone Europe/Zurich (#89): Bis hier lief die App in UTC, Eloquent schrieb Zeitstempel als UTC-Ortszeit ohne
| Zone. Ab config/app.php «Europe/Zurich» liest Eloquent dieselben Werte als Schweizer Zeit; ohne Umstellung wären sie
| um 1 bzw. 2 Stunden verschoben. Die Migration rechnet alle Zeitstempel-Spalten der App-Tabellen von UTC in
| Europe/Zurich um (Sommerzeit je Wert). Datumsspalten (date) bleiben, ebenso die Tabellen aus eduksx/core, die
| ausdrücklich UTC schreiben (Sicherheitsprotokoll, Historie, empfangene Ereignisse), und Laravel-Tabellen mit
| Unix-Zeit (sessions, cache, jobs).
|
| Erkennung siehe isTimestamp(); umgerechnet werden nur Werte der Form «JJJJ-MM-TT hh:mm:ss».
| Ohne Primärschlüssel-Annahme: je Spalte jeden verschiedenen Wert einzeln, absteigend (die Umrechnung verschiebt
| nach vorn, ein schon umgerechneter Wert trifft so nie einen noch offenen). down() umgekehrt, aufsteigend.
*/
return new class extends Migration
{
    private const SKIP = [
        'migrations', 'data_changes', 'security_events', 'received_events',
        'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches',
    ];

    public function up(): void
    {
        $this->convert('UTC', 'Europe/Zurich', 'desc');
    }

    public function down(): void
    {
        $this->convert('Europe/Zurich', 'UTC', 'asc');
    }

    /**
     * Zeitstempel-Spalte: PostgreSQL meldet den Typ; SQLite-Tabellen aus StrictSchema sind STRICT und führen Zeitstempel
     * als «text». Dort zählen die Namen: Laravel-Zeitstempel enden in diesem Projekt auf «_at», dazu delete_after und
     * protected_until.
     */
    private function isTimestamp(string $column, string $type): bool
    {
        if (in_array($type, ['datetime', 'timestamp', 'timestamp without time zone'], true)) {
            return true;
        }

        return $type === 'text' && (str_ends_with($column, '_at') || in_array($column, ['delete_after', 'protected_until'], true));
    }

    /** @param  'asc'|'desc'  $order */
    private function convert(string $from, string $to, string $order): void
    {
        foreach (Schema::getTables() as $table) {
            $name = (string) $table['name'];
            if (in_array($name, self::SKIP, true) || str_starts_with($name, 'sqlite_')) {
                continue;
            }
            foreach (Schema::getColumns($name) as $column) {
                $col = (string) $column['name'];
                if (! $this->isTimestamp($col, strtolower((string) $column['type_name']))) {
                    continue;
                }
                $values = DB::table($name)->whereNotNull($col)->distinct()->orderBy($col, $order)->pluck($col);
                foreach ($values as $value) {
                    // nur Werte «JJJJ-MM-TT hh:mm:ss» (keine Datumswerte, keine verschlüsselten Inhalte)
                    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $value) !== 1) {
                        continue;
                    }
                    $converted = Carbon::parse((string) $value, $from)->setTimezone($to)->format('Y-m-d H:i:s');
                    if ($converted !== (string) $value) {
                        DB::table($name)->where($col, $value)->update([$col => $converted]);
                    }
                }
            }
        }
    }
};
