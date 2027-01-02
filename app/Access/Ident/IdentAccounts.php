<?php

namespace App\Access\Ident;

use App\Access\AccountAdministration;
use App\Access\AccountDeletion;
use App\Access\AccountLog;
use App\Access\EmergencyAccounts as RegistryEmergencyAccounts;
use App\Access\PrimaryAccessEnd;
use App\Access\RoleModel;
use App\Access\RoleRequests;
use App\Approvals\RealDataGate;
use App\Auth\TwoFactor;
use App\Auth\TwoFactorThrottle;
use App\Escola\EscolaSession;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use App\Support\HomeRoute;
use App\Transition\Access\LeadAccounts;
use App\Transition\Access\TeacherAccounts;
use App\Transition\Access\TransitionAccesses;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AssignmentRefused;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\LoginThrottle;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\AccountNotice;
use EduKSX\Core\Federation\AccountResolver;
use EduKSX\Core\Federation\AuthMode;
use EduKSX\Core\Federation\EmergencyAccess;
use EduKSX\Core\Federation\EmergencyAccounts;
use EduKSX\Core\Federation\EndsFederatedSessions;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\ManagesIdentityLinks;
use EduKSX\Core\Federation\ModeAccounts;
use EduKSX\Core\Federation\ModuleAssignment;
use EduKSX\Core\Federation\OffersAccount;
use EduKSX\Core\Federation\RedirectsLinks;
use EduKSX\Core\Federation\RetiresAccounts;
use EduKSX\Core\Federation\WakesMemberships;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Konten der Registry für die Anmeldung über eduksx/core und für Sperren und Löschungen aus EduKSX-Ident (#430).
 * Bestehende Konten verknüpft nur die Person selbst; neue entstehen nur nach dem Hinweis ({@see IdentNewAccounts}).
 */
final class IdentAccounts implements AccountResolver, EmergencyAccounts, EndsFederatedSessions, ManagesIdentityLinks, ModeAccounts, OffersAccount, RedirectsLinks, RetiresAccounts, WakesMemberships
{
    public function find(string $accountId): ?User
    {
        return Str::isUuid($accountId) ? User::query()->find($accountId) : null;
    }

    public function findByLogin(string $login): ?User
    {
        return User::query()->where('email', Str::lower(trim($login)))->first();
    }

    /**
     * Auch Konten, die sich nicht über Ident anmelden dürfen: gleiche Antwort wie bei einem gesperrten Konto. Bei einem Notfallkonto
     * nur die Sperre selbst, sonst meldet der Core es nie als bereit (#531); {@see verifyPassword()} und {@see login()} weisen es ab.
     */
    public function isLocked(Authenticatable $account): bool
    {
        $user = self::user($account);

        return $user->isEmergency() ? ! $user->isActive() : ! IdentLogin::eligible($user);
    }

    public function isEmergency(Authenticatable $account): bool
    {
        return self::user($account)->isEmergency();
    }

    /** Selbstregistrierung gibt es nicht. */
    public function isExternal(Authenticatable $account): bool
    {
        return false;
    }

    /**
     * Immer false, damit niemand auf «Nur noch Ident» umschaltet, bevor die Registry das kann (#28). Ob die Konten bereit
     * sind, sagt {@see RegistryEmergencyAccounts::ready()}.
     */
    public function emergencyAccountsReady(): bool
    {
        return false;
    }

    public function emergencyAccount(int $number): ?User
    {
        return RegistryEmergencyAccounts::find($number);
    }

    /** Nur im neuen Rollenmodell: Sonst hätte das Konto keine Rolle und zeigte nichts an. */
    public function storeEmergencyAccount(int $number, string $login, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $totpSecret, int $totpStep): User
    {
        if (! RoleModel::active()) {
            throw new AssignmentRefused(['Notfallkonten gibt es nur im neuen Rollenmodell (REGISTRY_ACCESS_CORE=ein und umgeschaltet). Nichts gespeichert, die Zugangsdaten gelten nicht.']);
        }
        $user = User::query()->where('emergency_no', $number)->lockForUpdate()->first() ?? new User;
        $user->forceFill([
            'name' => EmergencyAccess::label($number),
            'email' => $login,
            'password' => $password,
            'role' => RegistryEmergencyAccounts::ROLE,
            'emergency_no' => $number,
            'two_factor_secret' => $totpSecret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => null,   // Rückweg ist der Befehl auf dem Server
            'two_factor_last_step' => $totpStep,
            'disabled_at' => null,
        ])->save();
        app(AccountAdministration::class)->endSessions($user);

        return $user;
    }

    public function hasEmergencyCode(Authenticatable $account): bool
    {
        return self::user($account)->hasTwoFactor();
    }

    public function lockEmergencyAccount(Authenticatable $account): void
    {
        $user = self::emergency($account);
        $user->forceFill(['disabled_at' => now()])->save();
        app(AccountAdministration::class)->endSessions($user);
    }

    /** Den Auftrag nennt der Eintrag des Core (`breakglass.removed`). */
    public function removeEmergencyAccount(Authenticatable $account): void
    {
        $user = self::emergency($account);
        if (! AccountDeletion::delete($user, 'emergency_account.deleted', ['number' => $user->emergency_no])) {
            throw new LogicException(AccountDeletion::WAITS);   // der Core nimmt seinen Eintrag «entfernt» zurück (#506)
        }
    }

    public function revokeLocalSessions(Authenticatable $except): void
    {
        throw new LogicException('Umschalten der Anmeldung ist noch nicht gebaut (#28).');
    }

    /** @return list<string> */
    public function activeAccountIds(): iterable
    {
        return array_values(User::query()->whereNull('disabled_at')->pluck('id')->all());
    }

    public function deactivate(string $accountId): void
    {
        throw new LogicException('Umschalten der Anmeldung ist noch nicht gebaut (#28).');
    }

    /** TOTP-Pflicht (Entscheid U6): Verknüpfen verlangt bei jedem Konto den zweiten Faktor. */
    public function isPrivileged(Authenticatable $account): bool
    {
        return true;
    }

    /**
     * Mit den Grenzen der Anmeldeseite (Auflage 1300): Fehlversuche zählen auf beiden Wegen gemeinsam. Ein Notfallkonto wird nie
     * verknüpft (NK2): gleiche Antwort wie bei einem falschen Passwort.
     */
    public function verifyPassword(Authenticatable $account, #[\SensitiveParameter] string $password): bool
    {
        $user = self::user($account);
        $address = request()->ip();
        $ok = Hash::check($password, $user->password);   // immer rechnen, damit die Antwortzeit nichts verrät
        if (LoginThrottle::blockedFor($user->email, $address) > 0) {
            LocalLogin::log('login.locked', $user->organization_id, new Actor('user', $user->id), ['step' => 'ident_link']);

            return false;
        }
        if (! $ok || $user->isEmergency() || $user->isUnconfirmed()) {
            LoginThrottle::hit($user->email, $address, $user->id);

            return false;
        }

        return true;
    }

    public function verifySecondFactor(Authenticatable $account, #[\SensitiveParameter] string $code): bool
    {
        $user = self::user($account);
        $address = request()->ip();
        if (TwoFactorThrottle::blockedFor($user, $address) > 0) {
            LocalLogin::log('login.locked', $user->organization_id, new Actor('user', $user->id), ['step' => 'totp']);

            return false;
        }
        if (! app(TwoFactor::class)->check($user, $code)) {
            TwoFactorThrottle::hit($user, $address);

            return false;
        }

        return true;
    }

    /** Ohne Zuweisung in Ident entsteht nie ein Datensatz (KONZEPT-ANMELDUNG §4, #432). */
    public function provision(Identity $identity): ?Authenticatable
    {
        return null;
    }

    public function accountNotice(Identity $identity, ModuleAssignment $assignment): ?AccountNotice
    {
        // Vorbereitung abgelaufen (#1070): kein neues Konto; es folgt wie sonst die Seite zum Verknüpfen eines bestehenden
        if (RealDataGate::staffBlocked()) {
            return null;
        }

        return $identity->provider === IdentLogin::PROVIDER && $identity->providerFactor ? IdentNewAccounts::notice($assignment) ?? LeadAccounts::notice($assignment) ?? TeacherAccounts::notice($assignment) : null;
    }

    public function provisionWithProfile(Identity $identity, #[\SensitiveParameter] array $profile, ModuleAssignment $assignment): ?Authenticatable
    {
        return $identity->provider === IdentLogin::PROVIDER && $identity->providerFactor && ! RealDataGate::staffBlocked()
            ? (IdentNewAccounts::create($profile, $assignment, IdentityLinks::replacedAccount($identity)) ?? TeacherAccounts::create($profile, $assignment)) : null;
    }

    public function accountProfile(Authenticatable $account): array
    {
        $user = self::user($account);

        return ['email' => $user->email, 'name' => $user->name];
    }

    public function login(Request $request, Authenticatable $account, Identity $identity): Response
    {
        $user = self::user($account);
        if ($user->isEmergency()) {   // nie über Ident, auch nicht mit einer von Hand gesetzten Verknüpfung (NK2)
            throw FederationFailed::because('account_locked');
        }
        if (! $request->routeIs('eduksx.federation.link.confirm') && IdentRoles::enabled()) {
            // Ident hat den zweiten Faktor belegt (IdentRoles::assertLogin). Er gilt nicht als frische Bestätigung in der
            // Registry: Die Anmeldung dort kann älter sein (#432 R9, R10)
            app(TwoFactor::class)->forgetPending($request);
            IdentLogin::completed($request);
            $request->session()->forget([TwoFactor::SESSION_CONFIRMED, TwoFactor::SESSION_STEP_UP]);
            Auth::login($user);
            IdentReturn::loggedIn($user);
            LeadAccounts::loggedIn($request);
            if ($user->isTransitionTeacher()) {
                TeacherAccounts::loggedIn($request);
            }

            // Die Rollen aus dem Token gelten erst ab der nächsten Anfrage: Startziel dort bestimmen
            return redirect()->intended(route('login.target'));
        }
        if (! $request->routeIs('eduksx.federation.link.confirm')) {
            // der eigene zweite Faktor gilt weiter: angemeldet erst nach dem Code (TwoFactorController)
            $request->session()->put([TwoFactor::SESSION_PENDING_ID => $user->id, TwoFactor::SESSION_PENDING_AT => now()->getTimestamp()]);
            IdentLogin::awaitSecondFactor($request);

            return redirect()->route('login.code');
        }
        // zwischen Prüfung und Verknüpfen geändert, z. B. zweiter Faktor zurückgesetzt: gilt wie danach geändert (#442)
        $current = $this->find($user->id);
        if ($current === null || ! IdentLogin::eligible($current) || $current->email !== $user->email || $current->password !== $user->password) {
            if ($current !== null) {
                IdentLinks::dissolve($current);
            }
            throw FederationFailed::because('account_locked');
        }
        // eben mit Passwort und zweitem Faktor verknüpft: der Code wird nicht nochmals verlangt
        LoginThrottle::clear($user->email, $request->ip());
        TwoFactorThrottle::clear($user, $request->ip());
        Mail::to($user->email)->queue(new AccountNoticeMail('ident_linked', $user->name));
        if (IdentRoles::enabled()) {
            // Beim Verknüpfen liegen weder Rollen noch Faktor aus Ident vor: einmal neu über Ident anmelden (#432)
            return redirect()->route('eduksx.federation.redirect', ['provider' => IdentLogin::PROVIDER]);
        }
        Auth::login($user);
        $request->session()->put(TwoFactor::SESSION_CONFIRMED, now()->getTimestamp());
        IdentReturn::loggedIn($user);

        return redirect()->intended(HomeRoute::for($user));
    }

    /** Das eigene Passwort bleibt als Anmeldung; lokale Anmeldungen sperrt die Registry noch nicht (#28). Ohne eines löst niemand direkt (VK5). */
    public function hasOtherLogin(Authenticatable $account, string $provider): bool
    {
        $user = self::user($account);

        // nach dem Rückweg von Ident auch im Modus `mixed`, sobald das Konto ein eigenes Passwort hat (AU4)
        return ! $user->isIdentOnly() && (AuthMode::current() === 'local' || AuthMode::returnsToLocal($user->id));
    }

    public function mayManageLinks(Authenticatable $manager, Authenticatable $account): bool
    {
        return ! self::user($account)->isEmergency() && IdentLinks::managementProblem(self::user($manager), self::user($account)) === null;
    }

    /** Alle Sitzungen: Gespeichert ist nicht erkennbar, welche über Ident begonnen haben. */
    public function endingLink(string $accountId, string $provider): void
    {
        app(AccountAdministration::class)->endSessions($this->find($accountId) ?? throw new LogicException('Konto nicht gefunden.'));
    }

    public function linkChanged(Authenticatable $account, string $provider, string $change): void
    {
        match ($change) {
            'released', 'unlinked' => IdentLinks::notify(self::user($account), $change),
            'new_account', 'corrected', 'target' => IdentReplacement::notify(self::user($account), $change),
            // gelöste Konten haben ein eigenes Passwort: Die Person bestätigt selbst
            default => throw new LogicException('Bestätigen durch die Administration bietet die Registry nicht an (#477).'),
        };
    }

    public function retireAccount(string $accountId): void
    {
        IdentReplacement::retire($accountId);
    }

    public function mayRedirectLink(Authenticatable $previous, Authenticatable $target): bool
    {
        return IdentReplacement::allowed(self::user($previous), self::user($target));
    }

    /** `ident.user.disabled`: sperren wie in der Administration; ohne Rollenmodell aus dem Core bleibt das letzte Konto der Administration. */
    public function lock(string $accountId): void
    {
        if (! self::block($accountId)) {
            self::hold($accountId, IdentHeld::LOCK);
        }
    }

    /**
     * `ident.user.deleted`: sperren und die Löschung zurückhalten (Auflage 1295). Endgültig löschen würde Nachweise zu
     * Freigaben anderer Personen leeren; darüber entscheidet die Schule. Der Fehler ist nötig, weil der Core sonst
     * Verknüpfung und Bezug im Protokoll sofort entfernt.
     */
    public function delete(string $accountId): void
    {
        $user = $this->find($accountId);
        if ($user !== null && ($user->isTransitionTeacher() || ($user->isPrimaryOffice() && $user->isIdentOnly() && $user->transition_linked_on !== null))) {
            // Lehrperson oder Leitung einer abgebenden Gemeinde: gehört nicht zur Schule und hat nie etwas freigegeben, nichts zurückzuhalten (#510, UT12)
            if (! AccountDeletion::delete($user, 'account.deleted', ['via' => IdentLogin::PROVIDER], Actor::system(), cause: 'source') && $this->find($accountId) !== null) {
                // eingeschränkt (#506): Zugänge beenden und sperren; löschen wird der tägliche Lauf (TeacherAccounts::prune, LeadAccounts::prune)
                TransitionAccesses::accountDeleting($user->id);
                PrimaryAccessEnd::lock($user, IdentLogin::PROVIDER);
            }
        } elseif ($user !== null) {
            self::hold($accountId, IdentHeld::DELETE);
        }
    }

    /**
     * Austritt oder keine Zuweisung mehr, vom Bestandsabgleich bestätigt (#431, #432 R12): sperren. Gelöscht wird frühestens
     * 30 Tage danach und nur nach Prüfung durch die Schule (#436). Ohne Wirkung, solange die Registry die Funktionen führt.
     */
    public function removeMembership(string $accountId, string $organizationId): void
    {
        $user = $this->find($accountId);
        if ($user !== null && self::here($user, $organizationId) && IdentAbsence::counts($user)) {
            self::block($accountId, IdentReturn::ROLE_ENDED);   // im neuen Rollenmodell ohne Ausnahme für das letzte Konto der Administration
        }
    }

    /**
     * Angefragt werden nur Konten, für die jede Antwort zählt ({@see IdentAbsence::counts()}): Der Core merkt «removed» immer an,
     * ohne das Modul zu fragen. Mitgezählt wären es falsche Einträge, und die Notbremse hielte echte Löschungen zurück.
     * Gesperrte Konten haben keinen Zugang und bleiben hier weg ({@see lockedMemberships()}), ausser ein «unknown» ist offen: Es braucht die Bestätigung oder
     * fällt weg, wenn Ident die Person wieder nennt.
     *
     * @return array<string, list<string>>
     */
    public function memberships(array $accountIds): array
    {
        $out = [];
        $unknown = array_flip(IdentAbsence::unknown($accountIds));
        foreach (User::query()->whereKey($accountIds)->get() as $user) {
            if (isset($unknown[$user->id]) || ($user->isActive() && IdentAbsence::counts($user))) {
                $out[$user->id] = [(string) $user->organization_id];
            }
        }

        return $out;
    }

    /** Gesperrt, weil die Funktion in Ident wegfiel, und noch nicht geprüft ({@see IdentReturn::reviewable()}). */
    public function lockedMemberships(array $accountIds): array
    {
        return IdentReturn::reviewable()->whereKey($accountIds)->get()->filter(fn (User $user): bool => IdentAbsence::counts($user))
            ->mapWithKeys(fn (User $user): array => [$user->id => [(string) $user->organization_id]])->all();
    }

    public function wakeMemberships(string $organizationId, array $accountIds, CarbonImmutable $before): array
    {
        return array_values(array_filter($accountIds, function (string $accountId) use ($organizationId, $before): bool {
            $user = $this->find($accountId);

            return $user !== null && self::here($user, $organizationId) && IdentAbsence::counts($user) && IdentReturn::wake($accountId, $before);
        }));
    }

    /** Solange die Registry die Funktionen führt, zählt die fehlende Zuweisung in Ident nicht (BA10). */
    public function hasLocalAssignment(string $accountId, string $organizationId): bool
    {
        $user = $this->find($accountId);

        return $user !== null && ! IdentAbsence::counts($user);
    }

    /** Schritt 1: Sitzungen beenden. Den Zugang hält danach der Vermerk des Core an ({@see IdentAbsence::pauses()}). */
    public function suspend(string $accountId, ?string $organizationId): void
    {
        $user = $this->find($accountId);
        if ($user !== null && ($organizationId === null || (self::here($user, $organizationId) && IdentAbsence::counts($user)))) {
            app(AccountAdministration::class)->endSessions($user);
            RoleRequests::expireRequestedBy($user);
        }
    }

    /** Der Vermerk fällt weg, mehr war nicht gesetzt. */
    public function release(string $accountId, ?string $organizationId): void {}

    /** Ident meldet die Abmeldung (#434): eine offene Anmeldung bei Escola endet mit der Sitzung. */
    public function endingSession(Request $request, Authenticatable $account): void
    {
        app(EscolaSession::class)->end($request, 'ident_logout');
    }

    /** Nichts ausserhalb der Sitzungen: Jede endet bei ihrer nächsten Anfrage, Anmeldungen bei Escola sonst nach Ablauf. */
    public function endingAllSessions(string $accountId): void {}

    private static function here(User $user, string $organizationId): bool
    {
        return strtolower((string) $user->organization_id) === strtolower($organizationId);
    }

    /** Nicht abonniert: Die Registry gehört zu genau einer Schule. */
    public function removeOrganization(string $organizationId): void
    {
        throw new LogicException('Organisationen aus Ident sind noch nicht angebunden.');
    }

    /**
     * Konto sperren, Sitzungen beenden, gestellte Rollenanträge verfallen lassen; Zuweisungen für den Halt und die
     * Zusatzrolle «Auskunft» folgen über das Modell. Wiederholbar: Ein gesperrtes Konto bleibt unverändert.
     *
     * @param  'role_ended'|null  $reason  null = gesperrt oder gelöscht in Ident: Das geht einem früheren Grund vor (#432 C2 N13)
     * @return bool false, wenn es das letzte aktive Konto mit Administration ist
     */
    public static function block(string $accountId, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($accountId, $reason): bool {
            $rows = AccountAdministration::lockAdministrators($accountId);
            $user = $rows->firstWhere('id', $accountId);
            if (! $user instanceof User || ! $user->isActive()) {
                if ($user instanceof User && $reason === null) {
                    IdentReturn::harden($user);
                } elseif ($user instanceof User && $user->lock_reason === $reason) {
                    $user->forceFill(['ident_ended_at' => now()])->save();   // neuer Anlass: Eine ältere Auskunft weckt nicht (1462)
                }

                return true;
            }
            // im neuen Modell sperrt es sofort; den Ausfall des letzten Organisations-Admins meldet das Modell (Core E69)
            if (! RoleModel::active() && $user->role === 'admin' && ! AccountAdministration::hasOtherAdministrator($rows, $user)) {
                return false;
            }
            $user->forceFill(['disabled_at' => now(), 'lock_reason' => $reason, 'ident_locked_at' => $reason === null ? now() : null, 'ident_ended_at' => $reason !== null ? now() : null])->save();
            app(AccountAdministration::class)->endSessions($user);
            RoleRequests::expireRequestedBy($user);
            AccountLog::log('account.disabled', $user->organization_id, Actor::system(), ['user_id' => $user->id, 'via' => IdentLogin::PROVIDER] + ($reason !== null ? ['lock_reason' => $reason] : []));
            Mail::to($user->email)->queue((new AccountNoticeMail($reason !== null ? 'ident_role_ended' : 'ident_disabled', $user->name))->afterCommit());

            return true;
        });
    }

    /**
     * Meldung zurückhalten. Der Fehler sorgt dafür, dass Ident es erneut versucht; er rollt die Transaktion des Empfangs
     * zurück, darum folgen Sperre und Vermerk erst nach der Antwort (Auflage 1298).
     */
    private static function hold(string $accountId, string $kind): never
    {
        app()->terminating(fn () => IdentHeld::report($accountId, $kind));

        throw new RuntimeException('Schutzregel hält die Meldung von Ident zurück.');
    }

    /** Nur ein Notfallkonto: Ein Fehler im Aufruf darf nie ein Konto einer Person sperren oder löschen. */
    private static function emergency(Authenticatable $account): User
    {
        $user = self::user($account);

        return $user->isEmergency() ? $user : throw new LogicException('Kein Notfallkonto.');
    }

    private static function user(Authenticatable $account): User
    {
        return $account instanceof User ? $account : throw new LogicException('Kein Konto der Registry.');
    }
}
