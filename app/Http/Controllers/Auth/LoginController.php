<?php

namespace App\Http\Controllers\Auth;

use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentRoles;
use App\Auth\TwoFactor;
use App\Escola\EscolaSession;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\LoginThrottle;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Anmeldung der Verwaltung Sek mit lokalem Konto (Entscheid U6): Schritt 1 Passwort, Schritt 2 TOTP bzw. beim ersten
 * Mal die Einrichtung (TwoFactorController). Versuche begrenzt (LoginThrottle), Texte generisch, Ereignisse im
 * Sicherheitsprotokoll (nur IDs). Keine Registrierung und kein Zurücksetzen per Mail: Konten per registry:konto-anlegen.
 */
class LoginController extends Controller
{
    public function create(Request $request): Response
    {
        $failure = $request->session()->get(Federation::FAILURE);
        Inertia::clearHistory();   // auch wenn die Sitzung von aussen endete, z. B. durch Ident (#434)

        return Inertia::render('auth/login', [
            // Anmeldung mit EduKSX-Ident (#430): Knopf nur, wenn eingeschaltet; nach einem Fehler ein allgemeiner Hinweis
            'ident' => IdentLogin::enabled(),
            'identFailed' => $request->session()->has(Federation::FAILURE),
            // führt Ident die Schule, hilft das eigene Passwort bei einem Ausfall nicht (#432 R21)
            'identLeads' => IdentRoles::leads(),
            // einen Grund nennt der Core erst nach bestätigtem Konto (KONZEPT-ANMELDUNG §4a, VK3)
            'identReason' => is_string($failure) && $failure !== __('eduksx::auth.federation_failed') ? $failure : null,
        ]);
    }

    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:'.PasswordRules::MAX],
        ]);
        $email = Str::lower(trim((string) $data['email']));
        $address = $request->ip();

        $wait = LoginThrottle::blockedFor($email, $address);
        if ($wait > 0) {
            LocalLogin::log('login.locked', Organization::id(), null, ['wait_seconds' => $wait]);

            throw ValidationException::withMessages(['email' => "Zu viele Versuche. Bitte in {$wait} Sekunden nochmals."]);
        }

        $user = User::query()->where('email', $email)->first();
        // auch ohne Konto ein Hash-Vergleich, damit die Antwortzeit nichts über Konten verrät
        $passwordOk = Hash::check((string) $data['password'], $user->password ?? self::dummyHash());
        if ($user !== null && $passwordOk && $user->isActive() && $user->isUnconfirmed()) {
            // richtiges Startpasswort (#593): Grund nennen; ohne Bestätigung keine Anmeldung. Zählt als Versuch wie jeder andere
            LoginThrottle::hit($email, $address, $user->id);
            LocalLogin::log('login.failed', Organization::id(), new Actor('user', $user->id), ['step' => 'unconfirmed']);

            throw ValidationException::withMessages(['email' => 'Bitte zuerst die E-Mail-Adresse bestätigen: Der Link steht in der E-Mail zu Ihrem Konto. Ist er abgelaufen, sendet ihn die Schulverwaltung erneut.']);
        }
        if ($user === null || ! $passwordOk || ! $user->mayEnter() || $user->isIdentOnly()) {
            LoginThrottle::hit($email, $address, $user?->id);
            LocalLogin::log('login.failed', Organization::id(), $user !== null ? new Actor('user', $user->id) : null, ['step' => 'password']);

            throw ValidationException::withMessages(['email' => 'E-Mail oder Passwort stimmt nicht.']);
        }
        if (AccountManagement::mustUseLink($user->id)) {
            // zweiter Faktor zurückgesetzt (#532): Das Passwort allein öffnet nichts. Zählt als Versuch wie jeder andere
            LoginThrottle::hit($email, $address, $user->id);
            LocalLogin::log('login.failed', Organization::id(), new Actor('user', $user->id), ['step' => 'factor_reset']);

            throw ValidationException::withMessages(['email' => 'Der zweite Faktor wurde zurückgesetzt. Bitte zuerst den Link in der E-Mail dazu öffnen und ihn neu einrichten. Ist der Link abgelaufen, hilft die Schulverwaltung.']);
        }
        LoginThrottle::clear($email, $address);

        $request->session()->regenerate(true);   // der bisherige Datensatz gilt nicht weiter (Auflage 2178)
        IdentLogin::forget($request);   // Reste einer angefangenen Anmeldung mit Ident gelten nicht für diese Sitzung
        $request->session()->put([TwoFactor::SESSION_PENDING_ID => $user->id, TwoFactor::SESSION_PENDING_AT => now()->getTimestamp()]);

        // Zweiter Faktor ist Pflicht: eingerichtet → Code abfragen, sonst zuerst einrichten
        return $user->hasTwoFactor()
            ? redirect()->route('login.code')
            : redirect()->route('two-factor.setup');
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(bin2hex(random_bytes(16)));
    }

    public function destroy(Request $request, EscolaSession $escola): SymfonyResponse
    {
        $user = $request->user();
        // Laufende Escola-Sitzung zuerst bei Escola abmelden (#17, Auflage 156)
        $escola->end($request, 'registry_logout');
        if (IdentLogin::session($request)) {
            return IdentLogin::logout($request);   // danach auch bei EduKSX-Ident abmelden (#430)
        }
        Auth::guard('web')->logout();
        Federation::invalidate($request->session());   // Vermerk bleibt: Ident fragt neu (#533)
        Inertia::clearHistory();   // verschlüsselte Seiten im Verlauf des Browsers unlesbar machen (#433, Auflage 1407)
        if ($user instanceof User) {
            LocalLogin::log('session.logout', $user->organization_id, new Actor('user', $user->id));
        }

        return redirect()->route('login')->with('status', 'Sie sind abgemeldet.');
    }
}
