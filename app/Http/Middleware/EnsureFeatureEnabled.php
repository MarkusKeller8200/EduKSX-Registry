<?php

namespace App\Http\Middleware;

use App\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ruhende Bereiche (App\Support\Features): Ist der Schalter aus (Vorgabe), antworten die Adressen des Bereichs mit 404,
 * als gäbe es sie nicht. Verwendung in den Routen: `EnsureFeatureEnabled::class.':class_assignment'`.
 */
final class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(Features::enabled($feature), 404);

        return $next($request);
    }
}
