<?php

namespace App\Http\Middleware;

use App\Auth\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Frische Bestätigung mit dem zweiten Faktor vor heiklen Aktionen der Administration (Auflage 85, KONZEPT-ADMIN AD8):
 * jede Änderung an Konten (anlegen, Angaben, Rolle, sperren, entsperren, zweiten Faktor zurücksetzen, Einladung) und
 * jeder Schritt eines Rollenantrags (stellen, bestätigen, ablehnen). Gilt als
 * frisch, wenn die Anmeldung oder die letzte Bestätigung höchstens registry.accounts.step_up_minutes (10) zurückliegt.
 * Sonst führt die Middleware zur Bestätigung; danach wiederholt die Person die Aktion (nichts wird automatisch
 * nachgeholt).
 */
final class EnsureRecentTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        if (TwoFactor::isFresh($request, max(1, (int) config('registry.accounts.step_up_minutes', 10)))) {
            return $next($request);
        }
        $back = $request->isMethod('GET') ? $request->fullUrl() : url()->previous();
        $request->session()->put('url.intended', $back);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'Bitte mit dem zweiten Faktor bestätigen.'], 423);
        }

        return redirect()->route('admin.step-up')
            ->with('status', 'Bitte bestätigen Sie diese Aktion mit dem Code aus der Authenticator-App und wiederholen Sie sie danach.');
    }
}
