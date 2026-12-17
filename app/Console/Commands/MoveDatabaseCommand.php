<?php

namespace App\Console\Commands;

use App\Exceptions\MoveDatabaseAborted;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Throwable;

/**
 * Umzug einer Instanz von SQLite nach PostgreSQL (#368, DEPLOY.md «Umzug von SQLite»): kopiert alle Tabellen aus einer
 * SQLite-Datei in die laufende PostgreSQL-Datenbank. Voraussetzung: Das Ziel ist migriert und steht auf demselben
 * Stand der Migrationen wie die Quelle.
 *
 * Die Quelle wird nur gelesen. Im Ziel läuft alles in einer Transaktion: Tabellen leeren, Zeilen einfügen, Zähler der
 * Folgen setzen, Anzahlen vergleichen; scheitert etwas, bleibt das Ziel unverändert. Fremdschlüssel werden für die
 * Dauer des Laufs nicht geprüft (`session_replication_role`); die Daten stammen aus einer Datenbank, die sie bereits
 * einhielt. Das braucht einen Superuser (Dienst `db` von compose.postgres.yaml) oder für eine eigene Rolle das Recht
 * `SET ON PARAMETER session_replication_role` (#379). Schon die Prüfung, also auch der Probelauf, meldet ein fehlendes
 * Recht, bevor etwas geschrieben wird.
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
            $this->checkPrivilege($target);
        } catch (MoveDatabaseAborted $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            // nie die Meldung der Datenbank (Auflage 1259)
            $this->error('Prüfung abgebrochen ('.class_basename($e).').');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('probelauf');
        if (! $dry && ! $this->option('ersetzen') && Schema::hasTable('users') && $target->table('users')->exists()) {
            $this->error('Im Ziel bestehen bereits Konten. Mit --ersetzen werden alle Daten im Ziel überschrieben.');

            return self::FAILURE;
        }

        if (! $dry && $this->option('ersetzen')) {
            $this->warn('--ersetzen leert im Ziel alle Tabellen, auch Sicherheitsprotokoll und Löschregister, und ersetzt sie durch die Quelle. Vorher einen Abzug des Ziels ziehen (DEPLOY.md, Auflage 1260).');
            if (! $this->confirm('Abzug des Ziels vorhanden, Ziel jetzt ersetzen?', false)) {
                $this->error('Nicht bestätigt, nichts geschrieben.');

                return self::FAILURE;
            }
        }

        $counts = [];
        foreach (array_keys($tables) as $table) {
            $counts[$table] = (int) $source->table($table)->count();
        }
        if (! $dry) {
            try {
                $target->transaction(fn () => $this->copy($source, $target, $tables, $counts));
            } catch (Throwable $e) {
                // nie die Meldung der Datenbank: sie kann Werte enthalten (Auflagen 916, 1259)
                $this->error('Umzug abgebrochen, das Ziel ist unverändert ('.($e instanceof MoveDatabaseAborted ? $e->getMessage() : class_basename($e)).').');

                return self::FAILURE;
            }
            // nur Anzahlen, keine Inhalte
            SecurityLog::record('database.moved', null, ['tables' => count($counts), 'rows' => array_sum($counts)]);
        }

        $this->table(['Tabelle', 'Zeilen'], array_map(fn (string $t): array => [$t, $counts[$t]], array_keys($counts)));
        $total = array_sum($counts);
        $this->info($dry
            ? "Probelauf: {$total} Zeilen in ".count($counts).' Tabellen würden kopiert. Nichts geschrieben.'
            : "{$total} Zeilen in ".count($counts).' Tabellen kopiert. Jetzt Löschfristen anwenden (registry:loeschfristen), neu anmelden und die SQLite-Datei nach dem Abgleich löschen (DEPLOY.md).');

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
            throw new MoveDatabaseAborted('Quelle und Ziel stehen nicht auf demselben Stand der Migrationen. Beide Instanzen zuerst auf dieselbe Version bringen.');
        }

        $plan = [];
        foreach ($source->getSchemaBuilder()->getTables() as $table) {
            $name = (string) $table['name'];
            if (in_array($name, self::SKIP, true) || str_starts_with($name, 'sqlite_')) {
                continue;
            }
            if (! $target->getSchemaBuilder()->hasTable($name)) {
                throw new MoveDatabaseAborted("Tabelle «{$name}» fehlt im Ziel.");
            }
            $targetColumns = [];
            foreach ($target->getSchemaBuilder()->getColumns($name) as $column) {
                $targetColumns[(string) $column['name']] = $column;
            }
            $columns = array_map(fn (array $c): string => (string) $c['name'], $source->getSchemaBuilder()->getColumns($name));
            $missing = array_values(array_diff($columns, array_keys($targetColumns)));
            if ($missing !== []) {
                throw new MoveDatabaseAborted("Tabelle «{$name}»: Spalten fehlen im Ziel (".implode(', ', $missing).').');
            }
            $plan[$name] = [
                'columns' => $columns,
                'booleans' => array_values(array_filter($columns, fn (string $c): bool => strtolower((string) $targetColumns[$c]['type_name']) === 'bool')),
                'serials' => array_values(array_filter($columns, fn (string $c): bool => (bool) $targetColumns[$c]['auto_increment'])),
            ];
        }
        ksort($plan);

        return $plan;
    }

    /**
     * Darf der Benutzer der Datenbank `session_replication_role` setzen? Geprüft vor jedem Schreiben, auch im Probelauf
     * (#379). Superuser dürfen es immer; eine eigene Rolle braucht ab PostgreSQL 15 das Recht `SET ON PARAMETER`.
     */
    private function checkPrivilege(Connection $target): void
    {
        $row = $target->selectOne(
            "SELECT r.rolsuper OR has_parameter_privilege(current_user, 'session_replication_role', 'SET') AS darf, current_user AS rolle FROM pg_roles r WHERE r.rolname = current_user",
        );
        if ($row === null || ! (bool) $row->darf) {
            $role = $row === null ? '<rolle>' : (string) $row->rolle;

            throw new MoveDatabaseAborted("Der Benutzer der Datenbank darf die Prüfung der Fremdschlüssel nicht aussetzen (Recht session_replication_role fehlt). Als postgres befristet geben: GRANT SET ON PARAMETER session_replication_role TO {$role}; nach dem Umzug wieder entziehen (DEPLOY.md, «Umzug von SQLite»).");
        }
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
            throw new MoveDatabaseAborted('Der Benutzer der Datenbank darf die Prüfung der Fremdschlüssel nicht aussetzen (Superuser nötig)');
        }
        // flüchtige Tabellen des Ziels (Sitzungen, Zwischenspeicher) mitleeren: sie passen nicht mehr zu den Daten
        $volatile = array_values(array_filter(array_diff(self::SKIP, ['migrations']), fn (string $t): bool => $target->getSchemaBuilder()->hasTable($t)));
        $target->statement('TRUNCATE TABLE '.implode(', ', array_map(fn (string $t): string => $grammar->wrapTable($t), [...array_keys($tables), ...$volatile])).' RESTART IDENTITY CASCADE');

        foreach ($tables as $table => $spec) {
            try {
                $this->copyTable($source, $target, $table, $spec, $counts[$table]);
            } catch (MoveDatabaseAborted $e) {
                throw $e;
            } catch (Throwable $e) {
                // Tabelle und Fehlercode genügen für die Suche; die Meldung selbst kann Werte enthalten
                $code = $e instanceof QueryException ? ', SQLSTATE '.preg_replace('/[^0-9A-Za-z]/', '', (string) $e->getCode()) : '';

                throw new MoveDatabaseAborted("Tabelle «{$table}»: ".class_basename($e).$code);
            }
        }
    }

    /** @param  array{columns: list<string>, booleans: list<string>, serials: list<string>}  $spec */
    private function copyTable(Connection $source, Connection $target, string $table, array $spec, int $expected): void
    {
        $grammar = $target->getQueryGrammar();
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
        if ((int) $target->table($table)->count() !== $expected) {
            throw new MoveDatabaseAborted("Anzahl in «{$table}» stimmt nicht");
        }
    }
}
