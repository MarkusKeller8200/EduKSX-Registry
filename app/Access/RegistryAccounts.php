<?php

namespace App\Access;

use App\Access\Ident\IdentHeld;
use App\Access\Ident\IdentReturn;
use App\Models\User;
use App\Transition\Access\LeadAccounts;
use DateTimeInterface;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Accounts\ManagedAccount;
use EduKSX\Core\Accounts\ManagedAccounts;
use EduKSX\Core\Data\Actor;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;

/**
 * Konten der Registry für das Sperren und Zurücksetzen über eduksx/core (#532, EduKSX-Architektur KONZEPT-ANMELDUNG §3c). Eingang bleibt
 * {@see AccountAdministration}: Dort stehen Testmodus, Ident, Mitteilungen und das Protokoll der Registry.
 */
final class RegistryAccounts implements ManagedAccounts
{
    /** Bezeichnungen der Gründe in der Registry: «Verdacht auf Missbrauch» wäre eine Aussage über die Person (ZF9) */
    public const CAUSES = [...AccountManagement::LOCK_REASONS, 'suspected_misuse' => 'Sicherheitsvorfall'];

    /** Gesperrt, bevor es Gründe gab */
    public const UNRECORDED = 'unrecorded';

    /** So lange ändert, wer bei einem geschützten Konto zurückgesetzt hat, weder dessen Adresse noch Passwort (ZF10); sonst gilt die Frist des Core */
    private const SEPARATION_DAYS = 7;

    public function organizationId(Authenticatable $actor): string
    {
        return self::user($actor)->organization_id ?? throw new LogicException('Konto ohne Organisation.');
    }

    public function isActive(Authenticatable $actor): bool
    {
        return self::user($actor)->mayEnter();
    }

    public function accounts(?string $organizationId): iterable
    {
        return User::query()->personal()->where('organization_id', $organizationId)->orderBy('name')->orderBy('id')->lazy()->map(self::managed(...));
    }

    public function hasRight(string $accountId, string $right, ?string $organizationId): bool
    {
        $user = self::find($accountId, $organizationId);

        return $user !== null && $user->mayEnter() && AccountRights::stillHas($user, AccountRights::has($user, $right));   // Rollen aus Ident sind ausserhalb der Sitzung unbekannt
    }

    public function account(string $accountId, ?string $organizationId): ?ManagedAccount
    {
        $user = self::find($accountId, $organizationId);

        return $user !== null ? self::managed($user) : null;
    }

    /** Die Kontoverwaltung steht auf Rang 3, auch ohne ein einziges Fachrecht (ZF8). */
    public function compareRights(Authenticatable $actor, string $accountId): int
    {
        return AccountRank::ADMINISTRATION <=> AccountRank::of(User::query()->findOrFail($accountId));
    }

    public function isLastAdministrator(string $accountId, ?string $organizationId): bool
    {
        $user = User::query()->findOrFail($accountId);
        if (RoleModel::active()) {
            // zuerst sperren: Zwei Personen könnten einander zugleich sperren
            DB::table('access_assignments')->where('organization_id', $organizationId)->where('function_role', Assignments::ORG_ADMIN)->orderBy('id')->lockForUpdate()->pluck('id');

            return AuditHoldArea::isOnlyOrgAdmin($user);
        }

        return $user->role === 'admin' && ! AccountAdministration::hasOtherAdministrator(AccountAdministration::lockAdministrators($accountId), $user);
    }

    public function lock(string $accountId, string $reason): void
    {
        $user = self::locked($accountId);
        $user->forceFill(['disabled_at' => now(), 'lock_reason' => null, 'lock_cause' => $reason, 'ident_ended_at' => null] + IdentReturn::keepsDeadline($user))->save();
        app(AccountAdministration::class)->endSessions($user);
    }

    public function unlock(string $accountId): void
    {
        $user = self::locked($accountId);
        IdentReturn::open($user, IdentReturn::reopening($user));
    }

    /** Löst auch die Verknüpfung mit Ident (Auflage 1302). */
    public function clearSecondFactor(string $accountId): void
    {
        $user = self::locked($accountId);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
        app(AccountAdministration::class)->endSessions($user);
    }

