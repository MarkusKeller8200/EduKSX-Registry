<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zugang der Klassenlehrperson (Auflage 4): nicht zwischenspeichern, nicht indexieren. Den Referrer unterdrückt
 * zusätzlich das Meta-Element der Seite (resources/views/app.blade.php), weil eduksx/core die Kopfzeile
 * Referrer-Policy global setzt; das Token steht ohnehin nur im URL-Fragment.
 */
final class TransitionHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
