<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Organisation (Mandant) der laufenden Anfrage bzw. des laufenden Jobs (KONZEPT-MANDANTEN, #123).
 *
 * - Ohne Zuordnung von Domains (`registry.tenants` leer) gilt die Organisation der Instanz (`registry.organization_id`,
 *   Umgebung EDUKSX_ORGANIZATION_ID): Betriebsart V1 «eine Schule, eine Instanz» (Entscheid M1).
 * - Mit Zuordnung (REGISTRY_TENANTS) bestimmt die Middleware `ResolveOrganization` den Mandanten aus der Domain (M2);
 *   eine unbekannte Domain wird abgewiesen (Auflage 301). Jobs tragen den Mandanten im Payload und setzen ihn vor der
 *   Ausführung (Auflage 304, AppServiceProvider).
 * - Mehrere Mandanten in derselben Datenbank sind in Produktion gesperrt (M1: V3 nie als einzige Trennung); eine
 *   gemeinsame Instanz braucht eine Datenbank je Mandant (#127).
 * - Mit Ident bzw. Connect kommt der Mandant zusätzlich aus der Anmeldung.
 */
final class Organization
{
    /** Umgebungen, in denen mehrere Schulen eine Datenbank teilen dürfen (nur erfundene Daten, Auflagen 312, 313). */
    public const SHARED_DATABASE_ENVIRONMENTS = ['local', 'testing', 'staging'];

    private static ?string $current = null;

    /**
     * Mandant der Anfrage bzw. des Jobs. Ohne gesetzten Mandanten gilt die Organisation der Instanz; mit Zuordnung
     * nur, wenn sie einer der zugeordneten Schulen ist (sonst Abbruch statt stiller Rückfall, Auflage 300).
     */
    public static function id(): string
    {
        if (self::$current !== null) {
            return self::$current;
        }
        $instance = self::instanceId();
        if (self::multiTenant() && ! in_array($instance, self::tenants(), true)) {
            throw new RuntimeException('Kein Mandant gesetzt: EDUKSX_ORGANIZATION_ID ist keine der Schulen aus REGISTRY_TENANTS.');
        }

        return $instance;
    }

    /** Gesetzter Mandant ohne Rückfall (zum Wiederherstellen nach einem Job). */
    public static function current(): ?string
    {
        return self::$current;
    }

    /** Organisation der Instanz (V1) bzw. Vorgabe, wenn kein Mandant gesetzt ist (Befehle, Zeitplan). */
    public static function instanceId(): string
    {
        return strtolower((string) config('registry.organization_id'));
    }

    /** Mandant setzen (Middleware, Job); null = zurück zur Organisation der Instanz. */
    public static function set(?string $id): void
    {
        self::$current = $id === null || $id === '' ? null : strtolower($id);
    }

    /**
     * Code für jede zugeordnete Schule ausführen (Zeitplan, #123); ohne Zuordnung einmal für die Instanz.
     *
     * @param  callable(): mixed  $callback
     */
    public static function eachTenant(callable $callback): void
    {
        $ids = self::multiTenant() ? array_values(array_unique(self::tenants())) : [self::instanceId()];
        foreach ($ids as $id) {
            self::run($id, $callback);
        }
    }

    /**
     * Artisan-Befehl für jede Schule ausführen (Zeitplan, #123); alle Schulen laufen, auch wenn eine mit Fehlercode endet.
     * Mit $reportFailures am Schluss eine Ausnahme nur mit Befehl und Anzahl der Schulen mit Fehlercode, ohne Daten
     * und ohne Mandanten (#22); sonst gehen die Fehlercodes wie bisher verloren.
     */
    public static function callForEachTenant(string $command, bool $reportFailures = false): void
    {
        $failed = 0;
        $total = 0;
        self::eachTenant(static function () use ($command, &$failed, &$total): void {
            $total++;
            $failed += Artisan::call($command) === 0 ? 0 : 1;
        });
        if ($reportFailures && $failed > 0) {
            throw new RuntimeException("{$command}: {$failed} von {$total} Schulen mit Fehlercode.");
        }
    }

    /**
     * Code im Kontext eines Mandanten ausführen und danach den vorherigen wiederherstellen.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(string $id, callable $callback): mixed
    {
        $previous = self::$current;
        self::set($id);
        try {
            return $callback();
        } finally {
            self::$current = $previous;
        }
    }

    /**
     * Zuordnung Domain → Mandant aus REGISTRY_TENANTS («schule-a.example=<uuid>,schule-b.example=<uuid>»).
     *
     * @return array<string, string>
     */
    public static function tenants(): array
    {
        $map = [];
        foreach ((array) config('registry.tenants', []) as $host => $id) {
            $map[strtolower(trim((string) $host))] = strtolower(trim((string) $id));
        }

        return $map;
    }

    public static function multiTenant(): bool
    {
        return self::tenants() !== [];
    }

    /** Mandant zur Domain; null = unbekannte Domain. Ohne Zuordnung immer die Organisation der Instanz. */
    public static function forHost(string $host): ?string
    {
        if (! self::multiTenant()) {
            return self::instanceId();
        }

        return self::tenants()[strtolower($host)] ?? null;
    }

    /** Erste Domain eines Mandanten (für Links aus Jobs); null ohne Zuordnung. */
    public static function hostFor(string $id): ?string
    {
        $host = array_search(strtolower($id), self::tenants(), true);

        return $host === false ? null : $host;
    }

    /**
     * Zuordnung prüfen (beim Start jeder Anfrage mit Zuordnung):
     * - jede Kennung ist eine UUID;
     * - mehrere Mandanten in einer Datenbank nur in den Umgebungen local, testing und staging (DEV), nur mit
     *   erfundenen Daten (M1, Auflagen 312, 313; gemeinsame Instanz in Produktion erst mit #127);
     * - Sitzungs-Cookie nur für den eigenen Host: SESSION_DOMAIN leer (Auflagen 301, 314).
     */
    public static function assertValidConfiguration(): void
    {
        $tenants = self::tenants();
        foreach ($tenants as $host => $id) {
            if ($host === '' || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
                throw new RuntimeException("REGISTRY_TENANTS: «{$host}» braucht eine UUID als Mandant.");
            }
        }
        if (count(array_unique($tenants)) > 1 && ! app()->environment(self::SHARED_DATABASE_ENVIRONMENTS)) {
            throw new RuntimeException('REGISTRY_TENANTS: mehrere Schulen in einer Datenbank nur in local, testing und staging (KONZEPT-MANDANTEN M1, #127).');
        }
        if ($tenants !== [] && (string) config('session.domain') !== '') {
            throw new RuntimeException('SESSION_DOMAIN muss mit REGISTRY_TENANTS leer sein: Cookies nur für die eigene Domain (Auflagen 301, 314).');
        }
    }
}
