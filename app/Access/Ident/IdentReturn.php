<?php

namespace App\Access\Ident;

use App\Access\AccountAdministration;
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
 * die Rolle weg, öffnet auch der Bestandsabgleich das Konto, sobald Ident die Person wieder nennt (GR11, Auflage 1462). Ident nennt
 * dabei keine Funktion: Meldet sich die Person nicht innert 90 Tagen mit einer passenden an, sperrt die Registry das Konto wieder
 * (Auflage 1469, EduKSX-Architektur #388). Diese Sperre hebt der Abgleich nie auf, die Kontoverwaltung kann es, mit neuer Frist.
 * Eine Sperre der Schule und eine gemeldete Löschung haben keinen Grund am Konto und bleiben.
 */
final class IdentReturn
{
    public const ROLE_ENDED = 'role_ended';

    public const UNUSED = 'unused';

    /** Nach dem Öffnen durch den Bestandsabgleich nicht rechtzeitig angemeldet */
    public const NOT_RETURNED = 'not_returned';

    /** Tage für die Anmeldung nach dem Öffnen (GR11, ZU PRÜFEN) */
    public const LOGIN_DAYS = 90;

    /** Hat die Registry das verknüpfte Konto selbst gesperrt? Dann öffnet es Ident; von Hand nur {@see reopenable()}. */
    public static function onlyByLogin(User $user): bool
    {
        return ! $user->isActive() && $user->lock_reason !== null && IdentRoles::leads() && IdentityLinks::isLinked($user->id);
    }

    /**
     * Darf auch die Kontoverwaltung das Konto wieder öffnen (GR11, Nachtrag #388)? Auch nach dem Lösen der Verknüpfung, damit
     * wieder eine Frist beginnt: Verknüpfen und anmelden kann sich die Person nur bei offenem Konto.
     */
    public static function reopenable(User $user): bool
    {
        return ! $user->isActive() && $user->lock_reason === self::NOT_RETURNED && IdentRoles::leads();
    }

    /** Letzter Tag für die Anmeldung, ab heute gerechnet. */
    public static function loginDueOn(): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays(self::LOGIN_DAYS);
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
     * Eine Sperre von Hand hat keinen Grund, eine nach 12 Monaten ohne Anmeldung oder nach Ablauf der Frist einen anderen
     * (KONZEPT-BESTANDSABGLEICH §2, §4.2). Ist die Frist eines früheren Öffnens abgelaufen, folgt {@see expire()}.
     *
     * @return Builder<User>
     */
    public static function reviewable(): Builder
    {
        return User::query()->whereNotNull('disabled_at')->where('lock_reason', self::ROLE_ENDED)
            ->whereNull('ident_held')->where('is_test_persona', false)
            ->where(fn (Builder $q) => $q->whereNull('ident_login_due_on')->orWhere('ident_login_due_on', '>=', today()->toDateString()))
            ->where(fn (Builder $q) => $q->whereNull('deletion_requested_at')->orWhere('deletion_requested_at', '<=', now()->subDays(RoleRequests::validDays())))
            ->whereExists(fn (QueryBuilder $l) => $l->from(Federation::TABLE)->whereRaw('account_id = cast(users.id as varchar)'));
    }

    /**
     * Der Bestandsabgleich nennt die Person wieder: Konto öffnen, die Prüfung endet. Rechte entstehen erst mit der nächsten
     * Anmeldung über Ident; dafür beginnt eine Frist. Eine laufende von einem früheren Öffnen gilt weiter.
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
            $due = $user->ident_login_due_on ?? self::loginDueOn();
            $user->forceFill(['disabled_at' => null])->save();
            $user->forceFill(['ident_login_due_on' => $due])->save();   // das Entsperren leert sie
            AccountLog::log('account.enabled', $user->organization_id, Actor::system(), ['user_id' => $user->id, 'via' => 'reconciliation', 'lock_reason' => self::ROLE_ENDED, 'login_due_on' => $due->toDateString()]);
            Mail::to($user->email)->queue((new AccountNoticeMail('ident_role_returned', $user->name, dueOn: $due->format('d.m.Y')))->afterCommit());

            return true;
        });
    }

    /** Nach einer angenommenen Anmeldung: Nur eine Funktion der Verwaltung Sek beendet die Frist, nicht z. B. eine nur für den Halt. */
    public static function arrived(User $user, ?ModuleAssignment $assignment): void
    {
        if ($user->ident_login_due_on !== null && IdentRoles::enabled() && IdentNewAccounts::qualifies($assignment)) {
            $user->forceFill(['ident_login_due_on' => null])->save();
        }
    }

    /**
     * Frist abgelaufen: wieder sperren und zur Prüfung vorlegen (Wochenmeldung). Ist das Konto inzwischen erneut wegen der Funktion
     * gesperrt, wechselt nur der Grund; die Prüffrist läuft weiter, es gibt nur eine Prüfung.
     *
     * @return int Anzahl Konten
     */
    public static function expire(): int
    {
        // Solange sich niemand über Ident anmelden kann, wartet die Sperre. Nach dem Zurückspielen einer Sicherung können Anmeldungen
        // fehlen: Zuerst muss ein Abgleich gelingen
        if (! IdentRoles::loginOpen() || IdentReconciliation::restorePending()) {
            return 0;
        }
        $due = fn (): Builder => User::query()->where('ident_login_due_on', '<', today()->toDateString())->where('is_test_persona', false)
            ->where(fn (Builder $q) => $q->whereNull('disabled_at')->orWhere('lock_reason', self::ROLE_ENDED));
        $expired = 0;
        foreach ($due()->orderBy('id')->pluck('id') as $id) {
            $expired += (int) DB::transaction(function () use ($due, $id): bool {
                $user = $due()->whereKey($id)->lockForUpdate()->first();
                if (! $user instanceof User) {
                    return false;
                }
                $previous = $user->lock_reason;
                $user->forceFill(['disabled_at' => $user->disabled_at ?? now(), 'lock_reason' => self::NOT_RETURNED, 'ident_ended_at' => null])->save();
                app(AccountAdministration::class)->endSessions($user);
                RoleRequests::expireRequestedBy($user);
                AccountLog::log('account.disabled', $user->organization_id, Actor::system(), ['user_id' => $user->id, 'via' => 'login_due', 'lock_reason' => self::NOT_RETURNED] + ($previous !== null ? ['previous_lock_reason' => $previous] : []));
                Mail::to($user->email)->queue((new AccountNoticeMail('ident_not_returned', $user->name))->afterCommit());

                return true;
            });
        }

        return $expired;
    }

    /** Eine strengere Sperre geht vor: Danach entscheidet die Schule. */
    public static function harden(User $user): void
    {
        if (! $user->isActive() && $user->lock_reason !== null) {
            $user->forceFill(['lock_reason' => null, 'ident_ended_at' => null])->save();
        }
    }
}
