<?php

namespace App\Console\Commands;

use EduKSX\Core\Security\SecurityLog;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Umzug einer Instanz von SQLite nach PostgreSQL (#368, DEPLOY.md «Umzug von SQLite»): kopiert alle Tabellen aus einer
 * SQLite-Datei in die laufende PostgreSQL-Datenbank. Voraussetzung: Das Ziel ist migriert und steht auf demselben
 * Stand der Migrationen wie die Quelle.
 *
 * Die Quelle wird nur gelesen. Im Ziel läuft alles in einer Transaktion: Tabellen leeren, Zeilen einfügen, Zähler der
 * Folgen setzen, Anzahlen vergleichen; scheitert etwas, bleibt das Ziel unverändert. Fremdschlüssel werden für die
 * Dauer des Laufs nicht geprüft (`session_replication_role`, braucht den Besitzer der Datenbank als Superuser, wie im
 * Dienst `db` von compose.postgres.yaml); die Daten stammen aus einer Datenbank, die sie bereits einhielt.
 * Verschlüsselte Werte werden unverändert kopiert, die Schlüssel bleiben dieselben. Ausgegeben und protokolliert
 * werden nur Tabellennamen und Anzahlen, nie Inhalte.
 */
class MoveDatabaseCommand extends Command
{
    /** Nicht kopiert: Stand der Migrationen (muss übereinstimmen) und flüchtige Daten (Sitzungen, Zwischenspeicher) */
    public const SKIP = ['migrations', 'sessions', 'cache', 'cache_locks'];

    private const SOURCE = 'umzug_quelle';

    /** Zeilen je Einfügen; klein, weil Scans und signierte PDF mehrere Megabyte gross sind */
    private const BATCH = 25;

    protected $signature = 'registry:datenbank-umziehen
        {quelle : Pfad zur SQLite-Datei der bisherigen Instanz}
        {--probelauf : nur prüfen und zählen, nichts schreiben}
        {--ersetzen : Daten im Ziel überschreiben, auch wenn dort schon Konten bestehen}';

    protected $description = 'Daten einer Instanz von SQLite nach PostgreSQL kopieren (nach dem Einschalten von PostgreSQL)';

    public function handle(): int
    {
        $target = DB::connection();
        if ($target->getDriverName() !== 'pgsql') {
            $this->error('Das Ziel ist nicht PostgreSQL (DB_CONNECTION). Zuerst PostgreSQL einschalten (DEPLOY.md).');

            return self::FAILURE;
        }
        $path = (string) $this->argument('quelle');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('Die SQLite-Datei wurde nicht gefunden oder ist nicht lesbar.');

            return self::FAILURE;
        }
        $source = $this->source($path);

        try {
            $tables = $this->plan($source, $target);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dry = (bool) $this->option('probelauf');
        if (! $dry && ! $this->option('ersetzen') && Schema::hasTable('users') && $target->table('users')->exists()) {
            $this->error('Im Ziel bestehen bereits Konten. Mit --ersetzen werden alle Daten im Ziel überschrieben.');

            return self::FAILURE;
        }

        $counts = [];
        foreach (array_keys($tables) as $table) {
            $counts[$table] = (int) $source->table($table)->count();
        }
        if (! $dry) {
            try {
                $target->transaction(fn () => $this->copy($source, $target, $tables, $counts));
            } catch (Throwable $e) {
                // nie die Meldung der Datenbank: sie kann Werte enthalten (wie Auflage 916)
                $this->error('Umzug abgebrochen, das Ziel ist unverändert ('.class_basename($e).($e instanceof RuntimeException ? ': '.$e->getMessage() : '').').');

                return self::FAILURE;
            }
            // nur Anzahlen, keine Inhalte
            SecurityLog::record('database.moved', null, ['tables' => count($counts), 'rows' => array_sum($counts)]);
        }

        $this->table(['Tabelle', 'Zeilen'], array_map(fn (string $t): array => [$t, $counts[$t]], array_keys($counts)));
        $total = array_sum($counts);
        $this->info($dry
            ? "Probelauf: {$total} Zeilen in ".count($counts).' Tabellen würden kopiert. Nichts geschrieben.'
            : "{$total} Zeilen in ".count($counts).' Tabellen kopiert. Danach neu anmelden; die SQLite-Datei nach dem Abgleich löschen (DEPLOY.md).');

        return self::SUCCESS;
    }

    private function source(string $path): Connection
    {
        config(['database.connections.'.self::SOURCE => [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => false,
            // nur lesen: der Befehl ändert die Quelle nie
            'options' => [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY],
        ]]);
        DB::purge(self::SOURCE);

        return DB::connection(self::SOURCE);
    }

    /**
     * Prüft Stand und Aufbau und liefert je Tabelle die Spalten der Quelle und die Wahrheitswert-Spalten des Ziels.
     *
     * @return array<string, array{columns: list<string>, booleans: list<string>, serials: list<string>}>
     */
    private function plan(Connection $source, Connection $target): array
    {
        $names = fn (Connection $c): array => $c->table('migrations')->orderBy('migration')->pluck('migration')->all();
        if (! $source->getSchemaBuilder()->hasTable('migrations') || $names($source) !== $names($target)) {
            throw new RuntimeException('Quelle und Ziel stehen nicht auf demselben Stand der Migrationen. Beide Instanzen zuerst auf dieselbe Version bringen.');
        }

        $plan = [];
        foreach ($source->getSchemaBuilder()->getTables() as $table) {
            $name = (string) $table['name'];
            if (in_array($name, self::SKIP, true) || str_starts_with($name, 'sqlite_')) {
                continue;
            }
            if (! $target->getSchemaBuilder()->hasTable($name)) {
                throw new RuntimeException("Tabelle «{$name}» fehlt im Ziel.");
            }
            $targetColumns = [];
            foreach ($target->getSchemaBuilder()->getColumns($name) as $column) {
                $targetColumns[(string) $column['name']] = $column;
            }
            $columns = array_map(fn (array $c): string => (string) $c['name'], $source->getSchemaBuilder()->getColumns($name));
            $missing = array_values(array_diff($columns, array_keys($targetColumns)));
            if ($missing !== []) {
                throw new RuntimeException("Tabelle «{$name}»: Spalten fehlen im Ziel (".implode(', ', $missing).').');
            }
            $plan[$name] = [
                'columns' => $columns,
                'booleans' => array_values(array_filter($columns, fn (string $c): bool => strtolower((string) $targetColumns[$c]['type_name']) === 'bool')),
                'serials' => array_values(array_filter($columns, fn (string $c): bool => ($targetColumns[$c]['auto_increment'] ?? false) === true)),
            ];
        }
        ksort($plan);

        return $plan;
    }

    /**
     * @param  array<string, array{columns: list<string>, booleans: list<string>, serials: list<string>}>  $tables
     * @param  array<string, int>  $counts
     */
    private function copy(Connection $source, Connection $target, array $tables, array $counts): void
    {
        $grammar = $target->getQueryGrammar();
        try {
            $target->statement("SET LOCAL session_replication_role = 'replica'");
        } catch (Throwable) {
            throw new RuntimeException('Der Benutzer der Datenbank darf die Prüfung der Fremdschlüssel nicht aussetzen (Superuser nötig)');
        }
        $target->statement('TRUNCATE TABLE '.implode(', ', array_map(fn (string $t): string => $grammar->wrapTable($t), array_keys($tables))).' RESTART IDENTITY CASCADE');

        foreach ($tables as $table => $spec) {
            $batch = [];
            foreach ($source->table($table)->cursor() as $row) {
                $values = (array) $row;
                foreach ($spec['booleans'] as $column) {
                    if ($values[$column] !== null) {
                        $values[$column] = ((int) $values[$column]) === 1 ? 'true' : 'false';
                    }
                }
                $batch[] = $values;
                if (count($batch) >= self::BATCH) {
                    $target->table($table)->insert($batch);
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $target->table($table)->insert($batch);
            }
            foreach ($spec['serials'] as $column) {
                $wrapped = $grammar->wrap($column);
                $target->statement(
                    'SELECT setval(pg_get_serial_sequence(?, ?), COALESCE(MAX('.$wrapped.'), 1), MAX('.$wrapped.') IS NOT NULL) FROM '.$grammar->wrapTable($table),
                    [$table, $column],
                );
            }
            if ((int) $target->table($table)->count() !== $counts[$table]) {
                throw new RuntimeException("Anzahl in «{$table}» stimmt nicht");
            }
        }
    }
}
