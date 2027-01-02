<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rücksprung von Microsoft (#1071): `code` und `state` bleiben lesbar (`$request->query`), fehlen aber in `fullUrl()`. So legt Laravel
 * sie weder als letzte Adresse (`_previous.url`) noch als Ziel nach der Anmeldung (`url.intended`) in der Sitzung ab.
 */
final class ForgetSignInQuery
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin/einstellungen/e-mail-verbindungen/microsoft/rueckkehr')) {
            $request->server->remove('QUERY_STRING');
        }

        return $next($request);
    }
}
