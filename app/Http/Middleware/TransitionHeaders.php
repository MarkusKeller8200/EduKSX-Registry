<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zugang der Klassenlehrperson (Auflage 4): nicht zwischenspeichern, nicht indexieren. Den Referrer unterdrückt
 * zusätzlich das Meta-Element der Seite (resources/views/app.blade.php), weil eduksx/core die Kopfzeile
 * Referrer-Policy global setzt; das Token steht ohnehin nur im URL-Fragment.
 *
 * Ohne Referrer kennt back() die Seite nicht, auf der eine Aktion ausgelöst wurde: Laravel merkt sich nur ganz geladene
 * Seiten, nicht die Seitenwechsel von Inertia. Nach «Code senden» landete die Klassenlehrperson deshalb auf der
 * Startseite ohne Feld für den Code. Die zuletzt gezeigte Seite steht darum in der Sitzung und ersetzt den Referrer.
 */
final class TransitionHeaders
{
    private const PAGE = 'transition.page';

    public function handle(Request $request, Closure $next): Response
    {
        $page = $request->hasSession() ? $request->session()->get(self::PAGE) : null;
        if (! $request->isMethodSafe() && ! $request->headers->has('referer') && is_string($page)) {
            $request->headers->set('referer', $page);
        }

        $response = $next($request);
        if (self::showsPage($request, $response)) {
            $request->session()->put(self::PAGE, $request->fullUrl());
        }
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /** Nur Seiten, keine Dateien (PDF, Kalender), kein Vorausladen und keine Abfragen eines Fensters. */
    private static function showsPage(Request $request, Response $response): bool
    {
        return $request->hasSession() && $request->isMethod('GET') && $response->getStatusCode() === 200 && ! $request->prefetch()
            && $request->header('Sec-Fetch-Dest') !== 'iframe'
            && ($response->headers->has('X-Inertia') || str_starts_with((string) $response->headers->get('Content-Type'), 'text/html'));
    }
}
