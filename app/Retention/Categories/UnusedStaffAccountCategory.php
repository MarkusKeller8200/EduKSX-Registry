<?php

namespace App\Retention\Categories;

use App\Access\AccountAdministration;
use App\Access\AccountLog;
use App\Access\AccountRights;
use App\Access\Ident\IdentReturn;
use App\Access\Ident\IdentRoles;
use App\Access\RoleModel;
use App\Mail\AccountNoticeMail;
use App\Models\User;
use App\Retention\OrganizationRetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Federation\Federation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Ungenutzte Konten der Verwaltung Sek sperren (#432 O2, Auflage 1314, Entscheid 23.12.2026): 12 Monate ohne Anmeldung, nicht mit
 * EduKSX-Ident verknüpft und ohne wirksame Zuweisung. Solche Konten erreicht der Bestandsabgleich nicht. Konten ohne eigenes
 * Passwort, die erst über Ident entstanden, zählen auch verknüpft (Auflage 1448). Gelöscht werden sie
 * danach wie jedes gesperrte Konto, frühestens 30 Tage später und nur nach Prüfung durch die Schule (#436).
 *
 * Nur im neuen Rollenmodell; im bisherigen hat jedes Konto eine Rolle. Nie: Testpersonen, Notfallkonten und Konten, die noch
 * als geschützt gelten, sowie nach dem letzten Öffnen von Hand bis zum Ende der Frist (#481, 1472). Eine Änderung am Konto, z. B. Entsperren, gibt 30 Tage Zeit für die Anmeldung.
 */
final class UnusedStaffAccountCategory implements OrganizationRetentionCategory
{
    private const GRACE_DAYS = 30;

    /** Der Core speichert die Konto-ID als Text */
    private const ID = 'cast(users.id as varchar)';

    public function key(): string
    {
        return 'staff_lock';
    }

    public function process(CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        if (! RoleModel::active()) {
            return $count;
        }
        foreach ($this->candidates($asOf)->orderBy('id')->pluck('id') as $id) {
            if (! $apply) {
                $count->tally(null);

                continue;
            }
            try {
                $locked = DB::transaction(function () use ($id, $asOf): bool {
                    $user = $this->candidates($asOf)->whereKey($id)->lockForUpdate()->first();
                    if (! $user instanceof User) {
                        return false;
                    }
                    $viaIdent = $user->isIdentOnly() || $user->ident_hold_only_on !== null;   // das Sperren leert den Vermerk
                    $user->forceFill(['disabled_at' => now(), 'lock_reason' => IdentReturn::UNUSED]
                        + (IdentRoles::leads() ? ['ident_reopened_count' => $user->ident_reopened_count ?? 0] : []))->save();
                    app(AccountAdministration::class)->endSessions($user);
                    AccountLog::log('account.disabled', $user->organization_id, null, ['user_id' => $user->id, 'via' => 'retention', 'lock_reason' => IdentReturn::UNUSED]);
                    Mail::to($user->email)->queue((new AccountNoticeMail($viaIdent ? 'ident_unused_disabled' : 'unused_disabled', $user->name))->afterCommit());

                    return true;
                });
                if ($locked) {
                    $count->tally(null);
                }
            } catch (Throwable $e) {
                $count->failed++;
                $count->errors[class_basename($e)] = true;
            }
        }

        return $count;
    }

    /** @return Builder<User> */
    private function candidates(CarbonImmutable $asOf): Builder
    {
        $before = $asOf->subMonths(RetentionDates::int('staff_lock_months_after_login', 12));
        $query = AccountRights::staffAccounts()->where('organization_id', Organization::id())->whereNull('disabled_at')
            ->where(fn (Builder $q) => $q->whereNull('protected_until')->orWhere('protected_until', '<=', $asOf))
            // nach Ablauf sperrt IdentReturn::expire() mit der passenden Mitteilung (1479)
            ->where(fn (Builder $q) => $q->where('ident_last_reopening', false)->orWhereNull('ident_login_due_on'))
            ->where('created_at', '<=', $before)
            ->where('updated_at', '<=', $asOf->subDays(self::GRACE_DAYS))
            ->where(fn (Builder $q) => $q->whereNull('last_login_on')->orWhere('last_login_on', '<=', $before->toDateString()))
            ->where(fn (Builder $q) => $q->whereNotNull('ident_only_at')->orWhereNotNull('ident_hold_only_on')   // nur noch für den Halt, auch verknüpft (#508)
                ->orWhereNotExists(fn (QueryBuilder $l) => $l->from(Federation::TABLE)->whereRaw('account_id = '.self::ID)));
        if (IdentRoles::leads()) {
            return $query;   // lokale Zuweisungen ruhen (MX9)
        }

        return $query->whereNotExists(fn (QueryBuilder $q) => $q->from('access_assignments')->whereRaw('subject = '.self::ID)
            ->whereIn('state', [Assignments::REQUESTED, Assignments::ACTIVE, Assignments::SUSPENDED])->whereNull('dormant_at')
            ->where(fn (QueryBuilder $v) => $v->whereNull('valid_until')->orWhere('valid_until', '>', $asOf->utc()->toDateTimeString())));
    }
}
