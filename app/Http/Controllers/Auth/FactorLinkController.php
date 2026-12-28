<?php

namespace App\Http\Controllers\Auth;

use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Auth\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zweiten Faktor nach dem Zurücksetzen neu einrichten (#532, KONZEPT-ANMELDUNG ZF5 und PP6): einmaliger Link aus der Mail des Core
 * zusammen mit dem Passwort oder dem persönlich übergebenen Code. Die Seite nennt nie das Konto. Zuerst wird der Code aus der App
 * geprüft, dann erst der Link verbraucht.
 */
class FactorLinkController extends Controller
{
    /** Sitzung: neuer Schlüssel, bis die Person ihn bestätigt, zusammen mit dem Hash des Links */
    private const SESSION = 'auth.factor_link';

    public function __construct(private readonly AccountManagement $management) {}

    public function show(Request $request, string $token): Response
    {
        $link = $this->management->inspect($token);
        if ($link === null) {
            $request->session()->forget(self::SESSION);

            return Inertia::render('auth/zweiter-faktor', ['needs' => null]);
        }
        $secret = $this->secret($request, $token);
        if ($secret === null) {
            $secret = Totp::secret();
            $request->session()->put(self::SESSION, ['link' => hash('sha256', $token), 'secret' => encrypt($secret)]);
        }

        return Inertia::render('auth/zweiter-faktor', [
            'needs' => $link['needs'],
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'uri' => Totp::uri($secret, 'Verwaltung'),
        ]);
    }

    public function store(Request $request, string $token, TwoFactor $twoFactor): RedirectResponse
    {
        $data = $request->validate([
            'secret' => ['required', 'string', 'max:'.PasswordRules::MAX],
            'code' => ['required', 'string', 'max:20'],
        ], ['secret.required' => 'Bitte ausfüllen.', 'code.required' => 'Bitte den Code aus der App eingeben.']);
        $secret = $this->secret($request, $token);
        if ($secret === null || $this->management->inspect($token) === null) {
            return redirect()->route('factor-link.show', $token);
        }
        $step = Totp::verify($secret, (string) $data['code'], null);
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'Der Code stimmt nicht. Uhrzeit des Handys prüfen und den aktuellen Code eingeben.']);
        }
        $codes = [];
        $this->management->completeReset($token, (string) $data['secret'], function (string $accountId) use ($twoFactor, $secret, $step, &$codes): void {
            $codes = $twoFactor->replace(User::query()->lockForUpdate()->findOrFail($accountId), $secret, $step);
        });
        $request->session()->forget(self::SESSION);
        $request->session()->regenerate(true);   // der bisherige Datensatz gilt nicht weiter (Auflage 2178)

        return redirect()->route('factor-link.codes')->with('recovery_codes', $codes);
    }

    /** Wiederherstellungscodes einmal anzeigen, danach zur Anmeldung. */
    public function codes(Request $request): Response|RedirectResponse
    {
        $codes = $request->session()->get('recovery_codes');
        if (! is_array($codes) || $codes === []) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/recovery-codes', ['codes' => array_values(array_filter($codes, is_string(...))), 'next' => route('login', absolute: false)]);
    }

    private function secret(Request $request, string $token): ?string
    {
        $stored = $request->session()->get(self::SESSION);

        return is_array($stored) && hash_equals((string) ($stored['link'] ?? ''), hash('sha256', $token)) ? (string) decrypt($stored['secret']) : null;
    }
}
