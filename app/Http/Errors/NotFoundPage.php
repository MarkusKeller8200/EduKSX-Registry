<?php

namespace App\Http\Errors;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Inertia\ExceptionResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Freundliche Seite «Seite nicht gefunden» (#308): Statt der nackten Laravel-Seite zeigt ein 404 der Webseiten die
 * Inertia-Seite `fehler` im InfoLayout mit Link und Weiterleitung zur Startseite. Der Statuscode bleibt 404.
 *
 * Nur mit Sitzung, also innerhalb der web-Gruppe (Route::fallback für unbekannte Adressen, abort(404) in Routen und
 * Middleware): Ohne Sitzung fehlen Anmeldestand und gemeinsame Angaben, und ein 404 der unbekannten Domain
 * (ResolveOrganization, Auflage 301) bleibt so ohne Hinweis und ohne Weiterleitung auf eine Startseite, die es dort
 * nicht gibt. Nur GET/HEAD: Ein Formular (Inertia-POST usw.) auf einen inzwischen gelöschten Datensatz soll nicht
 * auf die Fehlerseite wechseln und weiterleiten, dort bleibt die bisherige Antwort. API und JSON-Anfragen behalten
 * application/problem+json (Problem aus eduksx/core). Die Seite nennt die aufgerufene Adresse nicht im Text (kann
 * Codes oder Token enthalten).
 */
final class NotFoundPage
{
    public static function respond(Response $response, Throwable $e, Request $request): Response
    {
        if ($response->getStatusCode() !== 404
            || ! $request->isMethod('GET') && ! $request->isMethod('HEAD')
            || ! $request->hasSession()
            || $request->is('api', 'api/*')
            || $request->expectsJson()) {
            return $response;
        }

        try {
            return (new ExceptionResponse($e, $request, $response, app(Router::class), app(Kernel::class)))
                ->render('fehler', ['status' => 404])
                ->usingMiddleware(HandleInertiaRequests::class)
                ->withSharedData()
                ->toResponse($request);
        } catch (Throwable) {
            // Fehler beim Aufbau der Seite: lieber die schlichte 404-Seite als ein 500
            return $response;
        }
    }
}
