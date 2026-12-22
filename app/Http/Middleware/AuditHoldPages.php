<?php

namespace App\Http\Middleware;

use App\Access\AuditHoldArea;
use App\Auth\TwoFactor;
use App\Models\User;
use Closure;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Auth\StepUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seiten des Core für den Halt im Sicherheitsprotokoll (#415, KONZEPT-ADMIN AD30):
 *
 * - Offen sind nur «Halt», «Zuweisungen» und «Überprüfung». Jede andere Seite der Rechteverwaltung des Core antwortet
 *   mit 404, auch eine, die ein späteres Update mitbringt.
 * - Jeder Aufruf verlangt eine frische Bestätigung mit dem zweiten Faktor (Auflage 85), auch das Ansehen.
 * - Vergeben lassen sich nur die Rollen aus AuditHoldArea::ROLES, an aktive Konten der Verwaltung Sek und für die ganze
 *   Schule.
 */
final class AuditHoldPages
{
    private const HOLD_STEPS = ['eduksx.access.holds.store', 'eduksx.access.hold.decide'];

    private const ROUTES = [
        'eduksx.access.holds', ...self::HOLD_STEPS,
        'eduksx.access.assignments', 'eduksx.access.assignments.store', 'eduksx.access.assignments.account',
        'eduksx.access.assignments.lock', 'eduksx.access.assignment.step',
        'eduksx.access.reviews', 'eduksx.access.review.confirm',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route()?->getName();
        // ohne Bestätigung in Produktion (EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION) gibt es die Seiten nicht
        if (! in_array($route, self::ROUTES, true) || ! AccessAdmin::available()) {
            abort(404);
        }
        $user = $request->user();
        if (! $user instanceof User || ! AuditHoldArea::eligible($user)) {
            abort(403);
        }
        // aus dem Menü (Inertia): die Seiten des Core sind gewöhnliche Seiten und brauchen einen vollen Aufruf
        if ($request->isMethod('GET') && $request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        $minutes = max(1, min(StepUp::minutes(), (int) config('registry.accounts.step_up_minutes', 10)));
        if (! TwoFactor::isFresh($request, $minutes)) {
            StepUp::forget($request);
            if (in_array($route, self::HOLD_STEPS, true)) {
                // der Core weist den Schritt ab und hält den Versuch im Protokoll fest
                $response = $next($request);
                if (! $response instanceof RedirectResponse) {
                    return $response;
                }
                $request->session()->forget('errors');
            }

            return EnsureRecentTwoFactor::stepUp($request);
        }
        $request->session()->put(StepUp::SESSION, TwoFactor::freshUntil($request, $minutes) - $minutes * 60);

        if ($route === 'eduksx.access.assignments.store' && ($problem = $this->problem($request)) !== null) {
            return redirect()->route('eduksx.access.assignments')->withErrors(['schritt' => $problem]);
        }

        if ($route === 'eduksx.access.assignment.step' && $request->route('step') === 'genehmigen') {
            $subject = Assignments::find((string) $request->route('id'))?->subject;
            if ($subject !== null && ! $this->active($subject)) {
                return redirect()->route('eduksx.access.assignments')->withErrors(['schritt' => 'Das Konto ist nicht mehr aktiv. Den Antrag bitte ablehnen.']);
            }
        }

        // Kontosperre erst aufheben, wenn das Konto in der Registry wieder aktiv ist
        if ($route === 'eduksx.access.assignments.lock' && $request->route('step') === 'entsperren' && ! $this->active($request->input('konto'))) {
            return redirect()->route('eduksx.access.assignments')->withErrors(['schritt' => 'Zu dieser Kennung gibt es kein aktives Konto der Verwaltung. Zuerst das Konto unter Administration › Benutzer entsperren.']);
        }

        return $next($request);
    }

    private function active(mixed $account): bool
    {
        $user = is_string($account) && Str::isUuid($account) ? User::query()->find(strtolower($account)) : null;

        return $user instanceof User && AuditHoldArea::eligible($user);
    }

    /** Was die Registry vor dem Core prüft: Rolle, Geltungsbereich und Konto. */
    private function problem(Request $request): ?string
    {
        if (! in_array($request->input('rolle'), AuditHoldArea::ROLES, true) || $request->input('bereich_typ') !== AuditHoldArea::SCOPE) {
            return 'Diese Rolle oder dieser Geltungsbereich lässt sich in der Registry nicht zuweisen.';
        }
        $account = $request->input('konto');
        if (! is_string($account) || ! $this->active($account)) {
            return 'Zu dieser Kennung gibt es kein aktives Konto der Verwaltung.';
        }
        $request->merge(['konto' => strtolower($account)]);

        return null;
    }
}
