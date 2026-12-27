<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kamera nur für die Seite, die sie braucht (Auflage 1941): eduksx/core sperrt sie für alle Antworten und setzt die
 * Kopfzeile zuletzt. Die Ausnahme folgt darum erst nach allen Middleware (AppServiceProvider, Ereignis RequestHandled).
 */
final class CameraPermission
{
    private const ATTRIBUTE = 'registry.camera';

    public static function allow(Request $request): void
    {
        $request->attributes->set(self::ATTRIBUTE, true);
    }

    public static function apply(Request $request, Response $response): void
    {
        if ($request->attributes->get(self::ATTRIBUTE) !== true) {
            return;
        }
        $policy = (string) $response->headers->get('Permissions-Policy', '');
        $response->headers->set('Permissions-Policy', str_replace('camera=()', 'camera=(self)', $policy));
    }
}
