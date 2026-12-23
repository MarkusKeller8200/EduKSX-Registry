<?php

namespace App\Http\Middleware;

use App\Access\RoleModel;
use App\Models\User;
use Closure;
use EduKSX\Core\Access\AccessSession;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fehlen einer angemeldeten Person die Rechte nur, weil sie nicht über EduKSX-Ident angemeldet ist oder diese Anmeldung
 * abgelaufen ist, erscheint statt leerer Seiten der Grund mit dem Weg zur Anmeldung (#432 R2, R3). Offen bleiben eigene
 * Verknüpfung, Bestätigung und Abmelden. Rechte prüft weiterhin jede Route; ohne Ident ohne Wirkung.
 */
final class RequireIdentLogin
{
    private const OPEN = ['ident.*', 'step-up', 'step-up.verify', 'logout', 'two-factor.*', 'eduksx.federation.*', 'testmodus.*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array('auth', $request->route()?->gatherMiddleware() ?? [], true) || $request->routeIs(...self::OPEN) || self::reason($request) === null) {
            return $next($request);
        }
        if ($request->expectsJson() && $request->header('X-Inertia') === null) {
            return response()->json(['message' => 'Bitte mit EduKSX-Ident anmelden.'], 403);
        }

        return redirect()->route('ident.required')->setStatusCode(303);
    }

    /** @return 'linked'|'renew'|'setup'|null null = kein Hinweis nötig */
    public static function reason(Request $request): ?string
    {
        $user = $request->user();
        if ($user instanceof User && RoleModel::withheld($user)) {
            return 'setup';   // Rollen aus Ident eingeschaltet, aber unvollständig (Auflage 1384)
        }
        $hint = AccessSession::hint($request);

        return $hint === null ? null : ($hint === AccessSession::RENEW ? 'renew' : 'linked');
    }
}
