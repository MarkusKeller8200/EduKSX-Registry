<?php

namespace App\Auth;

use App\Access\AccountLog;
use App\Access\Ident\IdentLogin;
use App\Access\Ident\IdentRoles;
use App\Models\User;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Auth\RecoveryCodes;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use LogicException;

/**
 * Zweiter Faktor der lokalen Konten (Entscheid U6, TOTP-Pflicht) mit den Bausteinen von eduksx/core: einrichten,
 * bestätigen, prüfen (Code aus der App oder Wiederherstellungscode). Muster wie EduKSX-Glossary (App\Glossary\TwoFactor).
 */
final class TwoFactor
{
    /** Sitzung: zweiter Faktor in dieser Sitzung bestätigt (Middleware EnsureTwoFactorConfirmed). */
    public const SESSION_CONFIRMED = 'auth.two_factor_confirmed_at';

    /** Sitzung: letzte frische Bestätigung mit dem zweiten Faktor vor heiklen Aktionen (Auflage 85, Middleware). */
    public const SESSION_STEP_UP = 'auth.two_factor_step_up_at';

    /** Frist der frischen Bestätigung (KONZEPT-ADMIN AD8): heikle Aktionen 10 Minuten, mit `$extended` 60 Minuten (#590). */
    public static function minutes(bool $extended = false): int
    {
        $minutes = max(1, (int) config('registry.accounts.step_up_minutes', 10));

        return $extended ? max($minutes, (int) config('registry.accounts.step_up_extended_minutes', 60)) : $minutes;
    }

    /** Zeitpunkt, der für keine Aktion mehr als frisch gilt (Testmodus, Demo: Bestätigung nicht übernehmen, Auflage 112). */
    public static function staleAt(): int
    {
        return now()->subMinutes(self::minutes(extended: true) + 1)->getTimestamp();
    }

    /** Sitzung: letzte frische Bestätigung (Anmeldung oder Step-up) noch höchstens so alt? */
    public static function isFresh(Request $request, int $minutes): bool
    {
        $at = self::confirmedAt($request);

        return $at > 0 && now()->getTimestamp() - $at <= $minutes * 60;
    }

    /** Zeitpunkt (Unix), bis zu dem die Bestätigung frisch bleibt; 0 = keine Bestätigung (Sammellauf #116, Auflage 278). */
    public static function freshUntil(Request $request, int $minutes): int
    {
        $at = self::confirmedAt($request);

        return $at > 0 ? $at + $minutes * 60 : 0;
    }

    /** In einer Sitzung über Ident zählt nur die Bestätigung dort, die der Core geprüft hat (#432 R10); 0 = keine. */
    private static function confirmedAt(Request $request): int
    {
        $session = $request->session();

        return IdentRoles::session($request) ? (int) $session->get(StepUp::SESSION, 0)
            : max((int) $session->get(self::SESSION_CONFIRMED, 0), (int) $session->get(self::SESSION_STEP_UP, 0));
    }

    /** Ist in dieser Sitzung ein zweiter Faktor belegt: der eigene, in einer Sitzung über Ident der dortige? */
    public static function proven(Request $request): bool
    {
        return IdentRoles::session($request) ? Federation::providerFactor($request) : $request->session()->has(self::SESSION_CONFIRMED);
    }

    /** Zeitpunkt der eigenen Bestätigung für den Core übernehmen, unverändert: Er prüft die Frische mit seiner Frist selbst. */
    public static function shareWithCore(Request $request): void
    {
        $request->session()->put(StepUp::SESSION, self::freshUntil($request, 0));
    }

    /** Sitzung: Passwort richtig, zweiter Schritt offen (Konto-ID und Zeitpunkt). */
    public const SESSION_PENDING_ID = 'login.id';

    public const SESSION_PENDING_AT = 'login.at';

    /** Höchstens so lange gilt der erste Schritt (Sekunden). */
    public const PENDING_SECONDS = 600;

    /** Neuen, noch unbestätigten Schlüssel erzeugen (ersetzt einen früheren unbestätigten). */
    public function start(User $user): string
    {
        if ($user->isEmergency()) {
            throw new LogicException('Den zweiten Faktor eines Notfallkontos setzt nur eduksx:notfallkonto.');
        }
        if (AccountManagement::mustUseLink($user->id)) {
            throw new LogicException('Nach dem Zurücksetzen entsteht der zweite Faktor nur über den Link.');
        }
        $secret = Totp::secret();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->save();

        return $secret;
    }

    /**
     * Ersten Code prüfen und bestätigen; gibt die Wiederherstellungscodes im Klartext zurück (nur dieses eine Mal).
     *
     * @return list<string>|null null = Code falsch
     */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || ! $this->verifyTotp($user, $code)) {
            return null;
        }

        return $this->enable($user);
    }

    /**
     * Neuer Faktor über den Link nach dem Zurücksetzen (#532); der Aufrufer hat Link, Passwort oder Code und den Code der App geprüft.
     *
     * @return list<string> Wiederherstellungscodes, nur dieses eine Mal
     */
    public function replace(User $user, #[\SensitiveParameter] string $secret, int $step): array
    {
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_last_step' => $step]);

        return $this->enable($user);
    }

    /** @return list<string> */
    private function enable(User $user): array
    {
        ['plain' => $plain, 'hashes' => $hashes] = RecoveryCodes::generate();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $hashes])->save();
        AccountLog::log('mfa.enabled', $user->organization_id, new Actor('user', $user->id), ['user_id' => $user->id]);

        return $plain;
    }

    /** Code aus der App oder Wiederherstellungscode prüfen (Wiederherstellungscode wird verbraucht). */
    public function check(User $user, string $code): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }
        if ($this->verifyTotp($user, $code)) {
            return true;
        }
        $remaining = RecoveryCodes::use($code, $user->two_factor_recovery_codes ?? []);
        if ($remaining === null) {
            return false;
        }
        $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();
        AccountLog::log('mfa.recovery_used', $user->organization_id, new Actor('user', $user->id), ['user_id' => $user->id, 'remaining' => count($remaining)]);

        return true;
    }

    /** Konto aus dem ersten Schritt der Anmeldung (Passwort richtig), sonst null. */
    public function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get(self::SESSION_PENDING_ID);
        $at = (int) $request->session()->get(self::SESSION_PENDING_AT, 0);
        if (! is_string($id) || now()->getTimestamp() - $at > self::PENDING_SECONDS) {
            $this->forgetPending($request);

            return null;
        }
        $user = User::query()->find($id);
        // über EduKSX-Ident begonnen (#430): die Verknüpfung muss noch gelten, und Ident allein richtet nie einen Faktor ein
        if ($user === null || ! $user->mayEnter() || $user->isIdentOnly() || AccountManagement::mustUseLink($user->id) || (IdentLogin::awaiting($request) && ! IdentLogin::accepts($user))) {
            $this->forgetPending($request);
            IdentLogin::forget($request);

            return null;
        }

        return $user;
    }

    public function forgetPending(Request $request): void
    {
        $request->session()->forget([self::SESSION_PENDING_ID, self::SESSION_PENDING_AT]);
    }

    private function verifyTotp(User $user, string $code): bool
    {
        $step = Totp::verify((string) $user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step === null) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }
}
