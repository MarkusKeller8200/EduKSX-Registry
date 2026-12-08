<?php

namespace App\Http\Controllers\Auth;

use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\HomeRoute;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zweiter Schritt der Anmeldung (TOTP-Pflicht, Entscheid U6): Code abfragen bzw. beim ersten Anmelden einrichten.
 * Angemeldet wird erst nach dem richtigen Code; die Sitzung trägt dann TwoFactor::SESSION_CONFIRMED.
 */
class TwoFactorController extends Controller
{
    private const ATTEMPTS = 5;

    private const ACCOUNT_ATTEMPTS = 10;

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
    public function cancel(Request $request): RedirectResponse
    {
        $this->twoFactor->forgetPending($request);

        return redirect()->route('login');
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
        $key = $this->throttleKey($request, $user);
        $accountKey = 'registry-2fa-account:'.$user->id;
        if (RateLimiter::tooManyAttempts($accountKey, self::ACCOUNT_ATTEMPTS)) {
            $key = $accountKey;
        }
        if (RateLimiter::tooManyAttempts($key, $key === $accountKey ? self::ACCOUNT_ATTEMPTS : self::ATTEMPTS)) {
            LocalLogin::log('login.locked', $user->organization_id, new Actor('user', $user->id), ['step' => 'totp']);

            throw ValidationException::withMessages(['code' => 'Zu viele Versuche. Bitte in '.RateLimiter::availableIn($key).' Sekunden nochmals.']);
        }
    }

    private function failed(Request $request, User $user, string $message = 'Der Code stimmt nicht.'): never
    {
        RateLimiter::hit($this->throttleKey($request, $user), 60);
        // zusätzlich je Konto über alle Adressen: 10 Fehlversuche in 15 Minuten
        RateLimiter::hit('registry-2fa-account:'.$user->id, 900);
        LocalLogin::log('login.failed', $user->organization_id, new Actor('user', $user->id), ['step' => 'totp']);

        throw ValidationException::withMessages(['code' => $message]);
    }

    private function signIn(Request $request, User $user): RedirectResponse
    {
        RateLimiter::clear($this->throttleKey($request, $user));
        RateLimiter::clear('registry-2fa-account:'.$user->id);
        $this->twoFactor->forgetPending($request);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(TwoFactor::SESSION_CONFIRMED, now()->getTimestamp());
        $user->forceFill(['last_login_on' => today()])->save();
        LocalLogin::log('login.succeeded', $user->organization_id, new Actor('user', $user->id));

        return redirect()->intended(HomeRoute::for($user));
    }

    private function throttleKey(Request $request, User $user): string
    {
        return 'registry-2fa:'.$user->id.'|'.$request->ip();
    }
}
