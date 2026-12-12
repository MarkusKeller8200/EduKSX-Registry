<?php

namespace App\Demo;

use App\Testing\TestMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Spielwiese je Besuch (#240, KONZEPT-ADMIN AD26): Jeder Besuch der Demo arbeitet in einer eigenen SQLite-Datei, einer
 * Kopie der nächtlich erzeugten Vorlage (`storage/demo/vorlage.sqlite`, Zufallsdaten aus DemoData). Nur dieser Besuch
 * sieht seine Eingaben und sein Demo-Postfach.
 *
 * Auflage 800: Die Kennung (128 Bit, zufällig) steht nur in der Sitzung, nie in einer Adresse, einem Protokoll oder einer
 * Mail. Datei und Postfach heissen nach dem SHA-256 der Kennung, damit auch ein Pfad in einer Fehlermeldung die
 * Kennung nicht verrät. Kennung und Schlüssel werden vor jedem Dateizugriff streng geprüft.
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

    /** Ablage der Demo: Vorlage und Spielwiesen (nie in Sicherungen, Auflage 806). */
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
     * Neue Spielwiese aus der Vorlage: Kopie zuerst unter einem Zwischennamen, dann umbenannt (keine halbe Datei).
     * Gibt die Kennung zurück; null, wenn die Obergrenze erreicht ist oder die Vorlage fehlt.
     */
    public static function create(): ?string
    {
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
    }

    /** Höchstzahl gleichzeitiger Spielwiesen (Auflage 807). */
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

    /** Spielwiesen ohne Nutzung seit $hours Stunden löschen (Auflage 806). Gibt die Zahl zurück. */
    public static function pruneInactive(int $hours): int
    {
        $limit = time() - max(1, $hours) * 3600;
        $deleted = 0;
        foreach (glob(self::sandboxDirectory().'/*.sqlite') ?: [] as $file) {
            $key = basename($file, '.sqlite');
            $time = @filemtime($file);
            if (preg_match(self::KEY_PATTERN, $key) === 1 && $time !== false && $time < $limit) {
                self::deleteKey($key);
                $deleted++;
            }
        }

        return $deleted;
    }

    /** Alle Spielwiesen und Postfächer löschen (Mitternacht). */
    public static function deleteAll(): void
    {
        self::deactivate();
        File::deleteDirectory(self::sandboxDirectory());
    }

    /**
     * Vorlage neu aufbauen: leere SQLite-Datei, alle Migrationen, als Testinstanz markieren, Zufallsdaten (DemoData) und
     * Testpersonen. Erst die fertige Datei ersetzt die bisherige Vorlage.
     */
    public static function buildTemplate(?int $seed = null, int $children = DemoData::DEFAULT_CHILDREN): void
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
        if (! @rename($tmp, self::templatePath())) {
            @unlink($tmp);

            throw new \RuntimeException('Demo-Vorlage liess sich nicht ablegen.');
        }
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
