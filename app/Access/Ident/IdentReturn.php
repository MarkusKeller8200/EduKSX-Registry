<?php

namespace App\Access\Ident;

use App\Access\AccountErasure;
use App\Access\AccountLog;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\ModuleAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sperren, die die Registry selbst gesetzt hat (#432, Plan C2 N13): Die Rolle fiel weg oder das Konto war ungenutzt. Bei einem
 * verknüpften Konto enden sie nur durch eine Anmeldung mit gültigem Token und einer Funktion der Verwaltung Sek, nie von Hand.
 * Eine Sperre der Schule und eine gemeldete Löschung haben keinen Grund am Konto und bleiben.
 */
final class IdentReturn
{
    public const ROLE_ENDED = 'role_ended';

    public const UNUSED = 'unused';

    /** Endet die Sperre nur durch eine Anmeldung über Ident? */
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

    /** Eine strengere Sperre geht vor: Danach entscheidet die Schule. */
    public static function harden(User $user): void
    {
        if (! $user->isActive() && $user->lock_reason !== null) {
            $user->forceFill(['lock_reason' => null])->save();
        }
    }
}
