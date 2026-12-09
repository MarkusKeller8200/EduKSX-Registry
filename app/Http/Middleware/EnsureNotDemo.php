<?php

namespace App\Http\Middleware;

use App\Demo\DemoMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Demo-Modus (#162, Auflage 459): Anmeldung mit eigenem Konto und Passwort-Einrichtung gibt es in der Demo nicht; der
 * Weg führt nur über den Einstieg /demo. So entstehen neben der Demo keine echten Konten (z. B. über einen Einladungslink
 * aus dem gemeinsamen Demo-Postfach).
 */
final class EnsureNotDemo
{
    public function handle(Request $request, Closure $next): Response
    {
        if (DemoMode::enabled()) {
            return $request->isMethodSafe() ? redirect('/demo') : abort(404);
        }

        return $next($request);
    }
}
