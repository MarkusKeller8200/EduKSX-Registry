<?php

namespace App\Support;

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
    private static ?string $current = null;

    public static function id(): string
    {
        return self::$current ?? self::instanceId();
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

    /** @var list<string|null> vorherige Mandanten (Jobs, die synchron innerhalb einer Anfrage laufen) */
    private static array $stack = [];

    /** Mandant für einen Job setzen und den bisherigen merken (Gegenstück: pop). */
    public static function push(?string $id): void
    {
        self::$stack[] = self::$current;
        self::set($id);
    }

    public static function pop(): void
    {
        self::$current = self::$stack === [] ? null : array_pop(self::$stack);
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
     * - in Produktion höchstens ein Mandant je Datenbank (M1, Auflage 302: gemeinsame Instanz erst mit #127);
     * - Sitzungs-Cookie ohne Domain-Platzhalter (Auflage 301).
     */
    public static function assertValidConfiguration(): void
    {
        $tenants = self::tenants();
        foreach ($tenants as $host => $id) {
            if ($host === '' || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
                throw new RuntimeException("REGISTRY_TENANTS: «{$host}» braucht eine UUID als Mandant.");
            }
        }
        if (app()->environment('production') && count(array_unique($tenants)) > 1) {
            throw new RuntimeException('REGISTRY_TENANTS: mehrere Schulen in einer Datenbank sind in Produktion gesperrt (KONZEPT-MANDANTEN M1, #127).');
        }
        $cookieDomain = (string) config('session.domain');
        if ($tenants !== [] && $cookieDomain !== '' && str_starts_with($cookieDomain, '.')) {
            throw new RuntimeException('SESSION_DOMAIN darf mit REGISTRY_TENANTS keinen Platzhalter («.domain») enthalten (Auflage 301).');
        }
    }
}
