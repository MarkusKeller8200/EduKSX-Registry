<?php

namespace App\Http\Middleware;

use App\Transition\Parents\Access\ParentAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Elternzugang (#224, Auflage 730): Mit `registry.parents.enabled` aus (Vorgabe) antworten alle Adressen des
 * Elternzugangs – /eltern…, /uebertritt/eltern… und die Seite der Verwaltung – mit 404, als gäbe es sie nicht.
 */
final class EnsureParentAccessEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(ParentAccessService::enabled(), 404);

        return $next($request);
    }
}
