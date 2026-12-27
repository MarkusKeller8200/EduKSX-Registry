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
 * «Keine Berechtigung» (403) und «Zu viele Anfragen» (429) als Seite auf Deutsch statt der englischen Seite des Frameworks
 * (Schlusstest). Status und Kopfzeilen (Retry-After) bleiben. Nur mit Sitzung und nicht für JSON; Formulare des Programms
 * (Inertia, ausser GET) behalten die schlichte Antwort: Dort öffnet `request-notice.tsx` ein Fenster und die Eingaben
 * bleiben stehen. Die Seite nennt weder Adresse noch Grund.
 */
final class DeniedPage
{
    public static function respond(Response $response, Throwable $e, Request $request): Response
    {
        $status = $response->getStatusCode();
        if (! in_array($status, [403, 429], true)
            || ! $request->hasSession()
            || $request->is('api', 'api/*')
            || $request->expectsJson()
            || $request->header('X-Inertia') !== null && ! $request->isMethod('GET')) {
            return $response;
        }

        $retry = $response->headers->get('Retry-After');
        try {
            $page = (new ExceptionResponse($e, $request, $response, app(Router::class), app(Kernel::class)))
                ->render('fehler', ['status' => $status, 'retry_after' => is_numeric($retry) ? (int) $retry : null])
                ->usingMiddleware(HandleInertiaRequests::class)
                ->withSharedData()
                ->toResponse($request);
            foreach (['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset'] as $header) {
                if ($response->headers->has($header)) {
                    $page->headers->set($header, (string) $response->headers->get($header));
                }
            }

            return $page;
        } catch (Throwable) {
            return $response;
        }
    }
}
