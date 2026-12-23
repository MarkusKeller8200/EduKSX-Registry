<?php

namespace App\Access\Ident;

use App\Access\AccountErasure;
use App\Access\AccountLog;
use App\Access\RoleRequests;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\ModuleAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sperren, die die Registry selbst gesetzt hat (#432, Plan C2 N13): Die Rolle fiel weg oder das Konto war ungenutzt. Bei einem
 * verknüpften Konto enden sie nur durch Ident, nie von Hand: durch eine Anmeldung mit gültigem Token und einer Funktion der Verwaltung Sek. Fiel
 * die Rolle weg, öffnet auch der Bestandsabgleich das Konto, sobald Ident die Person wieder nennt (GR11, Auflage 1462).
 * Eine Sperre der Schule und eine gemeldete Löschung haben keinen Grund am Konto und bleiben.
 */
final class IdentReturn
{
    public const ROLE_ENDED = 'role_ended';

    public const UNUSED = 'unused';

    /** Endet die Sperre nur durch Ident, nie von Hand? */
    public static function onlyByLogin(User $user): bool
    {
        return ! $user->isActive() && $user->lock_reason !== null && IdentRoles::leads() && IdentityLinks::isLinked($user->id);
    }

    /** Vor der Prüfung des Core, ob das Konto gesperrt ist. Zweiter Faktor und Schule sind schon geprüft. */
    public static function unlock(Identity $identity, ?ModuleAssignment $assignment): void
    {
        if (! IdentRoles::enabled() || ! IdentRoles::leads() || ! IdentNewAccounts::qualifies($assignment) || IdentReconciliation::restorePending()) {
            return;
        }
        $accountId = IdentityLinks::accountFor($identity);
        if ($accountId === null) {
            return;
        }
        DB::transaction(function () use ($accountId): void {
            $user = User::query()->lockForUpdate()->find($accountId);
            if (! $user instanceof User || ! self::onlyByLogin($user) || $user->ident_held !== null || $user->isPrimaryOffice() || $user->is_test_persona || IdentAbsence::pauses($user)) {
                return;
            }
            $reason = $user->lock_reason;
            $request = AccountErasure::isRequested($user) ? (string) $user->deletion_reference : null;   // fällt mit dem Entsperren weg (#436)
            $requesterId = $user->deletion_requested_by_id;
            $user->forceFill(['disabled_at' => null])->save();
            AccountLog::log('account.enabled', $user->organization_id, Actor::system(), ['user_id' => $user->id, 'via' => IdentLogin::PROVIDER, 'lock_reason' => $reason] + ($request !== null ? ['deletion_request' => 'dropped'] : []));
            Mail::to($user->email)->queue((new AccountNoticeMail('ident_enabled', $user->name))->afterCommit());
            if ($request !== null) {
                DB::afterCommit(fn () => app(AccountErasure::class)->droppedByLogin($user, $request, $requesterId));
            }
        });
    }

    /**
     * Gesperrt, weil die Funktion in Ident wegfiel, weiterhin verknüpft, und die Prüfung der Schule ist offen: keine Löschung
     * gemeldet und kein gültiger Antrag darauf (ein verfallener beendet die Prüfung nicht, Auflage 1467).
     * Eine Sperre von Hand hat keinen Grund, eine nach 12 Monaten ohne Anmeldung einen anderen (KONZEPT-BESTANDSABGLEICH §2).
     *
     * @return Builder<User>
     */
    public static function reviewable(): Builder
    {
        return User::query()->whereNotNull('disabled_at')->where('lock_reason', self::ROLE_ENDED)
            ->whereNull('ident_held')->where('is_test_persona', false)
            ->where(fn (Builder $q) => $q->whereNull('deletion_requested_at')->orWhere('deletion_requested_at', '<=', now()->subDays(RoleRequests::validDays())))
            ->whereExists(fn (QueryBuilder $l) => $l->from(Federation::TABLE)->whereRaw('account_id = cast(users.id as varchar)'));
    }

    /**
     * Der Bestandsabgleich nennt die Person wieder: Konto öffnen, Prüfung und Frist enden. Rechte entstehen erst mit der
     * nächsten Anmeldung über Ident.
     *
     * @param  CarbonImmutable  $before  Beginn des Laufs; eine spätere Meldung geht vor
     */
    public static function wake(string $accountId, CarbonImmutable $before): bool
    {
        return DB::transaction(function () use ($accountId, $before): bool {
            // gespeichert ist Ortszeit: In der doppelten Stunde im Herbst kann eine neuere Meldung älter wirken; der nächste Lauf holt sie nach
            // alle Bedingungen in einem UPDATE; die Zeile bleibt danach bis zum Ende der Transaktion gesperrt
            $claimed = self::reviewable()->whereKey($accountId)
                ->whereRaw('coalesce(ident_ended_at, disabled_at) < ?', [$before->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')])
                ->update(['updated_at' => now()]);
            if ($claimed !== 1) {
                return false;
            }
            $user = User::query()->findOrFail($accountId);
            $user->forceFill(['disabled_at' => null])->save();
            AccountLog::log('account.enabled', $user->organization_id, Actor::system(), ['user_id' => $user->id, 'via' => 'reconciliation', 'lock_reason' => self::ROLE_ENDED]);
            Mail::to($user->email)->queue((new AccountNoticeMail('ident_role_returned', $user->name))->afterCommit());

            return true;
        });
    }

    /** Eine strengere Sperre geht vor: Danach entscheidet die Schule. */
    public static function harden(User $user): void
    {
        if (! $user->isActive() && $user->lock_reason !== null) {
            $user->forceFill(['lock_reason' => null, 'ident_ended_at' => null])->save();
        }
    }
}
