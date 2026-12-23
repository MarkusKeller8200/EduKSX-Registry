<?php

namespace App\Http\Middleware;

use App\Access\Ident\IdentLogin;
use App\Escola\EscolaSession;
use App\Models\User;
use App\Support\HomeRoute;
use Closure;
use EduKSX\Core\Federation\FederatedLogin;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routen von eduksx/core für die Anmeldung mit EduKSX-Ident, wenn schon jemand angemeldet ist (#430):
 *
 * - Die Bestätigungsseite ist gesperrt: Sonst wechselte die Sitzung auf das dort bestätigte Konto.
 * - Anfragen an die Kontoverwaltung nimmt die Registry noch nicht an, weil sie niemand bearbeiten kann (#477, Auflage 1463).
 * - Scheitert die Rückkehr, führt der Core auf die Anmeldeseite; dorthin kommt eine angemeldete Person nicht. Darum zur
 *   Startseite mit Hinweis.
 * - Abmelden über die Route des Core beendet zuerst die Sitzung bei Escola (Auflage 156), wie `/abmelden`.
 */
final class IdentSession
{
    public function __construct(private readonly EscolaSession $escola) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->routeIs('eduksx.federation.link.request'), 404);
        $user = $request->user();
        if ($user instanceof User && $request->routeIs('eduksx.federation.link', 'eduksx.federation.link.confirm')) {
            $request->session()->forget(FederatedLogin::SESSION);

            return redirect(HomeRoute::for($user));
        }
        if ($request->routeIs('eduksx.federation.logout')) {
            $this->escola->end($request, 'registry_logout');
        }
        if ($user === null && $request->routeIs('eduksx.federation.redirect')) {
            IdentLogin::forget($request);   // neuer Anlauf: nichts aus einem früheren Versuch übernehmen
        }
        $response = $next($request);
        if ($user instanceof User && $request->attributes->has(Federation::FAILURE)) {
            return redirect(HomeRoute::for($user))->with('status', 'Die Anmeldung mit EduKSX-Ident hat nicht geklappt. Sie sind weiter mit Ihrem Konto angemeldet.');
        }

        return $response;
    }
}
