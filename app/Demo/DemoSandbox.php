<?php

namespace App\Demo;

use App\Testing\TestMode;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Spielwiese je Besuch (#240, KONZEPT-ADMIN AD26): Jeder Besuch der Demo arbeitet in einer eigenen SQLite-Datei, einer
 * Kopie der nächtlich erzeugten Vorlage (`storage/demo/vorlage.sqlite`, Zufallsdaten aus DemoData). Nur dieser Besuch
 * sieht seine Eingaben und sein Demo-Postfach.
 *
 * Auflage 820: Die Kennung (128 Bit, zufällig) steht nur in der Sitzung, nie in einer Adresse, einem Protokoll oder einer
 * Mail. Datei und Postfach heissen nach dem SHA-256 der Kennung, damit auch ein Pfad in einer Fehlermeldung die
 * Kennung nicht verrät. Kennung und Schlüssel werden vor jedem Dateizugriff streng geprüft.
 *
 * Auch der Cache gehört zur Spielwiese (Escola- und Deepsign-Simulation, Sperren, Sitzungen bei Escola): Während eine
 * Spielwiese aktiv ist, zeigt der Standard-Cache auf einen Datei-Cache in ihrem Ordner (eigener Pfad und Präfix). Die
 * Drosseln laufen über den Cache der Instanz (`cache.limiter`, DemoMode::applyConfig) und gelten über alle Spielwiesen.
 *
 * Sperre (Datei `.sperre` in der Ablage): Anfragen einer Spielwiese halten sie geteilt, Einstieg (Obergrenze), Löschen
 * nach Inaktivität und Zurücksetzen exklusiv. Während des Zurücksetzens (Marke `.zuruecksetzen`) gibt es keinen neuen
 * Einstieg und keine neue Anfrage auf einer Spielwiese; laufende Anfragen werden noch fertig.
 */
final class DemoSandbox
{
    /** Sitzung: Kennung der Spielwiese dieses Besuchs. */
    public const SESSION_KEY = 'demo.sandbox';

    /** Name der Datenbankverbindung der aktiven Spielwiese (Kopie der Verbindung «sqlite»). */
    public const CONNECTION = 'demo_sandbox';

    /** Verbindung zum Aufbau der Vorlage. */
    private const BUILD_CONNECTION = 'demo_build';

    private const ID_PATTERN = '/^[0-9a-f]{32}$/D';

    private const KEY_PATTERN = '/^[0-9a-f]{64}$/D';

    private static ?string $current = null;

    private static ?string $previousDefault = null;

    /** Name des Cache-Speichers der aktiven Spielwiese. */
    private const CACHE_STORE = 'demo_sandbox';

    private static ?string $previousCache = null;

    /** Wartezeit auf die exklusive Sperre beim Einstieg (Sekunden). */
    public const ENTER_WAIT_SECONDS = 2.0;

    /** Wartezeit auf die exklusive Sperre beim Zurücksetzen und Aufräumen (Sekunden). */
    public const RESET_WAIT_SECONDS = 120.0;

    /** Marke des Zurücksetzens gilt höchstens so lange (Sekunden), falls ein Lauf abbricht. */
    private const RESET_FLAG_SECONDS = 600;

    /** @var resource|null */
    private static $lock = null;

    private static ?string $lockPath = null;

    private static int $lockMode = LOCK_UN;

    /** Ablage der Demo: Vorlage und Spielwiesen (nie in Sicherungen, Auflage 826). */
    public static function root(): string
    {
        $root = trim((string) config('registry.demo.storage', ''));

        return rtrim($root !== '' ? $root : storage_path('demo'), '/');
    }

    public static function templatePath(): string
    {
        return self::root().'/vorlage.sqlite';
    }

    public static function sandboxDirectory(): string
    {
        return self::root().'/sandboxes';
    }

    public static function validId(mixed $id): bool
    {
        return is_string($id) && preg_match(self::ID_PATTERN, $id) === 1;
    }

    /** Dateischlüssel der Spielwiese: SHA-256 der Kennung (die Kennung selbst steht nie in einem Pfad). */
    public static function key(string $id): string
    {
        if (! self::validId($id)) {
            throw new \InvalidArgumentException('Ungültige Kennung der Spielwiese.');
        }

        return hash('sha256', $id);
    }

    public static function databasePath(string $id): string
    {
        return self::pathForKey(self::key($id)).'.sqlite';
    }

    public static function mailDirectory(string $id): string
    {
        return self::pathForKey(self::key($id)).'/mail';
    }

    public static function exists(mixed $id): bool
    {
        return self::validId($id) && is_file(self::databasePath((string) $id));
    }

    /** Kennung der Spielwiese dieser Sitzung, wenn es sie noch gibt. */
    public static function fromSession(Request $request): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }
        $id = $request->session()->get(self::SESSION_KEY);

        return self::exists($id) ? (string) $id : null;
    }

    /** Aktive Spielwiese dieser Anfrage (gesetzt von UseDemoSandbox bzw. beim Einstieg). */
    public static function current(): ?string
    {
        return self::$current;
    }

    public static function count(): int
    {
        return count(glob(self::sandboxDirectory().'/*.sqlite') ?: []);
    }

    public static function templateReady(): bool
    {
        return is_file(self::templatePath()) && (int) filesize(self::templatePath()) > 0;
    }

    /**
     * Passt die Vorlage zum Datenbankstand dieser Version (genau die gleichen Migrationen)? Nach einem Update mit neuen
     * Migrationen nicht mehr: Die Vorlage und alle daraus kopierten Spielwiesen führen dann zu Fehlern.
     */
    public static function templateCurrent(): bool
    {
        if (! self::templateReady()) {
            return false;
        }
        $migrator = app('migrator');
        $expected = array_keys($migrator->getMigrationFiles([...$migrator->paths(), database_path('migrations')]));
        try {
            $pdo = new \PDO('sqlite:'.self::templatePath(), null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $statement = $pdo->query('select migration from migrations');
            $applied = $statement === false ? [] : $statement->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            return false;
        }
        sort($expected);
        sort($applied);

        return $expected === $applied;
    }

    /**
     * Neue Spielwiese aus der Vorlage: unter der Einstiegs-Sperre (Obergrenze ohne Wettlauf), Kopie zuerst unter einem
     * Zwischennamen, dann umbenannt (keine halbe Datei). Danach hält die Anfrage die Anfrage-Sperre geteilt, bis sie
     * endet (releaseShared). Gibt die Kennung zurück; null, wenn die Obergrenze erreicht ist oder die Vorlage fehlt.
     *
     * @throws DemoBusyException während des Zurücksetzens
     */
    public static function create(): ?string
    {
        if (self::resetting()) {
            throw new DemoBusyException;
        }

        // Zuerst die Anfrage-Sperre geteilt (wie jede Anfrage einer Spielwiese); hält das Zurücksetzen sie exklusiv,
        // wartet der Einstieg höchstens kurz. Geteilte Sperren anderer Besuche schliessen sich nicht aus.
        self::acquireSharedWithin(self::ENTER_WAIT_SECONDS);

        return self::entryExclusive(function (): ?string {
            if (! self::templateReady() || self::count() >= self::limit()) {
                return null;
            }
            File::ensureDirectoryExists(self::sandboxDirectory(), 0750);
            $id = bin2hex(random_bytes(16));
            $path = self::databasePath($id);
            $tmp = $path.'.neu';
            if (! @copy(self::templatePath(), $tmp) || ! @rename($tmp, $path)) {
                @unlink($tmp);

                return null;
            }
            File::ensureDirectoryExists(self::mailDirectory($id), 0750);

            return $id;
        }, self::ENTER_WAIT_SECONDS);
    }

    /** Anfrage-Sperre geteilt nehmen, höchstens $wait Sekunden warten, sonst DemoBusyException. */
    private static function acquireSharedWithin(float $wait): void
    {
        $handle = self::lockHandle();
        if (self::$lockMode !== LOCK_UN) {
            return;
        }
        $deadline = microtime(true) + $wait;
        while (! flock($handle, LOCK_SH | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                throw new DemoBusyException;
            }
            usleep(50_000);
        }
        self::$lockMode = LOCK_SH;
    }

    /** Höchstzahl gleichzeitiger Spielwiesen (Auflage 827). */
    public static function limit(): int
    {
        return max(1, (int) config('registry.demo.max_sandboxes', 300));
    }

    /** Spielwiese für diese Anfrage verwenden: Standardverbindung auf ihre Datei, Verbindung neu aufbauen. */
    public static function activate(string $id): void
    {
        $path = self::databasePath($id);
        if (! is_file($path)) {
            throw new \RuntimeException('Spielwiese nicht vorhanden.');
        }
        self::useConnection(self::CONNECTION, $path);
        self::useCache($id);
        self::$current = $id;
    }

    /** Zurück zur Standardverbindung der Instanz (nach der Anfrage). */
    public static function deactivate(): void
    {
        if (self::$previousDefault !== null) {
            DB::setDefaultConnection(self::$previousDefault);
            self::$previousDefault = null;
        }
        DB::purge(self::CONNECTION);
        if (self::$previousCache !== null) {
            config(['cache.default' => self::$previousCache]);
            self::$previousCache = null;
        }
        self::forgetCache();
        self::$current = null;
    }

    /** Letzte Nutzung festhalten (Datei-Zeit, für die Löschung nach Inaktivität); höchstens einmal je Minute. */
    public static function touch(string $id): void
    {
        $path = self::databasePath($id);
        $time = @filemtime($path);
        if ($time !== false && $time < time() - 60) {
            @touch($path);
        }
    }

    public static function delete(string $id): void
    {
        if (self::$current === $id) {
            self::deactivate();
        }
        self::deleteKey(self::key($id));
    }

    /** Spielwiesen ohne Nutzung seit $hours Stunden löschen (Auflage 826). Gibt die Zahl zurück. */
    public static function pruneInactive(int $hours): int
    {
        $limit = time() - max(1, $hours) * 3600;

        return self::entryExclusive(function () use ($limit): int {
            $deleted = 0;
            foreach (glob(self::sandboxDirectory().'/*.sqlite') ?: [] as $file) {
                $key = basename($file, '.sqlite');
                $time = @filemtime($file);
                if (preg_match(self::KEY_PATTERN, $key) === 1 && $time !== false && $time < $limit) {
                    self::deleteKey($key);
                    $deleted++;
                }
            }
            // Ordner ohne Datenbank (z. B. Cache einer Anfrage, die nach dem Löschen noch schrieb)
            foreach (glob(self::sandboxDirectory().'/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $key = basename($dir);
                $time = @filemtime($dir);
                if (preg_match(self::KEY_PATTERN, $key) === 1 && ! is_file($dir.'.sqlite') && $time !== false && $time < time() - 3600) {
                    File::deleteDirectory($dir);
                }
            }

            return $deleted;
        }, self::RESET_WAIT_SECONDS);
    }

    /**
     * Zurücksetzen (Mitternacht): neue Vorlage zuerst unter einem Zwischennamen bauen (die Demo läuft solange weiter),
     * dann unter der exklusiven Sperre alle Spielwiesen löschen, $cleanup ausführen (Sitzungen, Cache) und die neue
     * Vorlage atomar umbenennen. Schlägt der Bau fehl, werden die Spielwiesen trotzdem gelöscht (Auflage 826) und die
     * bisherige Vorlage bleibt, ausser sie passt nicht mehr zum Datenbankstand (dann meldet der Einstieg «wird
     * vorbereitet» statt eines Fehlers); der Fehler wird danach weitergegeben.
     *
     * @param  Closure(): void  $cleanup
     */
    public static function reset(Closure $cleanup, ?int $seed = null, int $children = DemoData::DEFAULT_CHILDREN): void
    {
        $tmp = null;
        $error = null;
        try {
            $tmp = self::buildTemplateFile($seed, $children);
        } catch (\Throwable $e) {
            $error = $e;
        }
        $flag = self::resetFlagPath();
        File::ensureDirectoryExists(self::root(), 0750);
        @touch($flag);
        try {
            self::exclusive(function () use ($tmp, $cleanup): void {
                self::deleteAll();
                $cleanup();
                if ($tmp !== null) {
                    self::installTemplate($tmp);
                } elseif (! self::templateCurrent()) {
                    @unlink(self::templatePath());
                }
            }, self::RESET_WAIT_SECONDS);
        } catch (\Throwable $e) {
            if ($tmp !== null) {
                @unlink($tmp);
            }

            throw $e;
        } finally {
            @unlink($flag);
        }
        if ($error !== null) {
            throw $error;
        }
    }

    /** Läuft gerade das Zurücksetzen? (Marke jünger als 10 Minuten) */
    public static function resetting(): bool
    {
        $time = @filemtime(self::resetFlagPath());

        return $time !== false && $time > time() - self::RESET_FLAG_SECONDS;
    }

    public static function resetFlagPath(): string
    {
        return self::root().'/.zuruecksetzen';
    }

    public static function lockPath(): string
    {
        return self::root().'/.sperre';
    }

    /**
     * Anfrage auf einer Spielwiese: Sperre geteilt halten, damit Zurücksetzen und Aufräumen die Spielwiese nicht mitten
     * in der Anfrage löschen. false während des Zurücksetzens (dann keine Spielwiese verwenden). Sonst wartet die
     * Anfrage kurz, falls gerade ein Einstieg oder das Aufräumen die Sperre exklusiv hält.
     */
    public static function acquireShared(): bool
    {
        if (self::resetting()) {
            return false;
        }
        $handle = self::lockHandle();
        if (self::$lockMode !== LOCK_UN) {
            return true;
        }
        if (! flock($handle, LOCK_SH)) {
            return false;
        }
        self::$lockMode = LOCK_SH;

        return true;
    }

    /** Sperre nach der Anfrage freigeben. */
    public static function releaseShared(): void
    {
        if (self::$lock !== null && self::$lockMode !== LOCK_UN) {
            flock(self::$lock, LOCK_UN);
        }
        self::$lockMode = LOCK_UN;
    }

    /** Alle Spielwiesen, Postfächer und Caches der Spielwiesen löschen (Mitternacht, unter der Sperre von reset). */
    public static function deleteAll(): void
    {
        self::deactivate();
        File::deleteDirectory(self::sandboxDirectory());
    }

    /**
     * Vorlage neu aufbauen und gleich ablegen (Entwicklung, Tests, erster Start); das Zurücksetzen nimmt reset().
     */
    public static function buildTemplate(?int $seed = null, int $children = DemoData::DEFAULT_CHILDREN): void
    {
        self::installTemplate(self::buildTemplateFile($seed, $children));
    }

    /**
     * Vorlage unter einem Zwischennamen bauen: leere SQLite-Datei, alle Migrationen, als Testinstanz markieren,
     * Zufallsdaten (DemoData) und Testpersonen. Gibt den Pfad der fertigen Datei zurück.
     */
    private static function buildTemplateFile(?int $seed, int $children): string
    {
        File::ensureDirectoryExists(self::root(), 0750);
        $tmp = self::root().'/vorlage-'.bin2hex(random_bytes(6)).'.sqlite';
        File::put($tmp, '');
        $previous = DB::getDefaultConnection();
        try {
            self::useConnection(self::BUILD_CONNECTION, $tmp, false);
            if (Artisan::call('migrate', ['--database' => self::BUILD_CONNECTION, '--force' => true]) !== 0) {
                throw new \RuntimeException('Migrationen der Demo-Vorlage fehlgeschlagen.');
            }
            TestMode::markInstance(true, true);
            DemoData::generate($seed, $children);
        } catch (\Throwable $e) {
            DB::purge(self::BUILD_CONNECTION);
            DB::setDefaultConnection($previous);
            @unlink($tmp);

            throw $e;
        }
        DB::purge(self::BUILD_CONNECTION);
        DB::setDefaultConnection($previous);

        return $tmp;
    }

    /** Fertige Vorlage atomar an ihren Platz (rename im selben Ordner). */
    private static function installTemplate(string $tmp): void
    {
        if (! @rename($tmp, self::templatePath())) {
            @unlink($tmp);

            throw new \RuntimeException('Demo-Vorlage liess sich nicht ablegen.');
        }
    }

    /**
     * Exklusiv unter der Anfrage-Sperre arbeiten (nur Zurücksetzen); wartet höchstens $wait Sekunden, bis laufende
     * Anfragen ihre geteilte Sperre freigeben, sonst DemoBusyException.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private static function exclusive(Closure $callback, float $wait): mixed
    {
        $handle = self::lockHandle();
        $deadline = microtime(true) + $wait;
        while (! flock($handle, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                self::$lockMode = LOCK_UN;

                throw new DemoBusyException;
            }
            usleep(50_000);
        }
        self::$lockMode = LOCK_EX;
        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            self::$lockMode = LOCK_UN;
        }
    }

    /**
     * Eigene Sperre für Einstieg und Aufräumen (Datei «.einstieg»): schützt Obergrenze und Löschen inaktiver
     * Spielwiesen vor Wettläufen, ohne mit den geteilten Sperren laufender Anfragen zu konkurrieren (sonst fände der
     * Einstieg bei Dauerlast kaum einen freien Moment). Nur das Zurücksetzen um Mitternacht nimmt die Anfrage-Sperre
     * exklusiv. Wartet höchstens $wait Sekunden, sonst DemoBusyException.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private static function entryExclusive(Closure $callback, float $wait): mixed
    {
        File::ensureDirectoryExists(self::root(), 0750);
        $handle = @fopen(self::root().'/.einstieg', 'c');
        if ($handle === false) {
            throw new \RuntimeException('Sperre der Demo nicht verfügbar.');
        }
        $deadline = microtime(true) + $wait;
        try {
            while (! flock($handle, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $deadline) {
                    throw new DemoBusyException;
                }
                usleep(50_000);
            }

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @return resource */
    private static function lockHandle()
    {
        $path = self::lockPath();
        if (self::$lock !== null && self::$lockPath === $path) {
            return self::$lock;
        }
        if (self::$lock !== null) {
            flock(self::$lock, LOCK_UN);
            fclose(self::$lock);
            self::$lock = null;
            self::$lockMode = LOCK_UN;
        }
        File::ensureDirectoryExists(self::root(), 0750);
        $handle = @fopen($path, 'c');
        if ($handle === false) {
            throw new \RuntimeException('Sperre der Demo nicht verfügbar.');
        }
        self::$lock = $handle;
        self::$lockPath = $path;

        return $handle;
    }

    /**
     * Standard-Cache auf den Datei-Cache der Spielwiese (eigener Ordner und Präfix). Die Drosseln behalten ihren
     * Speicher (`cache.limiter`) und gelten weiter über alle Spielwiesen.
     */
    private static function useCache(string $id): void
    {
        $key = self::key($id);
        $path = self::pathForKey($key).'/cache';
        config(['cache.stores.'.self::CACHE_STORE => [
            'driver' => 'file',
            'path' => $path,
            'lock_path' => $path,
            'prefix' => 'spielwiese_'.substr($key, 0, 24).'_',
        ]]);
        if (self::$previousCache === null) {
            $default = (string) config('cache.default');
            self::$previousCache = $default !== self::CACHE_STORE ? $default : null;
        }
        self::forgetCache();
        config(['cache.default' => self::CACHE_STORE]);
    }

    private static function forgetCache(): void
    {
        if (app()->resolved('cache')) {
            Cache::forgetDriver(self::CACHE_STORE);
        }
        app()->forgetInstance('cache.store');
    }

    private static function useConnection(string $name, string $path, bool $remember = true): void
    {
        $base = config('database.connections.sqlite');
        config(['database.connections.'.$name => [
            ...(is_array($base) ? $base : []),
            'driver' => 'sqlite',
            'url' => null,
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => true,
            // parallele Anfragen derselben Spielwiese (Doppelklick, Inertia) warten statt «database is locked» (#367)
            'busy_timeout' => 5000,
        ]]);
        DB::purge($name);
        if ($remember && self::$previousDefault === null) {
            self::$previousDefault = DB::getDefaultConnection();
        }
        DB::setDefaultConnection($name);
    }

    private static function pathForKey(string $key): string
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException('Ungültiger Schlüssel der Spielwiese.');
        }

        return self::sandboxDirectory().'/'.$key;
    }

    private static function deleteKey(string $key): void
    {
        $base = self::pathForKey($key);
        foreach (['.sqlite', '.sqlite-wal', '.sqlite-shm', '.sqlite-journal', '.sqlite.neu'] as $suffix) {
            @unlink($base.$suffix);
        }
        File::deleteDirectory($base);
    }
}
