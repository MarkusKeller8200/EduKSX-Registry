<?php

namespace App\Http\Middleware;

use App\Demo\DemoMode;
use App\Models\User;
use App\Testing\TestMode;
use App\Transition\Access\TransitionSession;
use App\Transition\Parents\Access\ParentSession;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Testmodus (KONZEPT-ADMIN AD23, nur dev), bei jeder Anfrage:
 * - Ausschalten wirkt sofort (Auflage 107): Sitzung mit Testperson ohne gültigen Testmodus bzw. Tester:in wird beendet;
 *   eine Testperson ohne Tester:in in der Sitzung ebenso.
 * - Rückverfolgbarkeit (Auflage 111): jede ändernde Anfrage einer Testperson steht im Sicherheitsprotokoll mit
 *   Tester-ID, Testperson-ID und Route (ohne Inhalte).
 */
final class TestModeGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }
        $user = $request->user();
        $hasTester = $request->session()->has(TestMode::SESSION_TESTER);
        $persona = $user instanceof User && TestMode::isPersona($user);
        $tester = $hasTester ? TestMode::tester($request) : null;
        if (($hasTester && ($tester === null || ! $persona)) || ($persona && ! $hasTester)) {
            Auth::guard('web')->logout();
            Federation::invalidate($request->session());   // Vermerk bleibt: Ident fragt neu (#533)

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => 'Testmodus beendet. Bitte neu anmelden.'], 401)
                : (DemoMode::enabled()
                    ? redirect('/demo')->with('status', 'Die Demo-Sitzung ist beendet. Bitte starten Sie die Demo neu.')
                    : redirect('/anmelden')->with('status', 'Der Testmodus ist beendet. Bitte melden Sie sich neu an.'));
        }
        // Sicht der Klassenlehrperson aus dem Testmodus: endet, sobald der Testmodus bzw. die Tester:in nicht mehr gilt
        $transition = is_string($request->session()->get(TestMode::SESSION_TRANSITION));
        $tester ??= $transition ? TestMode::tester($request) : null;
        if ($transition && $tester === null) {
            $request->session()->forget(TestMode::SESSION_TRANSITION);
            TransitionSession::end($request);

            return redirect('/uebertritt')->with('status', 'Der Testmodus ist beendet.');
        }
        // Sicht der Eltern aus dem Testmodus (#804, Auflage 2173): ebenso; der Merker gilt nur für den Zugang der laufenden Sitzung
        $parent = TestMode::parentAccessId($request);
        $tester ??= $parent !== null ? TestMode::tester($request) : null;
        if ($parent !== null && $tester === null) {
            ParentSession::end($request);

            return redirect('/eltern/abgemeldet')->with('status', 'Der Testmodus ist beendet.');
        }
        if (($persona || $transition || $parent !== null) && $tester !== null && ! $request->isMethodSafe()) {
            SecurityLog::record('testmode.action', $tester->organization_id, [
                'tester_id' => $tester->id,
                'persona_id' => $user instanceof User && $persona ? $user->id : null,
                'transition' => $transition,
                'parent_access_id' => $parent,
                'route' => $request->route()?->getName() ?? $request->path(),
            ], null, new Actor('user', $tester->id));
        }

        return $next($request);
    }
}
