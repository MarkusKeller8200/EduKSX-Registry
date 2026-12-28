<?php

namespace App\Access;

use App\Access\Ident\IdentAbsence;
use App\Access\Ident\IdentHeld;
use App\Access\Ident\IdentLinks;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Mail\AccountDeletionMail;
use App\Models\RoleRequest;
use App\Models\User;
use App\Retention\RestrictionHold;
use App\Testing\TestMode;
use EduKSX\Core\Events\IdentReconciliation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Gesperrte Konten der Verwaltung Sek löschen oder behalten (#436, docs/plan/PLAN-436-KONTEN-LOESCHEN-2026-12.md,
 * Entscheid 22.12.2026). Nichts geschieht von selbst: Eine Person mit `users.manage` prüft und nennt die
 * Geschäftsnummer. Regeln:
 * - frühestens registry.accounts.deletion_days_after_lock Tage nach der Sperre; Entsperren beginnt von vorn;
 * - geschützte Konten nur zu zweit (Auflage 1340): Eine andere Person mit `roles.confirm` bestätigt innert 7 Tagen. Als
 *   geschützt gilt auch, wer in den letzten 365 Tagen eine geschützte Rolle oder eine Zuweisung für den Halt hatte; sonst
 *   genügte es, das Konto vorher herabzustufen, auch über Entsperren und erneutes Sperren;
 * - nie ohne Mitteilung an die Schulleitung und nie, solange ein Antrag auf einen Halt das Konto betrifft (1341);
 * - Konten lernender Personen, die aus Ident entstanden sind, ohne diese Wartezeit, aber immer zu zweit (GR7, #488);
 * - nie das eigene Konto, nie Testpersonen; Konten der Primar-Verwaltung haben eigene Fristen (App\Retention).
 */
final class AccountErasure
{
    /** So lange zählt ein früherer Schutz für die zweite Person. */
    public const PROTECTED_DAYS = 365;

    /** Prüfung gesperrter Konten aus Ident (GR11, Höchstfrist im Konzept ZU PRÜFEN) */
    public const REVIEW_DAYS = 90;

    /** Behaltene, gesperrte Konten werden nach dieser Zeit wieder vorgelegt (Auflage 1495, Frist ZU PRÜFEN) */
    public const KEPT_MONTHS = 12;

    /** Gründe zum Behalten nach einer Löschmeldung aus Ident (VK14 c, Auflage 1454; Liste ZU PRÜFEN) */
    public const KEEP_REASONS = [
        'report_wrong' => 'Die Meldung trifft nicht zu, die Person hat weiterhin eine Aufgabe an der Schule',
        'proceeding' => 'Laufendes Verfahren, für das die Zuordnung zur Person nötig ist',
        'legal_retention' => 'Gesetzliche Aufbewahrungspflicht',
    ];

    public static function days(): int
    {
        return max(1, (int) config('registry.accounts.deletion_days_after_lock', 30));
    }

    /** Gehört das Konto zu denen, die dieser Weg löscht? */
    public static function applies(User $user): bool
    {
        return AccountRights::isStaff($user);
    }

    /** Ab wann sich das Konto löschen lässt; null, wenn es aktiv ist oder nicht dazugehört. */
    public static function dueAt(User $user): ?Carbon
    {
        return self::applies($user) ? $user->disabled_at?->copy()->addDays(self::days()) : null;
    }

    public static function isDue(User $user): bool
    {
        return self::dueAt($user)?->isPast() ?? false;
    }

    /**
     * Gesperrtes Konto aus Ident, dessen Prüfung überfällig ist: 90 Tage ab dem Beginn des Ruhens, sonst ab der Sperre
     * (GR11, #432 C2 N14). Ruhende, noch nicht gesperrte Konten zählt {@see IdentAbsence::overdue()}. Auch mit offenem Antrag: Die Frist endet
     * erst mit der Löschung oder mit «Behalten». Behaltene Konten zählen nach {@see KEPT_MONTHS} Monaten wieder.
     */
    public static function isOverdue(User $user): bool
    {
        if ($user->ident_kept_at !== null && $user->ident_held === null) {
            return self::isKeptTooLong($user);
        }

        return self::applies($user) && ($user->isIdentOnly() || in_array($user->lock_reason, [IdentReturn::ROLE_ENDED, IdentReturn::NOT_RETURNED, IdentReturn::REPLACED], true) || $user->ident_held !== null || ($user->ident_reopened_count !== null && IdentRoles::leads()))
            && $user->disabled_at !== null && ($user->ident_rested_at ?? $user->disabled_at)->copy()->addDays(self::REVIEW_DAYS)->isPast();
    }

    /** Nach einer Löschmeldung behalten, weiterhin gesperrt und noch nicht wieder vorzulegen? */
    public static function isKept(User $user): bool
    {
        return $user->ident_kept_at !== null && $user->ident_held === null && ! $user->isActive() && ! self::isKeptTooLong($user);
    }

    private static function isKeptTooLong(User $user): bool
    {
        return self::applies($user) && ! $user->isActive() && ($user->ident_kept_at?->copy()->addMonths(self::KEPT_MONTHS)->isPast() ?? false);
    }

    /** Lässt sich das Konto (erneut) behalten: nach einer Löschmeldung oder wenn es wieder vorgelegt ist. */
    public static function canKeep(User $user): bool
    {
        return $user->ident_held === IdentHeld::DELETE || self::isKeptTooLong($user);
    }

    /** @return array<string, string> Eine Meldung, die vor einem Jahr nicht zutraf, begründet kein weiteres Jahr Sperre. */
    public static function keepReasons(User $user): array
    {
        return $user->ident_held === IdentHeld::DELETE ? self::KEEP_REASONS : array_diff_key(self::KEEP_REASONS, ['report_wrong' => true]);
    }

    public static function needsSecondPerson(User $user): bool
    {
        if ($user->deletion_learner && self::isRequested($user)) {
            return true;
        }
        $since = now()->subDays(self::PROTECTED_DAYS);

        return $user->isProtectedAccount()
            || ($user->protected_at !== null && $user->protected_at->gte($since))
            || AuditHoldArea::assignedSince($user, $since);
    }

    /** Offener Antrag auf Löschung: gestellt, nicht verfallen, das Konto weiterhin gesperrt. */
    public static function isRequested(User $user): bool
    {
        return self::requestExpiresAt($user)?->isFuture() ?? false;
    }

    public static function requestExpiresAt(User $user): ?Carbon
    {
        return $user->deletion_requested_at?->copy()->addDays(RoleRequests::validDays());
    }

    /**
     * Weshalb sich das Konto (noch) nicht löschen lässt; null = möglich. Mit $learner gilt die Wartezeit nicht (GR7), aber
     * nur für Konten, die aus Ident entstanden sind: Andere hat die Schule selbst angelegt.
     */
    public static function blockReason(User $user, ?bool $learner = null): ?string
    {
        $learner ??= $user->deletion_learner && self::isRequested($user);

        return match (true) {
            ! self::applies($user) => 'Dieses Konto löscht die Administration nicht; es hat eigene Fristen.',
            $user->isActive() => 'Nur gesperrte Konten lassen sich löschen.',
            $learner && ! $user->isIdentOnly() => 'Ohne Wartezeit lassen sich nur Konten löschen, die EduKSX-Ident angelegt hat.',
            ! $learner && ! self::isDue($user) => 'Löschen ist frühestens '.self::days().' Tage nach der Sperre möglich.',
            RestrictionHold::pending(RestrictionHold::ACCOUNTS, $user->id, now()) => AccountDeletion::WAITS,
            AuditHoldArea::hasOpenHoldRequest($user) => 'Zum Konto ist ein Antrag für das Sicherheitsprotokoll offen. Zuerst darüber entscheiden.',
            RoleRequests::schoolHeadAddress() === null => 'Die Funktionsadresse der Schulleitung fehlt (Administration › Einstellungen). Ohne Mitteilung an sie wird kein Konto gelöscht.',
            default => null,
        };
    }

    /**
     * Löschen; bei geschützten Konten und Konten lernender Personen den Antrag stellen, den eine zweite Person bestätigt.
     *
     * @return bool true, wenn das Konto gelöscht ist; false, wenn der Antrag gestellt ist
     */
    public function delete(User $actor, User $target, string $reference, bool $learner = false): bool
    {
        $this->denyFor($actor, $target);
        $reference = $this->reference($reference);
        $requested = DB::transaction(function () use ($actor, $target, $reference, $learner): bool {
            $locked = $this->lock($target);
            $this->denyBlocked($locked, $learner);
            if (! $learner && ! self::needsSecondPerson($locked)) {
                return false;
            }
            if (self::isRequested($locked)) {
                $this->deny('Die Löschung dieses Kontos ist schon beantragt.');
            }
            $locked->forceFill(['deletion_requested_at' => now(), 'deletion_requested_by_id' => $actor->id, 'deletion_reference' => $reference, 'deletion_learner' => $learner])->save();
            AccountLog::record('account.deletion_requested', $locked->organization_id, ['user_id' => $locked->id, 'role' => $locked->role] + ($learner ? ['without_waiting' => true] : []), $reference, AccountAdministration::actor($actor));
            $this->notify($learner ? 'requested_learner' : 'requested', $locked, $reference);

            return true;
        });
        if ($requested) {
            return false;
        }
        $this->execute($actor, $target, $reference, function (User $locked): void {
            if (self::needsSecondPerson($locked)) {
                $this->deny('Das Konto ist inzwischen geschützt. Bitte die Seite neu laden.');
            }
        });

        return true;
    }

    /** Zweite Person bestätigt: Das Konto wird gelöscht. */
    public function confirm(User $actor, User $target): void
    {
        $this->denyFor($actor, $target);
        $reference = (string) $target->deletion_reference;
        $this->execute($actor, $target, $reference, function (User $locked) use ($actor, $reference): void {
            $reason = self::confirmBlockReason($actor, $locked);
            if ($reason !== null) {
                $this->deny($reason);
            }
            if ($locked->deletion_reference !== $reference) {
                $this->deny('Der Antrag hat sich geändert. Bitte die Seite neu laden.');
            }
        }, secondPerson: true);
    }

    /** Weshalb diese Person die beantragte Löschung nicht bestätigen kann; null = möglich. */
    public static function confirmBlockReason(User $actor, User $target): ?string
    {
        $requester = $target->deletion_requested_by_id !== null ? User::query()->find($target->deletion_requested_by_id) : null;

        return match (true) {
            ! self::isRequested($target) => 'Der Antrag auf Löschung ist erledigt oder verfallen.',
            $actor->is($target) => 'Über das eigene Konto entscheidet eine andere Person.',
            ! AccountRights::has($actor, 'roles.confirm') => 'Für diesen Schritt fehlt das Recht.',
            ! $requester instanceof User || ! AccountRights::stillHas($requester, AccountRights::has($requester, 'users.manage')) => 'Die antragstellende Person ist nicht mehr berechtigt. Bitte neu beantragen.',
            $actor->is($requester) => 'Die Bestätigung muss eine zweite Person geben, nicht die antragstellende.',
            RoleModel::active() => AssignmentApproval::blockReason($actor, $requester->id),   // Wartefrist ab der Zuweisung
            default => RoleRequests::secondPersonBlockReason($actor, $requester->id),
        };
    }

    public static function canReject(User $actor, User $target): bool
    {
        return self::isRequested($target) && ! $actor->is($target)
            && (AccountRights::has($actor, 'roles.confirm')
                || ($actor->id === $target->deletion_requested_by_id && AccountRights::has($actor, 'users.manage')));
    }

    /** Verfallene Anträge nicht aufbewahren; das Sicherheitsprotokoll nennt sie weiter (#488). */
    public static function forgetExpiredRequests(): int
    {
        return User::query()->where('deletion_requested_at', '<=', now()->subDays(RoleRequests::validDays()))
            ->update(['deletion_requested_at' => null, 'deletion_requested_by_id' => null, 'deletion_reference' => null, 'deletion_learner' => false]);
    }

    /** Antrag ablehnen oder zurückziehen: Das Konto bleibt gesperrt. */
    public function reject(User $actor, User $target): void
    {
        $this->denyFor($actor, $target);
        DB::transaction(function () use ($actor, $target): void {
            $locked = $this->lock($target);
            if (! self::canReject($actor, $locked)) {
                $this->deny('Der Antrag auf Löschung ist erledigt oder verfallen, oder es fehlt das Recht.');
            }
            $reference = (string) $locked->deletion_reference;
            $withdrawn = $actor->id === $locked->deletion_requested_by_id;
            $locked->forceFill(['deletion_requested_at' => null, 'deletion_requested_by_id' => null, 'deletion_reference' => null, 'deletion_learner' => false])->save();
            AccountLog::record('account.deletion_rejected', $locked->organization_id, ['user_id' => $locked->id, 'withdrawn' => $withdrawn], $reference, AccountAdministration::actor($actor));
            $this->notify('rejected', $locked, $reference);
        });
    }

    /** Eine Anmeldung über Ident hat das Konto wieder geöffnet; der offene Antrag ist hinfällig (1458). */
    public function droppedByLogin(User $target, string $reference, ?string $requesterId): void
    {
        $this->notify('returned', $target, $reference);
        $requester = $requesterId !== null ? User::query()->find($requesterId) : null;
        if ($requester instanceof User && $requester->isInUse() && $requester->email !== RoleRequests::schoolHeadAddress()) {
            Mail::to($requester->email)->queue(new AccountDeletionMail('returned', $target->name, AccountRights::label($target), $reference));
        }
    }

    /**
     * In Ident gelöscht, hier behalten: Die Verknüpfung ist gelöst, die Meldung erledigt. Das Konto bleibt gesperrt, bis
     * es jemand entsperrt; nach {@see KEPT_MONTHS} Monaten wird es wieder vorgelegt und lässt sich mit Grund erneut behalten.
     */
    public function keep(User $actor, User $target, string $reference, string $reason): void
    {
        $this->denyFor($actor, $target);
        $reference = $this->reference($reference);
        DB::transaction(function () use ($actor, $target, $reference, $reason): void {
            $locked = $this->lock($target);
            if (! self::canKeep($locked)) {
                $this->deny('Zu diesem Konto ist keine Löschung gemeldet.');
            }
            if (! array_key_exists($reason, self::keepReasons($locked))) {
                throw ValidationException::withMessages(['reason' => 'Bitte einen Grund aus der Liste wählen.']);
            }
            $reported = $locked->ident_held === IdentHeld::DELETE;
            if (self::isRequested($locked)) {
                $this->deny('Die Löschung ist schon beantragt. Bitte zuerst den Antrag ablehnen oder zurückziehen.');
            }
            $locked->forceFill(['ident_held' => null, 'ident_held_at' => null] + ($locked->isActive() ? [] : ['ident_login_due_on' => null, 'ident_kept_at' => now(), 'ident_kept_reason' => $reason]))->save();   // gesperrt: die Prüfung ist abgeschlossen; Zahl und Merkmal zum Öffnen bleiben (GR11, #484)
            if ($reported) {
                $locked->forceFill(['ident_locked_at' => null])->save();   // darüber hat die Schule eben entschieden (VK14 c)
                IdentLinks::dissolve($locked, AccountAdministration::actor($actor), via: 'kept');
                IdentReconciliation::forgetAccount($locked->id);   // sonst ruhte der Zugang weiter (#431)
            }
            AccountLog::record('account.kept', $locked->organization_id, ['user_id' => $locked->id, 'ground' => $reason] + ($reported ? [] : ['again' => true]), $reference, AccountAdministration::actor($actor));
        });
    }

    /** @param  \Closure(User): void  $assert */
    private function execute(User $actor, User $target, string $reference, \Closure $assert, bool $secondPerson = false): void
    {
        $lastOrgAdmin = AuditHoldArea::isLastOrgAdmin($target);
        $deleted = AccountDeletion::delete($target, 'account.deletion_executed', [
            'role' => $target->role,
            'reported_by_ident' => $target->ident_held === IdentHeld::DELETE,
            'second_person' => $secondPerson,
            'last_org_admin' => $lastOrgAdmin,
        ] + ($secondPerson && $target->deletion_learner ? ['without_waiting' => true] : []), AccountAdministration::actor($actor), function (User $locked) use ($assert, $target): void {
            // der Nachweis nennt Rolle und Meldung aus $target
            if ($locked->role !== $target->role || $locked->ident_held !== $target->ident_held || $locked->deletion_learner !== $target->deletion_learner) {
                $this->deny('Das Konto hat sich inzwischen geändert. Bitte die Seite neu laden.');
            }
            $this->denyBlocked($locked);
            $assert($locked);
        }, $reference, $target->ident_held === IdentHeld::DELETE ? 'source' : 'retention',
            fn (User $locked) => $this->notify(match (true) {
                $lastOrgAdmin => 'deleted_last_org_admin',
                $secondPerson && $target->deletion_learner => 'deleted_learner',
                default => 'deleted',
            }, $locked, $reference));
        if (! $deleted) {
            $this->deny('Das Konto ist inzwischen gelöscht.');
        }
    }

    private function lock(User $target): User
    {
        $locked = User::query()->lockForUpdate()->find($target->id);

        return $locked instanceof User ? $locked : $this->deny('Das Konto ist inzwischen gelöscht.');
    }

    private function denyFor(User $actor, User $target): void
    {
        $denial = TestMode::denial($actor, $target);
        if ($denial !== null) {
            $this->deny($denial);
        }
        if ($actor->is($target)) {
            $this->deny('Über das eigene Konto entscheidet eine andere Person.');
        }
    }

    private function denyBlocked(User $target, ?bool $learner = null): void
    {
        $reason = self::blockReason($target, $learner);
        if ($reason !== null) {
            $this->deny($reason);
        }
    }

    private function reference(string $reference): string
    {
        $reference = trim($reference);
        if (preg_match(RoleRequest::REFERENCE_PATTERN, $reference) !== 1) {
            throw ValidationException::withMessages(['reference' => 'Bitte nur die Geschäfts- oder Beschlussnummer angeben (Buchstaben ohne Umlaute, Ziffern, Leerzeichen, Punkt, Schrägstrich, Bindestrich; höchstens 50 Zeichen), keine Namen.']);
        }

        return $reference;
    }

    /** @param  'requested'|'requested_learner'|'deleted'|'deleted_learner'|'deleted_last_org_admin'|'rejected'|'returned'  $kind */
    private function notify(string $kind, User $target, string $reference): void
    {
        $address = RoleRequests::schoolHeadAddress();
        if ($address !== null) {
            Mail::to($address)->queue(new AccountDeletionMail($kind, $target->name, AccountRights::label($target), $reference));
        }
    }

    private function deny(string $message): never
    {
        throw ValidationException::withMessages(['deletion' => $message]);
    }
}
