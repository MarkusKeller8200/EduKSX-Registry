<?php

use App\Http\Middleware\EnsureRecentTwoFactor;
use App\Http\Middleware\EnsureTwoFactorConfirmed;
use App\Http\Middleware\HandleInertiaRequests;
use EduKSX\Core\Http\Middleware\SessionTimeout;
use EduKSX\Core\Http\Problem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Hinter einem Reverse Proxy (Traefik, Caddy): HTTPS und Client-IP aus den Proxy-Headern übernehmen.
        $middleware->trustProxies(at: '*');

        // Schutz-Kopfzeilen und X-Request-Id für alle Antworten kommen aus eduksx/core.

        $middleware->web(append: [
            // Sitzungsdauer nach AN5: Verwaltung 30 Minuten Leerlauf, absolut 12 Stunden (eduksx.auth.admin_paths)
            SessionTimeout::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Lokales Login der Verwaltung (Entscheid U6): Verwaltung nur mit bestätigtem zweitem Faktor
        $middleware->alias([
            'two-factor' => EnsureTwoFactorConfirmed::class,
            // frische Bestätigung (≤ 10 Minuten) vor heiklen Aktionen der Administration (Auflage 85)
            'two-factor.fresh' => EnsureRecentTwoFactor::class,
        ]);
        $middleware->redirectGuestsTo('/anmelden');
        $middleware->redirectUsersTo('/verwaltung/runden');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // API: Fehler als application/problem+json mit code und request_id aus eduksx/core (API-Standard A6)
        Problem::register($exceptions);
    })->create();
