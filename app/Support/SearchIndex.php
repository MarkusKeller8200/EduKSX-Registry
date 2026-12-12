<?php

namespace App\Support;

use App\Demo\DemoMode;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\Request;
use Throwable;

/**
 * Suchmaschinen (#238, EduKSX-Architektur#177 S5/S6, Entscheid Markus 12.12.2026): Nur in Produktion und nur die
 * öffentlichen Seiten ohne Personendaten dürfen indexiert werden. Alles andere (angemeldet, Zugang mit Link oder Code,
 * Anmeldung, Demo) und jede andere Umgebung bleibt `noindex`. Adressen kommen aus APP_URL der Instanz.
 */
final class SearchIndex
{
    /** Öffentliche Seiten für `sitemap.xml`; Seiten mit Personendaten oder Zugang gehören nie hierher. */
    public const PUBLIC_PATHS = [
        '/',
        '/info',
        '/info/eltern',
        '/info/lehrpersonen',
        '/info/schritte',
        '/info/primarschulverwaltung',
        '/hilfe',
        '/rechtliches',
    ];

    /**
     * Indexieren erlaubt: Produktion, keine Demo, nicht abgeschaltet (Administration › Einstellungen › Suchmaschinen,
     * Vorgabe REGISTRY_SUCHMASCHINEN). Unlesbare Einstellung: aus (sicherer Zustand).
     */
    public static function enabled(): bool
    {
        if (! app()->isProduction() || DemoMode::enabled()) {
            return false;
        }
        try {
            return app(Settings::class)->bool(RegistrySettings::SEARCH_INDEX);
        } catch (Throwable) {
            return false;
        }
    }

    /** Darf diese Seite in den Suchindex? */
    public static function allows(Request $request): bool
    {
        return self::enabled()
            && $request->isMethod('GET')
            && in_array('/'.ltrim($request->path(), '/'), self::PUBLIC_PATHS, true);
    }

    public static function robots(): string
    {
        if (! self::enabled()) {
            return "User-agent: *\nDisallow: /\n";
        }
        $lines = ['User-agent: *'];
        foreach (self::PUBLIC_PATHS as $path) {
            $lines[] = $path === '/' ? 'Allow: /$' : 'Allow: '.$path.'$';
        }
        $lines[] = 'Disallow: /';
        $lines[] = '';
        $lines[] = 'Sitemap: '.self::url('/sitemap.xml');

        return implode("\n", $lines)."\n";
    }

    public static function sitemapXml(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (self::PUBLIC_PATHS as $path) {
            $xml .= '  <url><loc>'.htmlspecialchars(self::url($path), ENT_XML1).'</loc></url>'."\n";
        }

        return $xml.'</urlset>'."\n";
    }

    private static function url(string $path): string
    {
        return rtrim((string) config('app.url'), '/').($path === '/' ? '/' : $path);
    }
}
