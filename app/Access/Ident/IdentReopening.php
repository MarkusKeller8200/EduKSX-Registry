<?php

namespace App\Access\Ident;

use App\Access\AccountAdministration;
use App\Access\AccountErasure;
use App\Access\AccountLog;
use App\Access\AccountRights;
use App\Access\AssignmentApproval;
use App\Access\RoleRequests;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use App\Testing\TestMode;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Nach dem letzten Öffnen von Hand noch einmal öffnen, wenn sich die Person ohne eigenes Zutun nicht anmelden konnte (#484, GR11,
 * EduKSX-Architektur #401 Punkt 2). Eine Person der Kontoverwaltung nennt den Grund aus fester Liste, eine zweite prüft und bestätigt
 * ihn. Es gilt wieder die volle Frist; danach öffnet bis zur nächsten angenommenen Anmeldung niemand mehr von Hand. Ob die zweite
 * Person der Kontoverwaltung angehören muss, ist ZU PRÜFEN; bis dahin gilt es so.
 */
final class IdentReopening
{
    public const REASONS = [
        'link_missing' => 'Das Konto war nicht mit EduKSX-Ident verknüpft.',
        'locked_by_school' => 'Die Schule hatte das Konto nach dem letzten Öffnen gesperrt.',
    ];

    /** Weshalb sich das Öffnen nach Prüfung nicht beantragen oder bestätigen lässt; null = möglich. */
    public static function blockReason(User $target, ?string $reason = null): ?string
    {
        return match (true) {
            ! IdentReturn::exhausted($target) || $target->lock_reason === IdentReturn::REPLACED => 'Dieses Konto lässt sich so nicht öffnen. Bitte die Seite neu laden.',
            IdentReturn::lockedByIdent($target) => AccountAdministration::LOCKED_BY_IDENT,
            $target->ident_reviewed_reopening => 'Auch das Öffnen nach Prüfung ist gebraucht. Das Konto öffnet nur noch eine Anmeldung über EduKSX-Ident.',
            $target->ident_held !== null || IdentAbsence::pauses($target) => 'EduKSX-Ident hat zu diesem Konto etwas gemeldet. Bitte zuerst darüber entscheiden.',
            AccountErasure::isRequested($target) => 'Die Löschung ist beantragt. Bitte zuerst den Antrag ablehnen oder zurückziehen.',
            // verknüpfen kann nur, wer sich dabei anmeldet; nach der Frist gelöst, fehlte die Verknüpfung vorher nicht
            $reason === 'link_missing' && (IdentityLinks::isLinked($target->id) || self::unlinkedAfterDeadline($target)) => 'Die Verknüpfung mit EduKSX-Ident bestand bis zum Ende der Frist. Dieser Grund trifft nicht zu.',
            $reason === 'locked_by_school' && ! self::lockedSinceOpening($target) => 'Das Sicherheitsprotokoll nennt seit dem letzten Öffnen keine Sperre durch die Schule. Dieser Grund trifft nicht zu.',
            default => null,
        };
    }

    private static function unlinkedAfterDeadline(User $target): bool
    {
        // die Registry und der Core schreiben das Konto in verschiedene Spalten
        return DB::table(SecurityLog::table())->where('action', 'identity.unlinked')->where('occurred_at', '>', self::lastPeriod($target)[1])
            ->where(fn (Builder $q) => $q->where('erasable_value', strtolower($target->id))
                ->orWhere(fn (Builder $account) => $account->where('target_type', 'account')->where('target_id', strtolower($target->id))))->exists();
    }

    /**
     * Jede Sperre von Hand seit dem letzten Öffnen, auch wenn die Schule das Konto dazwischen ohne Zuordnung selbst öffnete
     * (EduKSX-Architektur #422 Punkt 5). War das Konto da schon von selbst gesperrt oder fällig, hinderte die Schule niemanden
     * (EduKSX-Architektur #426 Punkt 2); sonst liesse sich der Grund nachträglich herstellen. Das gilt bis zum nächsten Öffnen, auch
     * wenn eine Sperre aus Ident den Grund der Registry inzwischen ersetzt hat.
     */
    private static function lockedSinceOpening(User $target): bool
    {
        $byItself = false;
        foreach (self::events(['account.disabled', 'account.enabled'], $target)->where('occurred_at', '>=', self::lastPeriod($target)[0])
            ->orderBy('occurred_at')->orderBy('id')->get(['action', 'actor_type', 'details']) as $event) {
            $details = (array) json_decode((string) $event->details, true);
            $reasons = array_intersect([IdentReturn::NOT_RETURNED, IdentReturn::UNUSED], [$details['lock_reason'] ?? null, $details['previous_lock_reason'] ?? null]);
            $byItself = $event->action === 'account.disabled' && ($byItself || $reasons !== [] || ($details['overdue'] ?? false) === true);
            if ($event->action === 'account.disabled' && $event->actor_type === 'user' && ! $byItself) {
                return true;
            }
        }

        return false;
    }

    /**
     * Beginn und Ende der letzten Frist nach dem Protokoll. `disabled_at` genügt nicht: Eine Sperre in der Frist behält ihren Beginn.
     *
     * @return array{string, string} UTC wie `occurred_at`
     */
    private static function lastPeriod(User $target): array
    {
        $length = IdentReturn::LOGIN_DAYS + IdentOutage::MAX_DAYS;
        $opened = self::events(['account.enabled'], $target)->where('details', 'like', '%last_reopening%')->orderByDesc('occurred_at')->pluck('occurred_at')
            ->map(fn (mixed $at): Carbon => Carbon::parse((string) $at, 'UTC'));
        // in derselben Frist gesperrt und wieder geöffnet: Es zählt das erste Öffnen
        $start = $opened->last(fn (Carbon $at): bool => $at->gte($opened->first()?->copy()->subDays($length)));
        if (! $start instanceof Carbon) {
            $end = $target->disabled_at ?? now();

            return [self::utc($end->copy()->subDays($length)), self::utc($end)];
        }
        $end = $start->copy()->timezone((string) config('app.timezone'))->addDays(IdentReturn::LOGIN_DAYS + $target->ident_login_paused_days)->endOfDay();

        return [self::utc($start), self::utc($end)];
    }

    /** @param  list<string>  $actions */
    private static function events(array $actions, User $target): Builder
    {
        return DB::table(SecurityLog::table())->whereIn('action', $actions)->where('erasable_value', strtolower($target->id));
    }

    private static function utc(Carbon $at): string
    {
        return $at->copy()->utc()->toDateTimeString();
    }

    public static function expiresAt(User $target): ?Carbon
    {
        return $target->reopening_requested_at?->copy()->addDays(RoleRequests::validDays());
    }

    public static function isRequested(User $target): bool
    {
        return self::expiresAt($target)?->isFuture() ?? false;
    }

    /** Weshalb diese Person den Antrag nicht bestätigen kann; null = möglich. */
    public static function confirmBlockReason(User $actor, User $target): ?string
    {
        $requester = $target->reopening_requested_by_id !== null ? User::query()->find($target->reopening_requested_by_id) : null;

        return match (true) {
            ! self::isRequested($target) => 'Der Antrag ist erledigt oder verfallen.',
            $actor->is($target) => 'Über das eigene Konto entscheidet eine andere Person.',
            ! AccountRights::has($actor, 'users.manage') => 'Für diesen Schritt fehlt das Recht.',
            ! $requester instanceof User || ! $requester->isInUse() || ! AccountRights::stillHas($requester, AccountRights::has($requester, 'users.manage')) => 'Die antragstellende Person ist nicht mehr berechtigt. Bitte ablehnen und neu beantragen.',
            $actor->is($requester) => 'Die Bestätigung muss eine zweite Person geben, nicht die antragstellende.',
            // nach einem Sicherheitsvorfall ist auch dieser Weg für die sperrende Person zu (ZF9, #532)
            default => AccountAdministration::unlockProblem($actor, $target) ?? AssignmentApproval::managerBlockReason($actor, $requester->id) ?? self::blockReason($target, $target->reopening_reason),
        };
    }

    public function request(User $actor, User $target, string $reason): void
    {
        $this->denyFor($actor, $target);
        if (! array_key_exists($reason, self::REASONS)) {
            $this->deny('Bitte einen Grund aus der Liste wählen.');
        }
        DB::transaction(function () use ($actor, $target, $reason): void {
            $locked = $this->lock($target);
            $this->denyIf(self::blockReason($locked, $reason));
            $this->denyIf(self::isRequested($locked) ? 'Das Öffnen ist schon beantragt.' : null);
            $locked->forceFill(['reopening_requested_at' => now(), 'reopening_requested_by_id' => $actor->id, 'reopening_reason' => $reason])->save();
            AccountLog::log('account.reopening_requested', $locked->organization_id, AccountAdministration::actor($actor), ['user_id' => $locked->id, 'cause' => $reason]);
        });
    }

    /** Zweite Person bestätigt: Das Konto ist offen, mit voller Frist. */
    public function confirm(User $actor, User $target): void
    {
        $this->denyFor($actor, $target);
        DB::transaction(function () use ($actor, $target): void {
            $locked = $this->lock($target);
            $this->denyIf(self::confirmBlockReason($actor, $locked));
            $cause = $locked->reopening_reason;
            $due = IdentReturn::loginDueOn();
            IdentReturn::open($locked, ['due' => $due, 'last' => true]);
            $locked->forceFill(['ident_reviewed_reopening' => true])->save();
            AccountLog::log('account.enabled', $locked->organization_id, AccountAdministration::actor($actor), ['user_id' => $locked->id, 'via' => 'review', 'cause' => $cause, 'login_due_on' => $due->toDateString(), 'reopening' => $locked->ident_reopened_count]);
            Mail::to($locked->email)->queue((new AccountNoticeMail('ident_reopened_reviewed', $locked->name, dueOn: $due->format('d.m.Y')))->afterCommit());
        });
    }

    /** Ablehnen oder zurückziehen: Das Konto bleibt gesperrt. */
    public function reject(User $actor, User $target): void
    {
        $this->denyFor($actor, $target);
        DB::transaction(function () use ($actor, $target): void {
            $locked = $this->lock($target);
            $this->denyIf(self::isRequested($locked) ? null : 'Der Antrag ist erledigt oder verfallen.');
            $withdrawn = $actor->id === $locked->reopening_requested_by_id;
            $locked->forceFill(['reopening_requested_at' => null, 'reopening_requested_by_id' => null, 'reopening_reason' => null])->save();
            AccountLog::log('account.reopening_rejected', $locked->organization_id, AccountAdministration::actor($actor), ['user_id' => $locked->id, 'withdrawn' => $withdrawn]);
        });
    }

    private function lock(User $target): User
    {
        $locked = User::query()->lockForUpdate()->find($target->id);

        return $locked instanceof User ? $locked : $this->deny('Das Konto ist inzwischen gelöscht.');
    }

    private function denyFor(User $actor, User $target): void
    {
        $this->denyIf(TestMode::denial($actor, $target));
        $this->denyIf(! AccountRights::has($actor, 'users.manage') ? 'Für diesen Schritt fehlt das Recht.' : null);
        $this->denyIf($actor->is($target) ? 'Über das eigene Konto entscheidet eine andere Person.' : null);
    }

    private function denyIf(?string $reason): void
    {
        if ($reason !== null) {
            $this->deny($reason);
        }
    }

    private function deny(string $message): never
    {
        throw ValidationException::withMessages(['account' => $message]);
    }
}
