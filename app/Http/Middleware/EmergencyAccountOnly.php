<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Notfallkonten erreichen nur ihre eigene Seite (#432 R21, MX10): Alles ist gesperrt, was hier nicht steht, unabhängig von
 * den Rechten der Route. Nach 15 Minuten ohne Anfrage endet ihre Sitzung.
 */
final class EmergencyAccountOnly
{
    public const OPEN = ['emergency.*', 'step-up', 'step-up.verify', 'step-up.status', 'step-up.tab', 'step-up.done', 'logout', 'hilfe', 'rechtliches', 'datenschutz', 'impressum', 'versionen', 'api-docs', 'entwickler', 'ki-hinweise'];

    private const SEEN = 'registry.emergency_seen_at';

    private const IDLE_SECONDS = 900;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->isEmergency()) {
            return $next($request);
        }
        $session = $request->session();
        $now = now()->getTimestamp();
        if ($now - (int) $session->get(self::SEEN, $now) > self::IDLE_SECONDS) {
            Auth::guard('web')->logout();
            Federation::invalidate($session);   // Vermerk bleibt: Ident fragt neu (#533)

            return $request->expectsJson() && $request->header('X-Inertia') === null
                ? response()->json(['message' => 'Die Sitzung ist abgelaufen.'], 401)
                : redirect()->route('login')->setStatusCode(303);
        }
        $session->put(self::SEEN, $now);
        if ($request->routeIs(...self::OPEN)) {
            return $next($request);
        }

        return $request->expectsJson() && $request->header('X-Inertia') === null
            ? response()->json(['message' => 'Mit einem Notfallkonto nicht möglich.'], 403)
            : redirect()->route('emergency.show')->setStatusCode(303);
    }
}
