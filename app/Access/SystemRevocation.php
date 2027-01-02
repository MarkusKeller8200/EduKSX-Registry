<?php

namespace App\Access;

use App\Support\Organization;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Zuweisungen im Rollenmodell beenden, wenn nicht eine Person entscheidet, sondern eine Frist oder das Ende einer Lieferung (#616,
 * #1031), wie der Core eine ruhende beendet: Anträge werden abgelehnt, wirksame und gesperrte entzogen. Nur in einer Transaktion.
 */
final class SystemRevocation
{
    /** @param  'retention'|'delivery_review'  $via */
    public static function ofAccount(string $userId, string $via): void
    {
        self::end(fn (Builder $q): Builder => $q->where('subject', $userId), $via);
    }

    /**
     * @param  list<string>  $ids
     * @param  'retention'|'delivery_review'  $via
     */
    public static function of(array $ids, string $via): void
    {
        if ($ids !== []) {
            self::end(fn (Builder $q): Builder => $q->whereIn('id', $ids), $via);
        }
    }

    /** @param \Closure(Builder): Builder $which */
    private static function end(\Closure $which, string $via): void
    {
        if (AccessState::enabled() && AccessState::local()) {
            AccessState::hold(Organization::id());   // zuerst die Organisation, wie jeder Schritt des Core
        }
        $rows = $which(DB::table('access_assignments')->where('actor', Assignment::PERSON))
            ->whereIn('state', [Assignments::REQUESTED, Assignments::ACTIVE, Assignments::SUSPENDED])->orderBy('id')->lockForUpdate()->get(['id', 'organization_id', 'state']);
        $now = now()->utc()->startOfSecond();
        foreach ($rows as $row) {
            $open = $row->state === Assignments::REQUESTED;
            DB::table('access_assignments')->where('id', $row->id)->update([
                ...($open ? ['state' => Assignments::REJECTED, 'decided_by_id' => 'system', 'decided_at' => $now] : ['state' => Assignments::REVOKED, 'ended_by_id' => 'system', 'ended_at' => $now]),
                'updated_at' => $now, 'updated_by_id' => 'system', 'lock_version' => DB::raw('lock_version + 1'),
            ]);
            if (AccessState::enabled() && AccessState::local()) {
                AccessState::record((string) $row->organization_id, AccessState::ASSIGNMENT, 'revoked', (string) $row->id);
            }
            SecurityLog::step($open ? 'access.assignment.rejected' : 'access.assignment.revoked', ['type' => 'assignment', 'id' => (string) $row->id], 'ok',
                (string) $row->organization_id, ['via' => $via], null, Actor::system());
        }
    }
}
