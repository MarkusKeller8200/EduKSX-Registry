<?php

namespace App\Http\Middleware;

use App\Testing\TestMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Testmodus (KONZEPT-ADMIN AD23): ausserhalb von dev bzw. ohne REGISTRY_TEST_MODE gibt es die Routen nicht (404). */
final class EnsureTestMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! TestMode::enabled()) {
            abort(404);
        }

        return $next($request);
    }
}
