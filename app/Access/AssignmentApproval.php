<?php

namespace App\Access;

use App\Models\User;
use App\Support\Organization;
use App\Testing\TestMode;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\AccessAdministration;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentAccounts;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Wer als zweite Person genehmigen darf, zusätzlich zu den Regeln des Core (#322 M19, Auflage 1328): nicht, wer das
 * Recht dazu erst seit kurzem hat oder von der antragstellenden Person angelegt wurde (gegen Strohmann-Konten). Die
 * antragstellende Person ist zu diesem Zeitpunkt noch berechtigt.
 */
final class AssignmentApproval
{
    public static function blockReason(User $actor, ?string $requesterId, string $requesterRight = AccessAdministration::ASSIGNMENTS_CREATE): ?string
    {
        $reason = RoleRequests::secondPersonBlockReason($actor, $requesterId);
        if ($reason !== null) {
            return $reason;
        }
        $days = max(0, (int) config('registry.accounts.approver_role_days', 7));
        if (! self::approverSince($actor, $days)) {
            return 'Wer erst seit weniger als '.$days.' Tagen genehmigen darf, bestätigt noch keine Anträge.';
        }
        $requester = $requesterId !== null ? User::query()->find($requesterId) : null;
        if (! $requester instanceof User || ! $requester->isActive() || ! AccountRights::stillHas($requester, AccessAdmin::allows(Organization::id(), $requester->id, $requesterRight))) {
            return 'Die antragstellende Person ist nicht mehr berechtigt. Den Antrag bitte ablehnen und neu stellen.';
        }

        return self::testModeProblem($actor, $requester);
    }

    /** Zweite Person beim Öffnen eines Kontos nach Prüfung: Auch die Kontoverwaltung muss sie schon so lange haben. */
    public static function managerBlockReason(User $actor, string $requesterId): ?string
    {
        $days = max(0, (int) config('registry.accounts.approver_role_days', 7));

        return RoleRequests::secondPersonBlockReason($actor, $requesterId)
            ?? (! RoleModel::active() || self::managerSince($actor, $days) ? null : 'Wer erst seit weniger als '.$days.' Tagen Konten verwaltet, bestätigt noch keine Anträge.');
    }

    /** Testpersonen handeln nur für Testpersonen (Auflage 109). */
    public static function testModeProblem(User $actor, ?User $target): ?string
    {
        return TestMode::denial($actor, $target);
    }

    /**
     * In einer Sitzung über Ident zählt der Tag aus dem Token (EduKSX-Architektur MX22, Auflage 1381); er steht nur
     * im verschlüsselten Zustand der Sitzung. Übergang ohne echte Daten: Nennt Ident den Tag noch nicht, zählt, seit wann das Konto verknüpft ist. Sonst
     * gilt die Frist ohne diesen Tag als nicht erfüllt.
     */
    private static function approverSince(User $actor, int $days): bool
    {
        if (RoleModel::viaIdent($actor)) {
            return self::sinceIdent($actor, RoleModel::approverHeldFor($actor, min(29, max(1, $days))), $days);
        }
        $functions = array_values(array_filter(AccessFunctions::assignable(), fn (string $function): bool => AccessAdministration::grants($function, AccessAdministration::APPROVALS_APPROVE)));

        return self::assignedSince($actor, $days, fn (Builder $q) => $q->whereIn('function_role', $functions));
    }

    private static function managerSince(User $actor, int $days): bool
    {
        if (RoleModel::viaIdent($actor)) {
            return self::sinceIdent($actor, RoleModel::managerHeldFor($actor, min(29, max(1, $days))), $days);
        }

        return self::assignedSince($actor, $days, fn (Builder $q) => $q->whereIn('id', RoleModel::managerAssignments($actor)));
    }

    /** @param bool|null $held null, wenn Ident den Tag nicht nennt */
    private static function sinceIdent(User $actor, ?bool $held, int $days): bool
    {
        if ($held !== null || ! RoleModel::withoutRealData()) {
            return $held === true;
        }

        return DB::table(Federation::TABLE)->where('issuer', IdentAccounts::issuer())->where('account_id', $actor->id)
            ->where('linked_at', '<=', now()->subDays($days))->exists();
    }

    /** @param \Closure(Builder): Builder $which welche Zuweisungen zählen */
    private static function assignedSince(User $actor, int $days, \Closure $which): bool
    {
        $now = now()->utc();

        return DB::table('access_assignments')->where('organization_id', Organization::id())->where('subject', $actor->id)
            ->where($which)->where('state', Assignments::ACTIVE)->whereNull('dormant_at')
            ->where('valid_from', '<=', $now->copy()->subDays($days)->toDateTimeString())
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now->toDateTimeString()))
            // Entsperren beginnt die Frist neu (MX22)
            ->where(fn (Builder $q) => $q->whereNull('resumed_at')->orWhere('resumed_at', '<=', $now->copy()->subDays($days)->toDateTimeString()))
            ->where(DB::raw('coalesce(decided_at, created_at)'), '<=', $now->copy()->subDays($days)->toDateTimeString())->exists();
    }
}
