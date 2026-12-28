<?php

namespace App\Access\Ident;

use App\Access\AccountAdministration;
use App\Access\AccountErasure;
use App\Access\AccountLog;
use App\Access\PrimaryStaff;
use App\Access\RoleRequests;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use App\Retention\RetentionDates;
use App\Support\Organization;
use App\Transition\Access\LeadAccounts;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\ModuleAssignment;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sperren, die die Registry selbst gesetzt hat (#432, Plan C2 N13): Die Rolle fiel weg oder das Konto war ungenutzt. Bei einem
 * verknüpften Konto enden sie nur durch Ident, nie von Hand: durch eine Anmeldung mit gültigem Token und einer Funktion der Verwaltung Sek. Fiel
 * die Rolle weg, öffnet auch der Bestandsabgleich das Konto, sobald Ident die Person wieder nennt (GR11, Auflage 1462). Ident nennt
 * dabei keine Funktion: Meldet sich die Person nicht innert 90 Tagen mit einer passenden an, sperrt die Registry das Konto wieder
 * (Auflage 1469, EduKSX-Architektur #388). Diese Sperre hebt der Abgleich nie auf, die Kontoverwaltung kann es, mit neuer Frist;
 * nach 12 Monaten ohne Anmeldung nur noch einmal (#481, Auflage 1472, EduKSX-Architektur #397 und #399).
 * Eine Sperre der Schule und eine gemeldete Löschung haben keinen Grund am Konto und bleiben.
 */
final class IdentReturn
{
    public const ROLE_ENDED = 'role_ended';

    public const UNUSED = 'unused';

    /** Nach dem Öffnen durch den Bestandsabgleich nicht rechtzeitig angemeldet */
    public const NOT_RETURNED = 'not_returned';

    /** Die Person hat ein neues Konto; dieses öffnet niemand mehr (VK4 a, #477) */
    public const REPLACED = 'replaced';

    /** Tage für die Anmeldung nach dem Öffnen (GR11, ZU PRÜFEN) */
    public const LOGIN_DAYS = 90;

    /** Monate nach dem Ende der Zuordnung, bis Zahl, Merkmal und Ruhetage gelöscht sind (GR11, ZU PRÜFEN) */
    public const FORGET_MONTHS = 12;

    /** Angaben zum Öffnen von Hand, geleert mit der angenommenen Anmeldung oder 12 Monate nach dem Ende der Zuordnung; eine Prüfung ändert sie nicht (1472, #484, #508) */
    public const SETTLED = ['ident_reopened_count' => null, 'ident_last_reopening' => false, 'ident_reviewed_reopening' => false];

    /**
     * Sperre nach `ident.user.disabled` (ZF9, #532): Von Hand hebt sie niemand auf, solange sich das Konto über Ident anmelden kann, auch nicht nach
     * einer Sperre der Schule. Beide gelten nebeneinander; die Anmeldung über Ident hebt nur jene aus Ident auf.
     * Ohne Verknüpfung kommt keine Anmeldung mehr: Dann entscheidet die Schule. Lösen lässt sich die Verknüpfung während der Sperre nicht.
     */
    public static function lockedByIdent(User $user): bool
    {
        return ! $user->isActive() && $user->ident_locked_at !== null && IdentLogin::enabled() && IdentityLinks::isLinked($user->id);
    }

    /** Hat die Registry das verknüpfte Konto selbst gesperrt oder Ident ({@see lockedByIdent()})? Dann öffnet es Ident; von Hand nur {@see reopenable()}. */
    public static function onlyByLogin(User $user): bool
    {
        return self::lockedByIdent($user) || (! $user->isActive() && $user->lock_reason !== null && IdentRoles::leads() && IdentityLinks::isLinked($user->id));
    }

    /**
     * Darf auch die Kontoverwaltung das Konto wieder öffnen (GR11, Nachtrag #388)? Auch nach dem Lösen der Verknüpfung, damit
     * wieder eine Frist beginnt: Verknüpfen und anmelden kann sich die Person nur bei offenem Konto. Nach 12 Monaten ohne Anmeldung ebenso (#484).
     */
    public static function reopenable(User $user): bool
    {
        return ! $user->isActive() && in_array($user->lock_reason, [self::NOT_RETURNED, self::UNUSED], true) && ! self::lockedByIdent($user) && ! self::exhausted($user) && IdentRoles::leads();
    }

    /**
     * Mit welcher Frist die Kontoverwaltung ein gesperrtes Konto öffnet, wenn seit dem Öffnen durch den Abgleich die Anmeldung
     * fehlt (GR11, Nachträge #397, #399 und #401), nach jeder Sperre durch die Registry und nach «Behalten» einer Löschmeldung. Auch wenn
     * die Schule es inzwischen selbst gesperrt hat; eine laufende Frist gilt weiter.
     *
     * @return array{due: CarbonImmutable, last: bool}|null null = ohne Frist; `last`: danach öffnet es nur noch eine Anmeldung
     */
    public static function reopening(User $user): ?array
    {
        // verwechseltes Konto einer Schulgemeinde (#510): Es meldet sich mit eigenem Passwort an, eine Frist für Ident liefe ins Leere
        if ($user->isActive() || LeadAccounts::correctable($user) || ! IdentRoles::leads() || ! ($user->lock_reason !== null || $user->ident_reopened_count !== null || $user->ident_kept_at !== null)) {
            return null;
        }
        if ($user->ident_login_due_on !== null && $user->ident_login_due_on->toDateString() >= today()->toDateString()) {
            return ['due' => $user->ident_login_due_on->toImmutable(), 'last' => $user->ident_last_reopening];
        }
        $due = self::loginDueOn();

        return ['due' => $due, 'last' => self::idleBy($user, $due)];
    }

    /**
     * Gesperrtes Konto von Hand öffnen, in der Transaktion mit gesperrter Zeile; mit Frist zählt es als Öffnung in Folge.
     *
     * @param  array{due: CarbonImmutable, last: bool}|null  $reopening  {@see reopening()}
     */
    public static function open(User $user, ?array $reopening): void
    {
        // eine laufende Frist gilt weiter, auch wie lange sie schon ruhte; eine neue beginnt ohne
        $paused = $reopening !== null && $user->ident_login_due_on?->toDateString() === $reopening['due']->toDateString() ? IdentOutage::of($user) : [];
        $user->forceFill(['disabled_at' => null])->save();
        if ($reopening !== null) {
            $user->forceFill($paused + [   // das Entsperren leert die Frist
                'ident_login_due_on' => $reopening['due'], 'ident_last_reopening' => $reopening['last'],
                'ident_reopened_count' => min(($user->ident_reopened_count ?? 0) + 1, 32767),
            ])->save();
        }
    }

    /**
     * Nimmt eine Sperre der Schule den Grund der Registry weg, bleibt mit der Zählung erkennbar, dass das Öffnen eine Frist braucht (#484).
     * Ebenso bei einem Konto, das nur noch für den Halt offen war (#508): Sonst gälte es nach dem Öffnen wieder als benutzt.
     *
     * @return array{ident_reopened_count?: int}
     */
    public static function keepsDeadline(User $user): array
    {
        return ($user->lock_reason !== null || $user->ident_hold_only_on !== null) && IdentRoles::leads() ? ['ident_reopened_count' => $user->ident_reopened_count ?? 0] : [];
    }

    /** Ist das letzte Öffnen von Hand gebraucht und seine Frist vorbei? Dann öffnet niemand mehr das Konto von Hand. */
    public static function exhausted(User $user): bool
    {
        return ! $user->isActive() && $user->ident_last_reopening && IdentRoles::leads()
            && ($user->ident_login_due_on === null || $user->ident_login_due_on->toDateString() < today()->toDateString());
    }

    /**
     * Ist das offene Konto nach dem letzten Öffnen von Hand schon fällig, nur der tägliche Lauf hat es noch nicht gesperrt? Dann hindert
     * eine Sperre von Hand niemanden mehr ({@see IdentReopening}, EduKSX-Architektur #426 Punkt 2).
     */
    public static function overdue(User $user): bool
    {
        if (! $user->isActive() || ! $user->ident_last_reopening || ! IdentRoles::leads() || IdentOutage::active()) {
            return false;
        }

        return $user->ident_login_due_on !== null ? $user->ident_login_due_on->toDateString() < today()->toDateString() : self::idleBy($user, CarbonImmutable::today());
    }

    /** Angaben zum Öffnen von Hand oder zur ruhenden Frist, die das Konto noch trägt, auch ohne Zuordnung zu Ident (1472, 1493) */
    public static function hasTraces(User $user): bool
    {
        return ($user->ident_reopened_count ?? 0) > 0 || $user->ident_last_reopening || $user->ident_login_paused_days > 0;
    }

    /** @return 'review'|'never'|null Ist das letzte Öffnen gebraucht, auch wenn seine Frist noch läuft? Dann geht es ohne diese Frist nur noch nach Prüfung oder nie mehr. */
    public static function lastUsed(User $user): ?string
    {
        return $user->ident_last_reopening && IdentRoles::leads() ? ($user->ident_reviewed_reopening ? 'never' : 'review') : null;
    }

    /** @return 'last'|'final'|'review'|'never'|null Hinweis für die Kontoverwaltung; `final`: danach auch nicht nach Prüfung; `review`: nur noch nach Prüfung zu zweit ({@see IdentReopening}) */
    public static function manualHint(User $user): ?string
    {
        return match (true) {
            $user->lock_reason === self::REPLACED => null,   // die Seite sagt, dass es niemand mehr öffnet
            self::exhausted($user) => $user->ident_reviewed_reopening ? 'never' : 'review',
            self::onlyByLogin($user) && ! self::reopenable($user) => null,   // öffnet ohnehin nur Ident
            self::reopening($user)['last'] ?? false => $user->ident_reviewed_reopening ? 'final' : 'last',
            default => null,
        };
    }

    /** Sind an diesem Tag 12 Monate ohne Anmeldung vorbei? Gerechnet wie in UnusedStaffAccountCategory. */
    public static function idleBy(User $user, CarbonImmutable $day): bool
    {
        $last = $user->last_login_on ?? $user->created_at;

        return $last === null || $last->toDateString() <= $day->subMonths(RetentionDates::int('staff_lock_months_after_login', 12))->toDateString();
    }

    /** Letzter Tag für die Anmeldung, ab heute gerechnet. */
    public static function loginDueOn(): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays(self::LOGIN_DAYS);
    }

    /** Vor der Prüfung des Core, ob das Konto gesperrt ist. Zweiter Faktor und Schule sind schon geprüft. */
    public static function unlock(Identity $identity, ?ModuleAssignment $assignment): void
    {
        if (IdentReconciliation::restorePending()) {
            return;
        }
        $returns = IdentRoles::enabled() && IdentRoles::leads() && IdentNewAccounts::qualifies($assignment);
        $accountId = IdentityLinks::accountFor($identity);
        if ($accountId === null) {
            return;
        }
        DB::transaction(function () use ($accountId, $returns): void {
            $user = User::query()->lockForUpdate()->find($accountId);
            if (! $user instanceof User || ! self::onlyByLogin($user) || $user->ident_held !== null || $user->is_test_persona || IdentAbsence::pauses($user)) {
                return;
            }
            // Funktionen aus Ident zählen nur bei der Verwaltung Sek einer geführten Schule; sonst belegt die Anmeldung, dass Ident nicht mehr sperrt.
            // Bei abgebenden Lehrpersonen (#510) gibt erst die Bindung den Zugang
            if (! $returns && ($user->ident_locked_at === null || (IdentRoles::leads() && ! $user->isPrimaryOffice() && ! $user->isTransitionTeacher()))) {
                return;
            }
            if (($user->isPrimaryOffice() || $user->isTransitionTeacher()) && $user->ident_locked_at === null) {
                return;
            }
            // die Sperre der Schule und ein ausgesetzter Zugang bleiben
            if ($user->lock_cause !== null || PrimaryStaff::isPending($user) || $user->primary_access_paused_at !== null) {
                $user->forceFill(['ident_locked_at' => null])->save();
                AccountLog::log('account.ident_lock_ended', $user->organization_id, Actor::system(), ['user_id' => $user->id]);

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
            $paused = IdentOutage::of($user);
            $user->forceFill(['disabled_at' => null])->save();
            $user->forceFill($paused + ['ident_login_due_on' => $due, 'ident_reopened_count' => $user->ident_reopened_count ?? 0])->save();   // das Entsperren leert die Frist
            AccountLog::log('account.enabled', $user->organization_id, Actor::system(), ['user_id' => $user->id, 'via' => 'reconciliation', 'lock_reason' => self::ROLE_ENDED, 'login_due_on' => $due->toDateString()]);
            Mail::to($user->email)->queue((new AccountNoticeMail('ident_role_returned', $user->name, dueOn: $due->format('d.m.Y')))->afterCommit());

            return true;
        });
    }

    /**
     * Anmeldung festhalten. Solange eine Frist läuft, zählt für die 12 Monate nur eine mit passender Funktion (GR11, #401):
     * Dann schreibt {@see arrived()} das Datum, auch bei einer nur für den Halt.
     */
    public static function loggedIn(User $user): void
    {
        if ($user->ident_login_due_on === null || ! IdentRoles::leads()) {
            $user->forceFill(['last_login_on' => today()])->save();
        }
    }

    /**
     * Nach der Anmeldung: Nur eine mit einer Funktion der Verwaltung Sek ist angenommen und beendet die Frist. Eine nur mit einer
     * Funktion für den Halt zählt allein für die 12 Monate; das Konto gilt danach ausserhalb der Seiten zum Halt wie gesperrt
     * ({@see User::isInUse()}, EduKSX-Architektur #422 Punkt 2).
     */
    public static function arrived(User $user, ?ModuleAssignment $assignment): void
    {
        if (! IdentRoles::enabled()) {
            return;
        }
        if (IdentNewAccounts::qualifies($assignment)) {
            if ($user->ident_login_due_on !== null || $user->ident_reopened_count !== null || $user->ident_last_reopening || $user->ident_hold_only_on !== null) {
                $user->forceFill(['ident_login_due_on' => null, 'ident_hold_only_on' => null, 'last_login_on' => today()] + self::SETTLED)->save();
            }
        } elseif ($assignment !== null && ! $user->isPrimaryOffice() && IdentRoles::leads() && strtolower((string) $assignment->organizationId) === strtolower(Organization::id()) && IdentNewAccounts::onlyHold($assignment->roles)) {
            if ($user->ident_hold_only_on === null) {
                app(AccountAdministration::class)->endSessions($user, request()->hasSession() ? request()->session()->getId() : null);   // bisherige Sitzungen mit anderen Funktionen
            }
            $user->forceFill(['ident_hold_only_on' => $user->ident_hold_only_on ?? today(), 'last_login_on' => today()])->save();
        }
    }

    /**
     * Fällt in einer laufenden Sitzung die letzte andere Funktion weg, enden alle Sitzungen; die nächste Anmeldung gilt nur für den
     * Halt (EduKSX-Architektur #422 Punkt 2).
     *
     * @return bool false = schon vermerkt
     */
    public static function leftWithHold(User $user): bool
    {
        // in einem UPDATE: Von gleichzeitigen Anfragen vermerkt es nur eine
        if (User::query()->whereKey($user->id)->whereNull('ident_hold_only_on')->update(['ident_hold_only_on' => today()->toDateString()]) !== 1) {
            return false;
        }
        $user->refresh();
        app(AccountAdministration::class)->endSessions($user);
        AccountLog::log('session.role_ended', $user->organization_id, Actor::system(), ['user_id' => $user->id]);   // ohne Rolle (GR11)

        return true;
    }

    /**
     * Frist abgelaufen: wieder sperren und zur Prüfung vorlegen (Wochenmeldung). Ist das Konto inzwischen erneut wegen der Funktion
     * gesperrt, wechselt nur der Grund; die Prüffrist läuft weiter, es gibt nur eine Prüfung.
     *
     * @return int Anzahl Konten
     */
    public static function expire(): int
    {
        // Kann sich niemand über Ident anmelden, ruht die Frist, höchstens 30 Tage (#484). Nach dem Zurückspielen einer Sicherung können
        // Anmeldungen fehlen: Zuerst muss ein Abgleich gelingen
        IdentOutage::count();
        // von der Schule gesperrt: Es gibt nichts mehr zu sperren, das Datum endet mit der Frist (1480)
        User::query()->whereNotNull('disabled_at')->whereNull('lock_reason')->where('ident_login_due_on', '<', today()->toDateString())
            // nach dem letzten Öffnen zählen die Ruhetage weiter: IdentReopening prüft daran das Ende der Frist
            ->update(['ident_login_due_on' => null, 'ident_login_paused_days' => self::pausedAfterEnd(), 'ident_login_paused_on' => null]);
        // verfallene Anträge auf das Öffnen nach Prüfung nicht aufbewahren (1491)
        User::query()->where('reopening_requested_at', '<=', now()->subDays(RoleRequests::validDays()))->update(['reopening_requested_at' => null, 'reopening_requested_by_id' => null, 'reopening_reason' => null]);
        self::forget();
        if (! IdentRoles::leads() || IdentReconciliation::restorePending()) {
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
                // nur noch für den Halt gebraucht: Offen bleiben allein dessen Seiten; nach 12 Monaten ohne Anmeldung sperrt UnusedStaffAccountCategory (#422)
                if ($user->isActive() && $user->ident_hold_only_on !== null) {
                    User::withoutTimestamps(fn (): bool => $user->forceFill(['ident_login_due_on' => null])->save());
                    AccountLog::log('account.login_due_ended', $user->organization_id, Actor::system(), ['user_id' => $user->id]);   // ohne Rolle (GR11)

                    return false;
                }
                $previous = $user->lock_reason;
                $user->forceFill(['disabled_at' => $user->disabled_at ?? now(), 'lock_reason' => self::NOT_RETURNED, 'ident_ended_at' => null, 'ident_reopened_count' => $user->ident_reopened_count ?? 0])->save();
                app(AccountAdministration::class)->endSessions($user);
                RoleRequests::expireRequestedBy($user);
                AccountLog::log('account.disabled', $user->organization_id, Actor::system(), ['user_id' => $user->id, 'via' => 'login_due', 'lock_reason' => self::NOT_RETURNED] + ($previous !== null ? ['previous_lock_reason' => $previous] : []));
                Mail::to($user->email)->queue((new AccountNoticeMail('ident_not_returned', $user->name))->afterCommit());

                return true;
            });
        }

        return $expired;
    }

    /** Zahl, Merkmal und Ruhetage 12 Monate nach dem Ende der Zuordnung löschen, wenn keine neue besteht (EduKSX-Architektur #422 Punkt 6). */
    private static function forget(): void
    {
        if (IdentHandover::led()) {
            return;
        }
        $ended = IdentTransitions::installed() ? DB::table(IdentTransitions::TABLE)->where('organization_id', strtolower(Organization::id()))->value('ended_at') : null;
        if ($ended === null || CarbonImmutable::parse((string) $ended, 'UTC')->addMonthsNoOverflow(self::FORGET_MONTHS)->isFuture()) {
            return;
        }
        // ohne «geändert am»: Das Löschen ist keine Änderung am Konto
        $accounts = User::withoutTimestamps(fn (): int => User::query()->where(fn (Builder $q) => $q->whereNotNull('ident_reopened_count')->orWhere('ident_last_reopening', true)
            ->orWhere('ident_reviewed_reopening', true)->orWhere('ident_login_paused_days', '>', 0))
            ->update(self::SETTLED + ['ident_login_paused_days' => 0]));
        if ($accounts > 0) {
            AccountLog::record('account.reopening_forgotten', Organization::id(), ['accounts' => $accounts]);
        }
    }

    /** Ruhetage nach dem Ende der Frist, für ein UPDATE: Sie bleiben nur am gesperrten Konto, das sich noch nach Prüfung öffnen lässt (1493). */
    public static function pausedAfterEnd(): Expression
    {
        return DB::raw('case when disabled_at is not null and ident_last_reopening and not ident_reviewed_reopening then ident_login_paused_days else 0 end');
    }

    /** Ident sperrt ein schon gesperrtes Konto: Die strengere Sperre geht vor, eine der Schule bleibt daneben. */
    public static function harden(User $user): void
    {
        if ($user->isActive() || $user->lock_reason === self::REPLACED) {
            return;
        }
        $begins = $user->ident_locked_at === null;
        $user->forceFill(['ident_locked_at' => $user->ident_locked_at ?? now()]
            + ($user->lock_reason !== null ? ['lock_reason' => null, 'ident_ended_at' => null] + self::keepsDeadline($user) : []))->save();
        if ($begins) {
            AccountLog::log('account.ident_lock_added', $user->organization_id, Actor::system(), ['user_id' => $user->id]);
        }
    }
}
