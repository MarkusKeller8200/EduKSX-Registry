<?php

namespace App\Access\Ident;

use App\Access\PrimaryStaff;
use App\Access\RoleModel;
use App\Models\User;
use App\Support\HomeRoute;
use App\Transition\Delivery\MunicipalityDeliveries;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\FederatedLogin;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\ModuleAssignment;
use EduKSX\Core\Http\Controllers\FederationController;
use EduKSX\Core\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anmeldung mit EduKSX-Ident (#430, docs/plan/PLAN-430-IDENT-ANBINDUNG-2026-12.md). Ablauf, Prüfung des ID-Tokens und
 * Verknüpfung führt eduksx/core (Federation); hier stehen Schalter, Zustand der Sitzung und Abmelden.
 */
final class IdentLogin
{
    /** Schlüssel des Anbieters in `eduksx.federation.providers` */
    public const PROVIDER = 'ident';

    /** Anmeldung mit Ident wartet auf den eigenen zweiten Faktor */
    private const SESSION_PENDING = 'ident.pending';

    /** Adresse der Abmeldung bei Ident für die Seite «Abgemeldet» (#461), ohne Angaben zur Person */
    public const SESSION_SIGNED_OUT = 'ident.signed_out';

    /** Eingeschaltet und gültig eingerichtet? Eine ungültige Einrichtung blendet den Weg aus (IdentStatus nennt den Grund). */
    public static function enabled(): bool
    {
        if (! Federation::enabled() || ! self::hasSecret()) {
            return false;
        }
        try {
            return Federation::provider(self::PROVIDER) !== null;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** Ohne Client-Geheimnis scheitert die Anmeldung erst nach dem Weg über Ident; darum kein Knopf. */
    public static function hasSecret(): bool
    {
        return (string) app(Settings::class)->get('federation.'.self::PROVIDER.'.client_secret') !== '';
    }

    /**
     * Abschluss nach geprüfter Identität (Federation::completeUsing). Eine angemeldete Sitzung wechselt nie das Konto und
     * verknüpft nie; ohne Anmeldung gilt der Ablauf des Core. Die Angaben zur Person gehen unverändert dorthin.
     *
     * @param  array<string, ?string>  $profile
     */
    public static function complete(Request $request, Identity $identity, #[\SensitiveParameter] array $profile = [], ?ModuleAssignment $assignment = null): Response
    {
        $user = $request->user();
        if ($user instanceof User) {
            return redirect(HomeRoute::for($user))->with('status', 'Sie sind schon angemeldet. Zum Wechseln zuerst abmelden.');
        }
        IdentRoles::assertLogin($identity);
        IdentReturn::unlock($identity, $assignment);

        $response = FederatedLogin::complete($request, $identity, Federation::accounts() ?? throw FederationFailed::because('not_configured'), $profile, $assignment);
        $user = $request->user();
        if ($user instanceof User) {
            IdentReturn::arrived($user, $assignment);
        }

        return $response;
    }

    /**
     * Darf sich dieses Konto über Ident anmelden? Nur aktive Konten mit eingerichtetem zweitem Faktor:
     * Ident allein richtet nie einen neuen Faktor ein (Auflage 1299). Ein Konto ohne eigenes Passwort gilt nur, solange Ident den Faktor belegt (#432 C2 N5). Konten der
     * Primar-Verwaltung nur, wenn die Sek sie bestätigt hat und ihre Gemeinde besteht (#433 P1), mit echten Daten noch nicht (Auflage 1402).
     */
    public static function eligible(User $user): bool
    {
        // nach dem Zurückspielen einer Sicherung erst, wenn ein Abgleich gelungen ist (KONZEPT-BESTANDSABGLEICH §4.2)
        return $user->mayEnter() && ! IdentReconciliation::restorePending() && ! $user->isEmergency() && ! AccountManagement::mustUseLink($user->id) && ($user->isIdentOnly() ? IdentRoles::enabled() : $user->hasTwoFactor()) && ! $user->is_test_persona
            && (! $user->isPrimaryOffice() || (RoleModel::withoutRealData() && MunicipalityDeliveries::municipalityOf($user) !== null && ! PrimaryStaff::isPending($user)));
    }

    /** Wie {@see eligible()}, und die Verknüpfung besteht noch (Prüfung beim Code-Schritt, Auflage 1302). */
    public static function accepts(User $user): bool
    {
        return self::eligible($user) && IdentityLinks::isLinked($user->id);
    }

    /** Der eigene zweite Faktor steht noch aus: Core hat `login.succeeded` geschrieben, angemeldet ist noch niemand. */
    public static function awaitSecondFactor(Request $request): void
    {
        $request->session()->put(self::SESSION_PENDING, true);
    }

    public static function awaiting(Request $request): bool
    {
        return $request->session()->get(self::SESSION_PENDING) === true;
    }

    /** Zweiter Faktor bestätigt: War es eine Anmeldung mit Ident? Eine offene Verknüpfung verfällt. */
    public static function completed(Request $request): bool
    {
        $request->session()->forget(FederatedLogin::SESSION);

        return $request->session()->pull(self::SESSION_PENDING) === true;
    }

    /**
     * Code-Abfrage abgebrochen: festhalten. Nach einer Anmeldung mit Ident auch dort abmelden, sonst führt der Knopf auf
     * einem geteilten Gerät wieder zum vorigen Konto.
     *
     * @return Response|null null = keine Anmeldung mit Ident
     */
    public static function aborted(Request $request, ?User $user, bool $viaIdent): ?Response
    {
        if (! $viaIdent) {
            self::forget($request);

            return null;
        }
        if ($user !== null) {
            LocalLogin::log('login.failed', $user->organization_id, new Actor('user', $user->id), ['step' => 'totp', 'provider' => self::PROVIDER, 'aborted' => true]);
        }

        $request->session()->put(Federation::SESSION_PROVIDER, self::PROVIDER);

        return self::enabled() ? self::logout($request) : null;
    }

    /**
     * Zustand einer Anmeldung mit Ident aus der Sitzung nehmen: vor jeder anderen Anmeldung, damit das Abmelden nicht zu
     * Ident führt und eine offene Verknüpfung nicht im nächsten Konto landet. Bei Ident bleibt die Person womöglich angemeldet:
     * Mit Rollen aus Ident verlangt die nächste Anmeldung dort darum die Angaben neu (Auflage 1501).
     */
    public static function forget(Request $request): void
    {
        if (self::session($request) && config('eduksx.federation.providers.'.self::PROVIDER.'.kind') === 'ident') {
            $request->session()->put(Federation::SESSION_REAUTHENTICATE, self::PROVIDER);
        }
        $request->session()->forget([Federation::SESSION_PROVIDER, Federation::SESSION_FACTOR, FederatedLogin::SESSION, FederatedSessions::SESSION, self::SESSION_PENDING]);
    }

    /** Ist die laufende Sitzung über Ident angemeldet? */
    public static function session(Request $request): bool
    {
        return $request->session()->get(Federation::SESSION_PROVIDER) === self::PROVIDER;
    }

    /**
     * Abmelden: Core beendet die Sitzung der Registry, danach folgt die Abmeldung bei Ident (auch bei Aufrufen von
     * Inertia). Antwortet Ident nicht, liefert der Core eine Seite statt einer Weiterleitung; dann folgt die eigene Seite
     * mit dem Link zur Abmeldung bei Ident (#461).
     */
    public static function logout(Request $request): Response
    {
        $response = app(FederationController::class)->logout($request);
        Inertia::clearHistory();   // wirkt mit der nächsten Seite der Registry nach dem Rückweg (Auflage 1407)

        $location = $response->headers->get('Location');
        if ($location === null) {
            $view = $response instanceof HttpResponse ? $response->getOriginalContent() : null;
            $request->session()->flash(self::SESSION_SIGNED_OUT, $view instanceof View ? $view->getData()['continue'] ?? '' : '');
            $response = redirect()->route('ident.signed-out');
            $location = $response->getTargetUrl();
        }

        return $request->header('X-Inertia') !== null ? Inertia::location($location) : $response;
    }
}
