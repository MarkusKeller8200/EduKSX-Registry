<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Transition\Access\LeadAccounts;
use App\Transition\Access\TeacherAccounts;
use Closure;
use EduKSX\Core\Access\IdentClaims;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Konto der abgebenden Klassenlehrperson (#510 Paket 6g, KONZEPT-IDENT UT12): Offen sind allein die Seiten ihrer Klasse unter /uebertritt, die
 * Anmeldung und das Abmelden. Nach der Anmeldung ordnet die erste Anfrage die Bindungen zu; ein Konto, das nie einen Zugang hatte, verschwindet
 * gleich wieder. Die Sitzung dauert höchstens so lange wie jene mit einem Link (Auflage 7).
 *
 * Auch das neue Konto der Leitung einer Gemeinde beginnt hier ohne Recht und wird mit der ersten Anfrage zum Konto ihrer Gemeinde (Paket 6h);
 * danach gelten für sie die Seiten und Fristen der Schulverwaltung.
 */
final class TransitionTeacherAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->isPrimaryOffice()) {
            LeadAccounts::claim($request, $user);

            return $next($request);
        }
        if (! $user instanceof User || ! $user->isTransitionTeacher() || $request->routeIs('logout', 'eduksx.federation.*')) {
            return $next($request);
        }
        if (TeacherAccounts::expired($request)) {
            self::end($request);
            LocalLogin::log('session.expired', $user->organization_id, new Actor('user', $user->id), ['area' => 'transition']);
            if ($request->routeIs('uebertritt.start')) {
                return $next($request);   // nie umleiten, sonst bliebe das Token eines Links in der Adresse (Auflage 1)
            }

            return $request->expectsJson() && $request->header('X-Inertia') === null ? response()->json(['message' => 'Bitte neu anmelden.'], 401)
                : redirect()->route('login')->setStatusCode(303)->with('status', 'Ihre Sitzung ist abgelaufen. Bitte melden Sie sich wieder mit EduKSX-Ident an.');
        }
        TeacherAccounts::seen($request);
        if (LeadAccounts::claim($request, $user)) {
            // Rolle und Gemeinde gelten ab der nächsten Anfrage
            return redirect()->route('login.target')->setStatusCode(303);
        }
        TeacherAccounts::claim($request, $user);
        if (TeacherAccounts::discardable($request, $user)) {
            self::end($request);
            TeacherAccounts::discard($user);
            if ($request->routeIs('uebertritt.start')) {
                return $next($request);
            }

            return redirect()->route('login')->setStatusCode(303)
                ->with('status', 'Für Sie ist in der Registry kein Zugang hinterlegt. Es wurde kein Konto gespeichert. Bitte melden Sie sich bei der Schulverwaltung der Sekundarschule.');
        }
        if (! in_array('auth', $request->route()?->gatherMiddleware() ?? [], true) || $request->routeIs('login.target', 'ident.required', 'ident.switch')) {
            return $next($request);
        }
        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            return redirect()->route('uebertritt.class')->setStatusCode(303);
        }

        abort(403);
    }

    /** Sitzung beenden, bei Ident bleibt die Person angemeldet. */
    public static function end(Request $request): void
    {
        IdentClaims::forget($request);
        Auth::guard('web')->logout();
        Federation::invalidate($request->session());   // Vermerk bleibt: Ident fragt neu (#533)
        Inertia::clearHistory();
    }
}
