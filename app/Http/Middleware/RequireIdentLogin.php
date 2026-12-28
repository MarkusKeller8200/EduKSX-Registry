<?php

namespace App\Http\Middleware;

use App\Access\AccountLog;
use App\Access\RoleModel;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Access\TeacherAccounts;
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
    public const OPEN = ['ident.*', 'step-up', 'step-up.verify', 'step-up.status', 'step-up.tab', 'step-up.done', 'logout', 'two-factor.*', 'eduksx.federation.*', 'testmodus.*'];

    /** Eintrag zur unpassenden Gemeinde in dieser Sitzung schon geschrieben */
    private const LOGGED = 'registry.municipality_mismatch';

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array('auth', $request->route()?->gatherMiddleware() ?? [], true) || $request->routeIs(...self::OPEN) || self::reason($request) === null) {
            return $next($request);
        }
        $user = $request->user();
        if ($user instanceof User && self::reason($request) === 'municipality' && ! $request->session()->has(self::LOGGED) && RoleModel::withoutMunicipality($user) === 'mismatch') {
            // je Sitzung einmal; welche Gemeinde das Token nennt, steht nie hier (#433)
            $request->session()->put(self::LOGGED, true);
            AccountLog::record('login.municipality_mismatch', Organization::id(), ['user_id' => $user->id]);
        }
        if ($request->expectsJson() && $request->header('X-Inertia') === null) {
            return response()->json(['message' => 'Bitte mit EduKSX-Ident anmelden.'], 403);
        }

        return redirect()->route('ident.required')->setStatusCode(303);
    }

    /** @return 'linked'|'renew'|'setup'|'municipality'|'transition'|null null = kein Hinweis nötig */
    public static function reason(Request $request): ?string
    {
        $user = $request->user();
        if ($user instanceof User && RoleModel::withheld($user)) {
            return 'setup';   // Rollen aus Ident eingeschaltet, aber unvollständig (Auflage 1384)
        }
        $hint = AccessSession::hint($request);

        if ($hint === null && $user instanceof User && $user->isTransitionTeacher()) {
            return TeacherAccounts::bindings($user)->isEmpty() ? 'transition' : null;   // kein gültiger Zugang zu einer Klasse (#510)
        }

        if ($hint === null && $user instanceof User && RoleModel::withoutMunicipality($user) !== null) {
            return 'municipality';   // keine Funktion für die eigene Gemeinde im Token (#433 P2)
        }

        return $hint === null ? null : ($hint === AccessSession::RENEW ? 'renew' : 'linked');
    }
}
