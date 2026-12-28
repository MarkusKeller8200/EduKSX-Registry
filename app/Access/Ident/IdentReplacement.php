<?php

namespace App\Access\Ident;

use App\Access\AccountAdministration;
use App\Access\AccountErasure;
use App\Access\AccountLog;
use App\Access\AccountRights;
use App\Access\RoleRequests;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\LinkRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Nach dem Lösen einer Verknüpfung ein neues Konto freigeben oder die Anmeldung einem anderen bestehenden Konto zuordnen (#477,
 * KONZEPT-ANMELDUNG §4a VK4 a, b und d). Immer zu zweit: Wer gelöst, geändert oder freigegeben hat, entscheidet nicht. Ablauf, Code und
 * Protokoll führt der Core (`LinkManagement`); die Bestätigung des bisherigen Kontos bietet die Registry nicht an, weil gelöste Konten
 * ein eigenes Passwort haben.
 */
final class IdentReplacement
{
    /** Nach dem Zurücksetzen auf dem Server ist nicht festgehalten, wer gelöst hat: Dann entscheidet niemand aus der Administration. */
    public const UNKNOWN = 'Die Verknüpfung wurde auf dem Server oder vor einem früheren Update gelöst; wer beteiligt war, ist nicht festgehalten. Darum gibt hier niemand ein neues oder anderes Konto frei. Die Person bestätigt das bisherige Konto selbst, oder die Schule sperrt und löscht es; danach kann bei ihrer Anmeldung ein neues entstehen.';

    public const BY_OTHER = 'Sie haben die Verknüpfung gelöst, das Konto geändert oder die Freigabe erteilt. Über ein neues oder anderes Konto entscheidet darum eine andere Person der Administration.';

    /** Platzhalter für eine Adresse, die das neue Konto übernommen hat; die Endung ist nie zustellbar (RFC 2606). */
    private const RELEASED_ADDRESS = 'ersetzt-%s@konto.invalid';

    /**
     * Stand für die Kontoseite der Administration.
     *
     * @return array{target: string|null, decision: string|null, decision_until: string|null, decision_problem: string|null, new_account: bool, targets: list<array{id: string, name: string, email: string}>}
     */
    public static function managed(User $manager, User $target, bool $releasable): array
    {
        $issuer = (string) Federation::provider(IdentLogin::PROVIDER)?->issuer;
        $release = DB::transaction(fn (): ?array => IdentityLinks::releaseFor($issuer, $target->id));
        $decision = self::decision($target);
        $involved = $release['involved'] ?? null;

        return [
            'target' => $release !== null && $release['target'] !== null ? User::query()->find($release['target'])?->name : null,
            'decision' => $decision['decision'] ?? null,
            'decision_until' => $decision['until'] ?? null,
            'decision_problem' => match (true) {
                $release === null => null,
                $involved === null => self::UNKNOWN,
                in_array(strtolower($manager->id), $involved, true) => self::BY_OTHER,
                default => null,
            },
            'new_account' => IdentNewAccounts::enabled() && self::replaceable($target),
            'targets' => $releasable ? self::targets($manager, $target) : [],
        ];
    }

    /**
     * Gültiger Entscheid zum bisherigen Konto; auch für die Person selbst (Auskunft, 1463), darum ohne Angaben zum anderen Konto.
     *
     * @return array{decision: string, until: string}|null
     */
    public static function decision(User $user): ?array
    {
        return self::pending('account_id', $user);
    }

    /** Darf das Konto anstelle eines falsch verknüpften verknüpft werden, und bis wann? Für die Person selbst. */
    public static function awaitedUntil(User $user): ?string
    {
        return self::pending('target_id', $user)['until'] ?? null;
    }

    /** @return array{decision: string, until: string}|null */
    private static function pending(string $column, User $user): ?array
    {
        $row = DB::table(LinkRequests::TABLE)->where($column, $user->id)->whereNotNull('decision')->where('expires_at', '>', now())->first(['decision', 'expires_at']);

        return $row === null ? null : ['decision' => (string) $row->decision, 'until' => Carbon::parse((string) $row->expires_at)->format('d.m.Y, H:i')];
    }

