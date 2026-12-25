<?php

namespace App\Http\Middleware;

use App\Access\AuditHoldArea;
use App\Access\Ident\IdentReturn;
use App\Escola\EscolaSession;
use App\Models\User;
use Closure;
use EduKSX\Core\Access\IdentClaims;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sitzung über EduKSX-Ident nur mit einer Funktion für den Halt (#508, KONZEPT-ROLLEN GR11, EduKSX-Architektur #422 Punkt 2): Offen
 * sind allein die Seiten zum Halt, die eigene Verknüpfung, die Bestätigung und das Abmelden. Seiten ohne Anmeldung bleiben offen.
 * Fällt die letzte andere Funktion erst in der Sitzung weg, endet sie.
 */
final class HoldOnlySession
{
    private const OPEN = ['eduksx.access.holds', 'eduksx.access.holds.store', 'eduksx.access.hold.decide', 'verwaltung.halt.kennung'];

    /** Diese Sitzung gilt nur für den Halt */
    private const SESSION = 'registry.hold_only';

    public function __construct(private readonly EscolaSession $escola) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! in_array('auth', $request->route()?->gatherMiddleware() ?? [], true)
            || $request->routeIs('logout')) {
            return $next($request);
        }
        $session = $request->session();
        if (! AuditHoldArea::only($user)) {
            $session->forget(self::SESSION);

            return $next($request);
        }
        // eine Sitzung, die schon nur für den Halt galt, beendet keine neuere mit anderen Funktionen
        if (! $session->has(self::SESSION) && IdentReturn::leftWithHold($user)) {
            $this->escola->end($request, 'registry_logout');
            IdentClaims::forget($request);
            Auth::guard('web')->logout();
            Federation::invalidate($session);   // Vermerk bleibt: Ident fragt neu (#533)
            Inertia::clearHistory();
            $message = 'Ihre Funktionen in EduKSX-Ident haben sich geändert. Bitte melden Sie sich neu an.';

            return $request->expectsJson() && $request->header('X-Inertia') === null
                ? response()->json(['message' => $message], 401)
                : redirect()->route('login')->setStatusCode(303)->with('status', $message);
        }
        $session->put(self::SESSION, true);
        if ($request->routeIs(...self::OPEN, ...RequireIdentLogin::OPEN)) {
            return $next($request);
        }
        // sind die Seiten zum Halt nicht verfügbar, bleibt nur die Startseite
        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            return redirect()->route(AuditHoldArea::links($user)['audit_holds.open'] ? 'eduksx.access.holds' : 'start')->setStatusCode(303);
        }

        abort(403);
    }
}
