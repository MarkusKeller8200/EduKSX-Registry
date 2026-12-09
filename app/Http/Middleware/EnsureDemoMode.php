<?php

namespace App\Http\Middleware;

use App\Demo\DemoMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Demo-Modus (#162, KONZEPT-ADMIN AD25): ausserhalb der Demo-Instanz gibt es die Routen nicht (404). */
final class EnsureDemoMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! DemoMode::enabled()) {
            abort(404);
        }

        return $next($request);
    }
}