    /**
     * Konten, denen sich die Anmeldung zuordnen lässt. Verbindlich prüft der Core bei der Freigabe, der Zustimmung und beim Verknüpfen.
     *
     * @return list<array{id: string, name: string, email: string}>
     */
    private static function targets(User $manager, User $previous): array
    {
        return array_values(User::query()->inUse()->whereKeyNot([$previous->id, $manager->id])->whereNull('ident_only_at')->whereNotNull('two_factor_confirmed_at')
            ->whereNotExists(fn ($q) => $q->from(Federation::TABLE)->whereRaw('account_id = cast(users.id as varchar)'))
            ->orderBy('name')->get()
            ->filter(fn (User $user): bool => self::allowed($previous, $user) && IdentLinks::managementProblem($manager, $user) === null)
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])->all());
    }

    /** Neue Konten entstehen nur für die Verwaltung Sek; ein Konto einer Primarschulgemeinde ersetzt darum keines. */
    public static function replaceable(User $user): bool
    {
        return AccountRights::isStaff($user);
    }

    /** Gleiche Schule, bei Konten einer Primarschulgemeinde auch dieselbe Gemeinde; aktiv, nicht gesperrt und nicht in Löschung (VK4 d). */
    public static function allowed(User $previous, User $target): bool
    {
        return $target->organization_id === $previous->organization_id
            && $target->isPrimaryOffice() === $previous->isPrimaryOffice()
            && $target->sending_municipality_id === $previous->sending_municipality_id
            && $target->isInUse() && IdentLogin::eligible($target) && $target->ident_held === null && ! AccountErasure::isRequested($target);
    }

    /**
     * Freigabe und Entscheide zu diesem Konto verfallen, auch als genanntes anderes Konto. Die Sperre bleibt.
     *
     * @return int Anzahl der verfallenen Freigaben und Entscheide zum bisherigen Konto
     */
    public static function withdraw(User $user): int
    {
        return DB::transaction(function () use ($user): int {
            $released = DB::table(IdentityLinks::BLOCKS)->where('account_id', $user->id)->whereNotNull('released_until')->update(['released_until' => null, 'released_to_id' => null]);
            DB::table(IdentityLinks::BLOCKS)->where('released_to_id', $user->id)->update(['released_until' => null, 'released_to_id' => null]);
            DB::table(LinkRequests::TABLE)->where('target_id', $user->id)->delete();

            return $released + DB::table(LinkRequests::TABLE)->where('account_id', $user->id)->delete();
        });
    }

    /** Hat ein neues Konto die Adresse dieses Kontos übernommen? */
    public static function isReleasedAddress(string $email): bool
    {
        return str_ends_with($email, (string) strstr(self::RELEASED_ADDRESS, '@'));
    }

    /** Das neue Konto übernimmt die Adresse; sie ist je Schule eindeutig. In der Transaktion, die es anlegt. */
    public static function releaseAddress(string $accountId, string $email): void
    {
        // am Modell vorbei: Eine geänderte Adresse löste sonst die Verknüpfung erneut und nähme den Entscheid zurück
        $new = sprintf(self::RELEASED_ADDRESS, $accountId);
        $user = User::query()->find($accountId);
        if ($user !== null && User::query()->toBase()->where('id', $accountId)->whereRaw('lower(email) = ?', [$email])->update(['email' => $new]) > 0) {
            DataChanges::write('users', $accountId, 'updated', DataClasses::filterChanges('users', ['email' => ['old' => $user->email, 'new' => $new]]), $user->organization_id);
        }
    }

    /**
     * Das neue Konto ist angelegt: das bisherige sperren und zur Prüfung vorlegen. Rechte gehen nicht über; die Löschung entscheidet die
     * Schule ({@see AccountErasure}).
     */
    public static function retire(string $accountId): void
    {
        $user = User::query()->lockForUpdate()->find($accountId) ?? throw FederationFailed::because('identity_blocked');
        // seit dem Entscheid geschützt, z. B. mit einer neuen Funktion: Das sperrt niemand nebenbei
        if ($user->isProtectedAccount() || ! self::replaceable($user)) {
            throw FederationFailed::because('identity_blocked');
        }
        $user->forceFill(['disabled_at' => $user->disabled_at ?? now(), 'lock_reason' => IdentReturn::REPLACED, 'ident_ended_at' => null])->save();
        app(AccountAdministration::class)->endSessions($user);
        RoleRequests::expireRequestedBy($user);
        AccountLog::log('account.disabled', $user->organization_id, Actor::system(), ['user_id' => $user->id, 'via' => IdentLogin::PROVIDER, 'lock_reason' => IdentReturn::REPLACED]);
    }

    /** @param  'new_account'|'corrected'|'target'  $change */
    public static function notify(User $user, string $change): void
    {
        Mail::to($user->email)->queue(new AccountNoticeMail('ident_'.$change, $user->name));
    }
}
