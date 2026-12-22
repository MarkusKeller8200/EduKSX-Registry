<?php

namespace App\Access;

use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\AccessAdministration;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\LastOrgAdminSuspended;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View as ViewFactory;
use Illuminate\View\View;

/**
 * Halt im Sicherheitsprotokoll (#415, KONZEPT-ADMIN AD30): Anschluss der Seiten «Halt», «Zuweisungen» und
 * «Überprüfung» aus eduksx/core. Die Regeln (Recht, zweite Person, Fristen) setzt der Core durch; hier steht nur, wer
 * handelt, welche Rollen wählbar sind und welche Menüpunkte eine Person sieht.
 *
 * Die Zuweisungen gelten nur auf diesen Seiten. Die Rechte der Registry kommen weiter aus `users.role`.
 */
final class AuditHoldArea
{
    /**
     * Wählbare Funktionsrollen: Verwaltung der Zuweisungen, Genehmigung als zweite Person und die beiden Rollen mit dem
     * Recht `access.audit.hold`.
     */
    public const ROLES = ['org_admin', 'board.president', 'governance.data_protection_officer', 'governance.security_officer'];

    /** Einzige Art des Geltungsbereichs: die ganze Schule. */
    public const SCOPE = 'organization';

    public static function register(): void
    {
        AccessAdmin::using(static function (Request $request): ?array {
            $user = $request->user();

            return $user instanceof User && self::eligible($user)
                ? ['organization' => Organization::id(), 'account' => $user->id]
                : null;
        });
        ViewFactory::composer('eduksx::access.assignments', static fn (View $view): View => $view
            ->with('roles', self::ROLES)
            ->with('scopeTypes', [self::SCOPE]));
    }

    /** Aktive Konten der Verwaltung Sek; nie Konten einer Primarschulgemeinde. */
    public static function eligible(User $user): bool
    {
        return $user->isActive() && ! $user->isPrimaryOffice() && $user->organization_id === Organization::id();
    }

    /**
     * Hat das Konto eine beantragte, wirksame oder gesperrte Zuweisung? Dann gilt es als geschütztes Konto
     * (User::isProtectedAccount).
     */
    public static function assigned(User $user): bool
    {
        return config('eduksx.access_admin.enabled') === true && DB::table('access_assignments')
            ->where('organization_id', $user->organization_id)->where('subject', $user->id)
            ->whereIn('state', [Assignments::REQUESTED, Assignments::ACTIVE, Assignments::SUSPENDED])->exists();
    }

    /**
     * Konto gesperrt: Seine Zuweisungen ruhen ab sofort, offene Anträge dieser Person lassen sich nicht mehr bestätigen.
     * Das Entsperren in der Registry hebt das nicht auf; das tut eine andere berechtigte Person unter «Zuweisungen».
     * Trifft es das letzte wirksame `org_admin`, meldet es die Registry wie der Core (AccessLocks::suspendAccount).
     */
    public static function lock(User $user): void
    {
        if (! AccessAdmin::available() || ! self::assigned($user) || AccessState::isBlocked($user->organization_id, AccessState::ACCOUNT, $user->id)) {
            return;
        }
        $last = DB::transaction(function () use ($user): ?string {
            $last = null;
            foreach (Assignments::effective($user->organization_id, $user->id) as $id => $assignment) {
                if ($assignment->functionRole === Assignments::ORG_ADMIN && Assignments::others($user->organization_id, $id, [Assignments::ORG_ADMIN]) === 0) {
                    $last = $id;
                }
            }
            AccessState::record($user->organization_id, AccessState::ACCOUNT, 'locked', $user->id);
            SecurityLog::record('access.account.suspended', $user->organization_id, ['account' => $user->id, 'via' => 'account_disabled']);
            if ($last !== null) {
                SecurityLog::record('access.assignment.last_admin_suspended', $user->organization_id, ['assignment_id' => $last]);
            }

            return $last;
        });
        if ($last !== null) {
            LastOrgAdminSuspended::dispatch($user->organization_id, $last);
        }
    }

    /**
     * Menüpunkte nach den wirksamen Zuweisungen. Ohne Zuweisung bleibt es bei einer kleinen Abfrage je Seite.
     *
     * @return array<string, bool>
     */
    public static function links(User $user): array
    {
        $can = fn (string ...$rights): bool => array_any($rights,
            fn (string $right): bool => AccessAdmin::allows(Organization::id(), $user->id, $right));
        $open = config('eduksx.access_admin.enabled') === true && self::eligible($user)
            && DB::table('access_assignments')->where('organization_id', Organization::id())->where('subject', $user->id)
                ->where('state', Assignments::ACTIVE)->exists()
            && AccessAdmin::available();

        return [
            'audit_holds.open' => $open && $can(AccessAdministration::AUDIT_HOLD),
            'access_assignments.open' => $open && $can(AccessAdministration::ASSIGNMENTS_READ, AccessAdministration::ASSIGNMENTS_CREATE,
                AccessAdministration::APPROVALS_REVIEW, AccessAdministration::APPROVALS_APPROVE),
            'access_reviews.open' => $open && $can(AccessAdministration::REVIEWS_MANAGE),
        ];
    }
}
