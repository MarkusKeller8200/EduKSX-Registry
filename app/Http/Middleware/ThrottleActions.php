<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;

/**
 * Grenze je Aktion statt je Person (Schlusstest): `throttle:10,1` ohne eigenes Kürzel zählt bei angemeldeten Personen sonst
 * alle Aktionen zusammen; zehn Einladungen sperrten so auch das Senden der Vereinbarung. Neu zählt jede Aktion (Name der
 * Route) für sich. Mit Kürzel (dritter Wert), mit benannter Grenze und ohne Anmeldung bleibt es wie im Framework.
 */
final class ThrottleActions extends ThrottleRequests
{
    /**
     * @param  Request  $request
     * @param  int|string  $maxAttempts
     * @param  float|int  $decayMinutes
     * @param  string  $prefix
     */
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        // benannte Grenze: das Framework erkennt sie an der Anzahl der Angaben
        if (! is_numeric($maxAttempts)) {
            return parent::handle($request, $next, $maxAttempts);
        }
        $route = $request->route();
        if ($prefix === '' && $request->user() !== null && $route instanceof Route) {
            $prefix = ($route->getName() ?? $route->uri()).':';
        }

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }
}