    public function verifyPassword(string $accountId, #[\SensitiveParameter] string $password): bool
    {
        return Hash::check($password, User::query()->findOrFail($accountId)->password);
    }

    public function passwordResetByLinkAt(string $accountId): ?DateTimeInterface
    {
        return User::query()->findOrFail($accountId)->password_set_by_other_at;
    }

    public function addressChangedByOtherAt(string $accountId): ?DateTimeInterface
    {
        $user = User::query()->findOrFail($accountId);

        return $user->isUnconfirmed() ? now() : $user->email_changed_at;
    }

    /**
     * Setzen nur zwei Personen den zweiten Faktor zurück? Bei einem geschützten Konto (ZF10) und, wenn die Kontoverwaltung die Adresse
     * geändert hat, bis die Person den Faktor danach neu eingerichtet hat (#606, Auflage 1643): Der Faktor ist dann das Einzige, was noch
     * vor dem Wechsel entstand. Fiele auch er durch dieselbe Person, hätte sie das ganze Konto.
     */
    public static function resetNeedsTwo(User $user): bool
    {
        return AccountRank::of($user) >= AccountRank::PROTECTED || self::factorPredatesAddress($user);
    }

    /** Muss die Kontoverwaltung angeben, wie sie eine Anfrage zu diesem Konto geprüft hat (ZF11)? Nach dem Rückweg von Ident bei jedem Konto (AU4). */
    public static function needsRequestCheck(User $user): bool
    {
        return self::resetNeedsTwo($user) || IdentTransitions::returned($user->organization_id);
    }

    public static function factorPredatesAddress(User $user): bool
    {
        return $user->email_changed_at !== null && ($user->two_factor_confirmed_at === null || $user->two_factor_confirmed_at->lte($user->email_changed_at));
    }

    /** Bezeichnung des Grunds für Personen, die sperren dürfen, und für die Auskunft */
    public static function causeLabel(User $user): ?string
    {
        return $user->lock_cause === self::UNRECORDED ? 'nicht erfasst' : self::CAUSES[$user->lock_cause ?? ''] ?? null;
    }

    /** Endet die Sperre von Hand? Nicht, wenn nur eine Anmeldung, eine Prüfung zu zweit oder ein anderer Ablauf sie aufhebt. */
    public static function unlockable(User $user): bool
    {
        return ! PrimaryStaff::isPending($user) && $user->primary_access_paused_at === null && ($user->lock_reason !== IdentReturn::REPLACED || LeadAccounts::correctable($user))
            && $user->ident_held !== IdentHeld::DELETE && ! IdentReturn::exhausted($user) && (! IdentReturn::onlyByLogin($user) || IdentReturn::reopenable($user));
    }

    /**
     * Darf diese Person Adresse oder Passwort des Kontos ändern oder zurücksetzen (ZF6)? Nicht, wer kurz davor den zweiten Faktor
     * zurückgesetzt hat: 24 Stunden, bei einem geschützten Konto 7 Tage (ZF10).
     */
    public static function mayChangeCredentials(User $actor, User $target): bool
    {
        return AccountManagement::mayChangeCredentials($actor, $target->id) && (AccountRank::of($target) === AccountRank::BASIC
            || FactorReset::query()->where('account_id', $target->id)->where('reset_at', '>', now()->subDays(self::SEPARATION_DAYS))
                ->where(fn ($q) => $q->where('requested_by_id', $actor->id)->orWhere('confirmed_by_id', $actor->id))->doesntExist());
    }

    /** Hat jemand den zweiten Faktor vor kurzem zurückgesetzt? Dann muss der Befehl wissen, wer das Passwort beauftragt ({@see mayChangeCredentials()}). */
    public static function recentlyReset(User $target): bool
    {
        return FactorReset::query()->where('account_id', $target->id)->where('reset_at', '>', now()->subDays(self::SEPARATION_DAYS))->exists();
    }

    /**
     * Gesperrtes Konto: Was es in Gang gesetzt hat, gilt nicht mehr, auch wenn Ident oder eine Frist sperrt. Sperrt die
     * Kontoverwaltung, erledigt es der Core.
     */
    public static function withdrawResets(User $user): void
    {
        FactorReset::query()->whereIn('status', FactorReset::OPEN)->where(fn ($q) => $q->where('requested_by_id', $user->id)->orWhere('confirmed_by_id', $user->id))
            ->orderBy('id')->lockForUpdate()->get()->each(function (FactorReset $reset): void {
                $reset->forceFill(['status' => 'expired', 'token_hash' => null, 'code_hash' => null])->save();
                AccountLog::log('accounts.factor_reset_expired', $reset->organization_id, Actor::system(), ['user_id' => $reset->account_id, 'case' => $reset->id]);
            });
    }

    private static function managed(User $user): ManagedAccount
    {
        return new ManagedAccount(
            id: $user->id,
            organizationId: $user->organization_id,
            name: $user->name,
            email: $user->email,
            roles: [AccountRights::label($user)],
            locked: ! $user->isActive(),
            lockReason: self::lockReason($user),
            secondFactor: $user->hasTwoFactor(),
            privileged: self::resetNeedsTwo($user),
            emergency: $user->isEmergency(),
            unlockable: self::unlockable($user),
        );
    }

    /**
     * Grund für den Core: Nach langer Nichtbenutzung oder einer weggefallenen Funktion ist die Sperre kein Sicherheitsvorfall; ob und
     * wie oft sie von Hand aufgeht, prüft {@see AccountAdministration::enable()} vorher selbst.
     */
    private static function lockReason(User $user): ?string
    {
        if ($user->lock_cause !== null) {
            return $user->lock_cause;
        }

        if ($user->ident_locked_at !== null) {
            return 'ident';
        }

        // auch nach «Behalten»: Die Schule hat mit Grund und Geschäftsnummer entschieden (GR11)
        return $user->ident_kept_at !== null || in_array($user->lock_reason, [IdentReturn::UNUSED, IdentReturn::NOT_RETURNED, IdentReturn::ROLE_ENDED, IdentReturn::REPLACED], true) ? 'unused' : $user->lock_reason;
    }

    private static function find(string $accountId, ?string $organizationId): ?User
    {
        return Str::isUuid($accountId) && $organizationId !== null ? User::query()->where('organization_id', $organizationId)->find($accountId) : null;
    }

    private static function locked(string $accountId): User
    {
        return User::query()->lockForUpdate()->findOrFail($accountId);
    }

    private static function user(Authenticatable $account): User
    {
        return $account instanceof User ? $account : throw new LogicException('Unbekanntes Konto.');
    }
}
