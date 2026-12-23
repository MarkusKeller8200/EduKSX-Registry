<?php

namespace App\Http\Controllers;

use App\Access\EmergencyAccounts;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentStatus;
use App\Auth\TwoFactor;
use App\Models\User;
use EduKSX\Core\Federation\AuthMode;
use EduKSX\Core\Federation\Discovery;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\Jwks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Einzige Seite der Notfallkonten (#432 R21): Anmeldemodus und Zustand der Anbindung an EduKSX-Ident, ohne Zahlen, Namen
 * und Adressen. Umschalten kommt mit #28.
 */
final class EmergencyController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $this->account($request);
        $allowed = $this->allowed($request, $user);

        return Inertia::render('notfall', [
            'allowed' => $allowed,
            'local' => $allowed ? AuthMode::current() === 'local' : null,
            'checks' => $allowed ? IdentStatus::connection() : [],
            'reachable' => $request->session()->get('ident_reachable'),
        ]);
    }

    public function check(Request $request): RedirectResponse
    {
        abort_unless($this->allowed($request, $this->account($request)), 403);

        return redirect()->route('emergency.show')->with('ident_reachable', self::reachable());
    }

    /** Antwortet Ident und liefert es brauchbare Schlüssel? Einzelheiten nur im Fehlerprotokoll. */
    private static function reachable(): bool
    {
        try {
            $provider = Federation::enabled() ? Federation::provider(IdentLogin::PROVIDER) : null;
            if ($provider === null) {
                return false;
            }
            Discovery::forget($provider);

            return Jwks::usable($provider, Discovery::metadata($provider)) > 0;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function allowed(Request $request, User $user): bool
    {
        return EmergencyAccounts::allows($request, $user, TwoFactor::freshUntil($request, 0));
    }

    private function account(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isEmergency(), 404);

        return $user;
    }
}
