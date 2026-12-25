<?php

namespace App\Http\Middleware;

use App\Access\Ident\IdentRoles;
use App\Auth\TwoFactor;
use App\Models\User;
use Closure;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verwaltung nur mit bestätigtem zweitem Faktor in dieser Sitzung (Entscheid U6, TOTP-Pflicht). Fehlt er, wird die
 * Sitzung beendet und neu angemeldet. Ein Konto ohne eigenes Passwort gilt nur in einer Sitzung über Ident (#432 C2 N5).
 */
final class EnsureTwoFactorConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! ($user->isIdentOnly() ? IdentRoles::session($request) : $user->hasTwoFactor()) || ! $user->mayEnter() || ! TwoFactor::proven($request)) {
            Auth::guard('web')->logout();
            Federation::invalidate($request->session());   // Vermerk bleibt: Ident fragt neu (#533)

            return $request->expectsJson()
                ? response()->json(['message' => 'Anmeldung mit zweitem Faktor nötig.'], 401)
                : redirect('/anmelden');
        }

        return $next($request);
    }
}
