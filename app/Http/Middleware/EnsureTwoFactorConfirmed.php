<?php

namespace App\Http\Middleware;

use App\Auth\TwoFactor;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verwaltung nur mit bestätigtem zweitem Faktor in dieser Sitzung (Entscheid U6, TOTP-Pflicht). Fehlt er, wird die
 * Sitzung beendet und neu angemeldet.
 */
final class EnsureTwoFactorConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasTwoFactor() || ! $user->isActive() || ! $request->session()->has(TwoFactor::SESSION_CONFIRMED)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Anmeldung mit zweitem Faktor nötig.'], 401)
                : redirect('/anmelden');
        }

        return $next($request);
    }
}
