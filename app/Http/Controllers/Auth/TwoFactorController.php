<?php

namespace App\Http\Controllers\Auth;

use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Auth\TwoFactor;
use App\Auth\TwoFactorThrottle;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\HomeRoute;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\AuthMode;
use EduKSX\Core\Federation\EmergencyAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Zweiter Schritt der Anmeldung (TOTP-Pflicht, Entscheid U6): Code abfragen bzw. beim ersten Anmelden einrichten.
 * Angemeldet wird erst nach dem richtigen Code; die Sitzung trägt dann TwoFactor::SESSION_CONFIRMED.
 */
class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactor $twoFactor) {}

    /** Code aus der App oder Wiederherstellungscode eingeben. */
    public function challenge(Request $request): Response|RedirectResponse
    {
        $user = $this->twoFactor->pendingUser($request);
        if ($user === null || ! $user->hasTwoFactor()) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/two-factor-challenge', ['account' => $user->email]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->twoFactor->pendingUser($request);
        if ($user === null || ! $user->hasTwoFactor()) {
            return redirect()->route('login');
        }
        $this->throttle($request, $user);
        if (! $this->twoFactor->check($user, (string) $data['code'])) {
            $this->failed($request, $user);
        }

        return $this->signIn($request, $user);
    }

    /** Schritt 2 abbrechen, z. B. um ein anderes Konto zu verwenden. */
    public function cancel(Request $request): SymfonyResponse
    {
        // zuerst lesen: pendingUser() vergisst Ident, wenn das Konto inzwischen gesperrt ist
        $viaIdent = IdentLogin::awaiting($request);
        $user = $this->twoFactor->pendingUser($request);
        $this->twoFactor->forgetPending($request);

        return IdentLogin::aborted($request, $user, $viaIdent) ?? redirect()->route('login');
    }

    /** Einrichtung beim ersten Anmelden: Schlüssel anzeigen (Passwort war richtig). */
    public function setup(Request $request): Response|RedirectResponse
    {
        $user = $this->twoFactor->pendingUser($request);
        if ($user === null) {
            return redirect()->route('login');
        }
        if ($user->hasTwoFactor()) {
            return redirect()->route('login.code');
        }
        $secret = $user->two_factor_secret ?? $this->twoFactor->start($user);

        return Inertia::render('auth/two-factor-setup', [
            'account' => $user->email,
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'uri' => Totp::uri($secret, $user->email),
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->twoFactor->pendingUser($request);
        if ($user === null || $user->hasTwoFactor()) {
            return redirect()->route('login');
        }
        $this->throttle($request, $user);
        $codes = $this->twoFactor->confirm($user, (string) $data['code']);
        if ($codes === null) {
            $this->failed($request, $user, 'Der Code stimmt nicht. Uhrzeit des Handys prüfen und den aktuellen Code eingeben.');
        }

        $this->signIn($request, $user);

        return redirect()->route('two-factor.codes')->with('recovery_codes', $codes);
    }

    /** Wiederherstellungscodes einmal anzeigen (direkt nach der Einrichtung). */
    public function codes(Request $request): Response|RedirectResponse
    {
        $codes = $request->session()->get('recovery_codes');
        if (! is_array($codes) || $codes === []) {
            return redirect(HomeRoute::for($request->user() instanceof User ? $request->user() : null));
        }

        return Inertia::render('auth/recovery-codes', [
            'codes' => array_values(array_filter($codes, 'is_string')),
            'next' => HomeRoute::for($request->user() instanceof User ? $request->user() : null),
        ]);
    }

    private function throttle(Request $request, User $user): void
    {
        $wait = TwoFactorThrottle::blockedFor($user, $request->ip());
        if ($wait > 0) {
            LocalLogin::log('login.locked', $user->organization_id, new Actor('user', $user->id), ['step' => 'totp']);

            throw ValidationException::withMessages(['code' => "Zu viele Versuche. Bitte in {$wait} Sekunden nochmals."]);
        }
    }

    private function failed(Request $request, User $user, string $message = 'Der Code stimmt nicht.'): never
    {
        TwoFactorThrottle::hit($user, $request->ip());
        LocalLogin::log('login.failed', $user->organization_id, new Actor('user', $user->id), ['step' => 'totp']);
        if ($user->isEmergency()) {
            EmergencyAccess::codeFailed($user);
        }

        throw ValidationException::withMessages(['code' => $message]);
    }

    private function signIn(Request $request, User $user): RedirectResponse
    {
        TwoFactorThrottle::clear($user, $request->ip());
        $this->twoFactor->forgetPending($request);
        Auth::login($user);
        $request->session()->regenerate(true);   // der bisherige Datensatz gilt nicht weiter (Auflage 2178)
        $request->session()->put(TwoFactor::SESSION_CONFIRMED, now()->getTimestamp());
        IdentReturn::loggedIn($user);
        // über EduKSX-Ident hat der Core `login.succeeded` schon geschrieben; hier folgt der Abschluss (#430)
        LocalLogin::log(IdentLogin::completed($request) ? 'login.second_factor' : 'login.succeeded', $user->organization_id, new Actor('user', $user->id));

        if ($user->isEmergency()) {
            AuthMode::localLoginSucceeded($user);   // Eintrag und Meldung zum Notfallkonto (NK4, NK5)

            return redirect()->route('emergency.show');   // nie eine zuvor aufgerufene Adresse
        }
        if (IdentRoles::enabled()) {
            AuthMode::localLoginSucceeded($user);   // hält fest, wenn sich ein verknüpftes Konto lokal anmeldet (#432 R18)
        }

        return redirect()->intended(HomeRoute::for($user));
    }
}
