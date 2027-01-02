<?php

namespace App\Http\Middleware;

use App\Access\AccountRights;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentRoles;
use App\Auth\TwoFactor;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Frische Bestätigung mit dem zweiten Faktor vor heiklen Aktionen der Administration (Auflage 85, KONZEPT-ADMIN AD8):
 * jede Änderung an Konten (anlegen, Angaben, Rolle, sperren, entsperren, zweiten Faktor zurücksetzen, Einladung) und
 * jeder Schritt eines Rollenantrags (stellen, bestätigen, ablehnen). Gilt als
 * frisch, wenn die Anmeldung oder die letzte Bestätigung höchstens registry.accounts.step_up_minutes (10) zurückliegt.
 * Mit `two-factor.fresh:extended` gelten step_up_extended_minutes (60, #590).
 * Sonst führt die Middleware zur Bestätigung; danach wiederholt die Person die Aktion (nichts wird automatisch
 * nachgeholt). Aus einem Formular (Inertia, JSON) antwortet sie mit 423: Die Seite bleibt mit den Eingaben stehen und fragt
 * den Code in einem Fenster ab (#584, resources/js/step-up.tsx).
 */
final class EnsureRecentTwoFactor
{
    /** Route mit `two-factor.fresh:extended`: 60 statt 10 Minuten */
    private const EXTENDED = 'extended';

    public function handle(Request $request, Closure $next, ?string $level = null): Response
    {
        if (TwoFactor::isFresh($request, TwoFactor::minutes($level === self::EXTENDED))) {
            return $next($request);
        }

        return self::stepUp($request);
    }

    /** Bestätigung bei EduKSX-Ident (#432 R10): neue Anmeldung dort, geprüft vom Core; der eigene Code gilt nicht. */
    public static function viaIdent(Request $request): Response
    {
        $target = route('eduksx.federation.step-up', ['provider' => IdentLogin::PROVIDER]);

        return $request->header('X-Inertia') ? Inertia::location($target) : redirect($target);
    }

    /** Bleibt die Seite beim Aufruf stehen (Formular über Inertia oder JSON)? Dann 423 statt Weiterleitung (#584). */
    public static function staysOnPage(Request $request): bool
    {
        return $request->header('X-Inertia') ? ! $request->isMethod('GET') : $request->expectsJson();
    }

    /**
     * Angaben für das Fenster über der Seite.
     *
     * @param  array<string, string>  $parameters
     */
    public static function question(Request $request, array $parameters = []): JsonResponse
    {
        $ident = IdentRoles::session($request);

        return response()->json([
            'message' => 'Bitte mit dem zweiten Faktor bestätigen.',
            'step_up' => $ident ? 'ident' : 'code',
            'url' => route($ident ? 'step-up.tab' : 'step-up.verify', $parameters, false),
        ], 423);
    }

    /** Zur Bestätigung und danach zurück zur Seite; die Aktion wird nicht nachgeholt. */
    public static function stepUp(Request $request): Response
    {
        if (self::staysOnPage($request)) {
            return self::question($request);
        }
        // Rücksprung von Microsoft (#1071): `code` nicht in der Sitzung ablegen, die Anmeldung beginnt neu
        $request->session()->put('url.intended', match (true) {
            $request->routeIs('admin.mail.microsoft.callback') => route('admin.mail.verbindungen'),
            $request->isMethod('GET') => $request->fullUrl(),
            default => url()->previous(),
        });

        if (IdentRoles::session($request)) {
            return self::viaIdent($request);
        }

        // Verwaltung ohne Administration (z. B. editor beim Einladen der Primar-Verwaltung, #111, Auflage 252)
        $route = $request->user() instanceof User && AccountRights::has($request->user(), 'administration.access') ? 'admin.step-up' : 'step-up';

        return redirect()->route($route)
            ->with('status', 'Bitte bestätigen Sie diese Aktion mit dem Code aus der Authenticator-App und wiederholen Sie sie danach.');
    }
}
