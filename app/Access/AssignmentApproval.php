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
            $held = RoleModel::approverHeldFor($actor, min(29, max(1, $days)));
            if ($held !== null || ! RoleModel::withoutRealData()) {
                return $held === true;
            }

            return DB::table(Federation::TABLE)->where('issuer', IdentAccounts::issuer())->where('account_id', $actor->id)
                ->where('linked_at', '<=', now()->subDays($days))->exists();
        }
        $functions = array_values(array_filter(AccessFunctions::assignable(), fn (string $function): bool => AccessAdministration::grants($function, AccessAdministration::APPROVALS_APPROVE)));
        $now = now()->utc();

        return DB::table('access_assignments')->where('organization_id', Organization::id())->where('subject', $actor->id)
            ->whereIn('function_role', $functions)->where('state', Assignments::ACTIVE)->whereNull('dormant_at')
            ->where('valid_from', '<=', $now->copy()->subDays($days)->toDateTimeString())
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now->toDateTimeString()))
            // Entsperren beginnt die Frist neu (MX22)
            ->where(fn (Builder $q) => $q->whereNull('resumed_at')->orWhere('resumed_at', '<=', $now->copy()->subDays($days)->toDateTimeString()))
            ->where(DB::raw('coalesce(decided_at, created_at)'), '<=', $now->copy()->subDays($days)->toDateTimeString())->exists();
    }
}
