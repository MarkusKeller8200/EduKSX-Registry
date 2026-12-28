<?php

namespace App\Http\Controllers\Auth;

use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentReplacement;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Access\RoleModel;
use App\Escola\EscolaSession;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdentLogin;
use App\Models\User;
use EduKSX\Core\Access\IdentClaims;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\FederatedLogin;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Eigene Verknüpfung mit EduKSX-Ident (#430): ansehen und lösen. Anmeldung, Rückkehr und Bestätigung sind Routen von
 * eduksx/core. Lösen geht auch bei ausgeschalteter Anbindung; das Passwort bleibt immer als Anmeldung.
 */
class IdentController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $this->account($request);
        abort_unless(IdentLinks::visible($user), 404);

        return Inertia::render('konto/ident', ['enabled' => IdentLogin::enabled(), 'links' => IdentLinks::of($user), 'state' => IdentLinks::state($user), 'decision' => IdentReplacement::decision($user), 'awaitedUntil' => IdentReplacement::awaitedUntil($user), 'identityBlockedUntil' => IdentLinks::identityBlockedUntil($user), 'rolesFromIdent' => IdentRoles::enabled() || IdentRoles::broken(), 'dormant' => IdentLinks::dormant($user), 'identOnlySince' => $user->ident_only_at?->toDateString(), 'loginDueOn' => $user->ident_login_due_on?->toDateString(), 'holdOnlyOn' => IdentRoles::leads() ? $user->ident_hold_only_on?->toDateString() : null,
            // Auskunft: Öffnungen von Hand seit der letzten passenden Anmeldung (1472, #484)
            'reopenings' => IdentReturn::hasTraces($user) ? ['count' => $user->ident_reopened_count ?? 0, 'last' => $user->ident_last_reopening, 'reviewed' => $user->ident_reviewed_reopening, 'paused_days' => $user->ident_login_paused_days, 'led' => IdentRoles::leads()] : null,
            // die Sperre nach 12 Monaten kann vor der Frist kommen, ausser nach dem letzten Öffnen von Hand (1471, 1472)
            'endsSooner' => $user->ident_login_due_on !== null && ! $user->ident_last_reopening && IdentReturn::idleBy($user, $user->ident_login_due_on->toImmutable())]);
    }

    public function unlink(Request $request, EscolaSession $escola): SymfonyResponse
    {
        $user = $this->account($request);
        if ($user->isIdentOnly()) {
            throw ValidationException::withMessages(['ident' => IdentLinks::ONLY_LOGIN]);
        }
        $viaIdent = IdentLogin::session($request);
        abort_unless(IdentLinks::dissolve($user, new Actor('user', $user->id), $viaIdent ? null : $request->session()->getId()), 404);
        if ($viaIdent) {
            // die laufende Sitzung stammt aus der gelösten Verknüpfung (KONZEPT-ANMELDUNG §4a, VK5)
            $escola->end($request, 'registry_logout');
            $response = IdentLogin::logout($request);
            if (! $request->session()->has('status')) {
                $request->session()->flash('status', 'Verknüpfung mit EduKSX-Ident gelöst. Sie sind abgemeldet.');
            }

            return $response;
        }

        // ohne Verknüpfung und Anbindung gibt es die Seite nicht mehr
        return (IdentLinks::visible($user) ? redirect()->route('ident.show') : redirect()->route('start'))
            ->with('status', 'Verknüpfung mit EduKSX-Ident gelöst.');
    }

    /** Grund, weshalb die Rechte fehlen, mit dem Weg zur Anmeldung ({@see RequireIdentLogin}). */
    public function required(Request $request): Response|RedirectResponse
    {
        $reason = RequireIdentLogin::reason($request) ?? (RoleModel::unreleased($this->account($request)) ? 'unreleased' : null);

        return $reason === null ? redirect()->route('login.target')
            : Inertia::render('auth/ident-noetig', ['reason' => $reason, 'available' => IdentRoles::loginOpen(), 'teacher' => $this->account($request)->isTransitionTeacher()]);
    }

    /** Zur Anmeldung bei Ident wechseln: Die laufende Sitzung endet zuerst, eine angemeldete Sitzung wechselt nie die Quelle. */
    public function switch(Request $request, EscolaSession $escola): SymfonyResponse
    {
        $user = $this->account($request);
        abort_unless(IdentRoles::loginOpen() && RequireIdentLogin::reason($request) !== null, 404);
        $escola->end($request, 'registry_logout');
        IdentClaims::forget($request);
        Auth::guard('web')->logout();
        Federation::invalidate($request->session());   // Vermerk bleibt: Ident fragt neu (#533)
        Inertia::clearHistory();   // wirkt mit der nächsten Seite der Registry: Bei Ident kann sich eine andere Person anmelden (#492)
        LocalLogin::log('session.logout', $user->organization_id, new Actor('user', $user->id));

        return Inertia::location(route('eduksx.federation.redirect', ['provider' => IdentLogin::PROVIDER]));
    }

    /** Auf der Bestätigungsseite abbrechen: nichts verknüpfen und bei Ident abmelden (geteiltes Gerät). */
    public function abort(Request $request): SymfonyResponse
    {
        if (FederatedLogin::pending($request) === null) {
            return redirect()->route('login');
        }
        $request->session()->put(Federation::SESSION_PROVIDER, IdentLogin::PROVIDER);

        return IdentLogin::logout($request);
    }

    /** In der Registry abgemeldet, bei Ident vielleicht noch angemeldet (#461). Der Link gilt, solange die Person hier bleibt. */
    public function signedOut(Request $request): Response|RedirectResponse
    {
        $continue = $request->session()->get(IdentLogin::SESSION_SIGNED_OUT);
        if (! is_string($continue)) {
            return redirect()->route('login');
        }
        $request->session()->keep([IdentLogin::SESSION_SIGNED_OUT]);

        return Inertia::render('auth/ident-abgemeldet', ['continueUrl' => $continue !== '' ? $continue : null]);
    }

    private function account(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : abort(403);
    }
}
