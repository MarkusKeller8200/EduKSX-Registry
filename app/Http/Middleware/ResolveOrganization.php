<?php

namespace App\Http\Middleware;

use App\Support\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mandant der Anfrage aus der Domain (KONZEPT-MANDANTEN M2, #123). Ohne REGISTRY_TENANTS gilt die Organisation der
 * Instanz (V1). Unbekannte Domain: 404 ohne Hinweis auf andere Schulen (Auflage 301).
 */
final class ResolveOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        // je Anfrage neu setzen (auch unter Octane); bleibt bis nach terminate/afterResponse gültig
        Organization::set(null);
        // Healthcheck des Containers kommt über localhost bzw. IP, nicht über die Domain einer Schule
        if (! Organization::multiTenant() || $request->is('up')) {
            return $next($request);
        }

        Organization::assertValidConfiguration();
        $id = Organization::forHost($request->getHost());
        abort_if($id === null, 404);
        Organization::set($id);

        return $next($request);
    }
}
