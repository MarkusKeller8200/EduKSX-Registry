<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Strenge CSP mit `script-src` für die Elternseiten (Auflage 734, #343): Skripte nur von der eigenen Adresse und das
 * eine Inline-Skript der Seite (Farbschema) mit Nonce. Die Kopfzeile Content-Security-Policy setzt eduksx/core global
 * und zuletzt (SecurityHeaders, ersetzt sie); die Anweisung wird darum erst nach allen Middleware angehängt
 * (AppServiceProvider, Ereignis RequestHandled). Bei laufendem Vite-Entwicklungsserver bleibt sie weg.
 */
final class ParentContentSecurityPolicy
{
    /** Merkmal der Anfrage: Nonce für die Anweisung */
    public const ATTRIBUTE = 'registry.parent_csp_nonce';

    public function handle(Request $request, Closure $next): Response
    {
        if (! Vite::isRunningHot()) {
            $request->attributes->set(self::ATTRIBUTE, Vite::useCspNonce());
        }

        return $next($request);
    }

    /** `script-src` an die Kopfzeile von eduksx/core anhängen (nur für markierte Anfragen). */
    public static function apply(Request $request, Response $response): void
    {
        $nonce = $request->attributes->get(self::ATTRIBUTE);
        if (! is_string($nonce) || $nonce === '') {
            return;
        }
        $current = trim((string) $response->headers->get('Content-Security-Policy', ''), ' ;');
        $directive = "script-src 'self' 'nonce-{$nonce}'; script-src-attr 'none'";
        $response->headers->set('Content-Security-Policy', $current === '' ? $directive : $current.'; '.$directive);
    }
}
