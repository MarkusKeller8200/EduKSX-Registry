<?php

namespace App\Access;

use App\Access\Ident\IdentNewAccounts;
use App\Access\Ident\IdentRoles;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\AccessAdministration;
use EduKSX\Core\Access\AccessGates;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\ApprovingAuthority;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\AuditHolds;
use EduKSX\Core\Access\ClaimAuthority;
use EduKSX\Core\Access\LastOrgAdminSuspended;
use EduKSX\Core\Access\RoleClaim;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View as ViewFactory;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Halt im Sicherheitsprotokoll (#415, KONZEPT-ADMIN AD30): Anschluss der Seiten «Halt», «Zuweisungen» und
 * «Überprüfung» aus eduksx/core, dazu «Schulpräsidium» (#1048). Die Regeln (Recht, zweite Person, Fristen) setzt der Core durch; hier steht nur, wer
 * handelt, welche Rollen wählbar sind und welche Menüpunkte eine Person sieht.
 *
 * Bis zum Umschalten auf das neue Rollenmodell ({@see RoleModel}) gelten die Zuweisungen nur auf diesen Seiten.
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
            ->with('roles', array_combine($functions = AccessFunctions::assignable(), array_map(AccessFunctions::label(...), $functions)))
            ->with('scopeTypes', [self::SCOPE]));
        ViewFactory::composer('eduksx::access.proposals', static fn (View $view): View => $view
            ->with('accounts', User::query()->with('municipality')->where('organization_id', Organization::id())
                ->whereKey(array_column((array) $view->getData()['proposals'], 'subject'))->get()->keyBy('id'))
            ->with('end', AccessFunctions::schoolYearEnd()));
    }

    /**
     * Personen zu den Kennungen auf den Seiten «Zuweisungen» und «Überprüfung»: Wer Funktionen vergibt oder genehmigt,
     * muss wissen, für wen (#322).
     *
     * @param  mixed  ...$found  Einträge mit `account` oder eine einzelne Kennung, wie sie die Seiten des Core erhalten
     * @return list<array{id: string, name: string, role: string}>
     */
    public static function people(mixed ...$found): array
    {
        $ids = [];
        foreach ($found as $item) {
            $ids = [...$ids, ...(is_array($item) ? array_column($item, 'account') : [$item])];
        }
        $ids = array_values(array_unique(array_filter($ids, fn (mixed $id): bool => is_string($id) && Str::isUuid($id))));

        return $ids === [] ? [] : array_values(User::query()->with('municipality')->where('organization_id', Organization::id())->whereKey($ids)->orderBy('name')->get()
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name,
                'role' => AccountRights::label($user).($user->municipality !== null ? ' ('.$user->municipality->name.')' : '')])->all());
    }

    /** Aktive Konten der Verwaltung Sek; nie Notfallkonten, Konten einer Primarschulgemeinde und keine mit gesperrten lokalen Rollen (1384). */
    public static function eligible(User $user): bool
    {
        return $user->isActive() && ! $user->isUnconfirmed() && ! $user->isEmergency() && ! $user->isPrimaryOffice() && $user->organization_id === Organization::id() && ! RoleModel::withheld($user);
    }

    /**
     * Hat das Konto eine Zuweisung mit erweiterten Rechten, beantragt, wirksam, gesperrt oder erst seit kurzem entzogen?
     * Dann gilt es als geschütztes Konto (User::isProtectedAccount, Auflage 1328).
     */
    public static function protects(User $user): bool
    {
        $hours = max(1, (int) config('registry.accounts.downgrade_protection_hours', 24));

        return config('eduksx.access_admin.enabled') === true && DB::table('access_assignments')
            ->where('organization_id', $user->organization_id)->where('subject', $user->id)->whereIn('function_role', AccessFunctions::elevated())
            ->where(fn (Builder $q) => $q->whereIn('state', [Assignments::REQUESTED, Assignments::ACTIVE, Assignments::SUSPENDED])
                ->orWhere('ended_at', '>', now()->utc()->subHours($hours)->toDateTimeString()))->exists();
    }

    /** Hat das Konto eine beantragte, wirksame oder gesperrte Zuweisung? */
    public static function assigned(User $user): bool
    {
        return config('eduksx.access_admin.enabled') === true && DB::table('access_assignments')
            ->where('organization_id', $user->organization_id)->where('subject', $user->id)
            ->whereIn('state', [Assignments::REQUESTED, Assignments::ACTIVE, Assignments::SUSPENDED])->exists();
    }

    /** Hatte das Konto seit diesem Zeitpunkt eine Zuweisung mit erweiterten Rechten, auch eine inzwischen beendete? (#436) */
    public static function assignedSince(User $user, Carbon $since): bool
    {
        $before = $since->copy()->utc()->toDateTimeString();

        return config('eduksx.access_admin.enabled') === true && DB::table('access_assignments')
            ->where('organization_id', $user->organization_id)->where('subject', $user->id)->where('state', '!=', Assignments::REJECTED)
            ->whereIn('function_role', AccessFunctions::elevated())
            ->where(fn (Builder $q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $before))
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $before))->exists();
    }

    /** Hatte dieses Konto als einziges die Verwaltung der Zuweisungen (`org_admin`)? Vor der Löschung melden (#436, 1297). */
    public static function isLastOrgAdmin(User $user): bool
    {
        if (! AccessAdmin::available()) {
            return false;
        }

        return DB::table('access_assignments')->where('organization_id', $user->organization_id)->where('subject', $user->id)
            ->where('function_role', Assignments::ORG_ADMIN)->whereIn('state', [Assignments::ACTIVE, Assignments::SUSPENDED])->whereNull('dormant_at')->exists()
            && DB::transaction(fn (): int => Assignments::others($user->organization_id, '', [Assignments::ORG_ADMIN])) === 0;
    }

    /** Ist dieses noch offene Konto das einzige mit wirksamem `org_admin` für die ganze Schule? Vor dem Sperren (#532), in einer Transaktion. */
    public static function isOnlyOrgAdmin(User $user): bool
    {
        if (! AccessAdmin::available()) {
            return false;
        }
        $organization = (string) $user->organization_id;
        $all = Assignments::others($organization, '', [Assignments::ORG_ADMIN]);
        $own = 0;
        foreach (array_keys(Assignments::effective($organization, $user->id)) as $id) {
            $own += $all - Assignments::others($organization, (string) $id, [Assignments::ORG_ADMIN]);   // 1, wenn diese zählt
        }

        return $own > 0 && $all === $own;
    }

    /**
     * Offener Antrag auf einen Halt, den das Konto gestellt hat oder der es nennt: Die Löschung würde ihn verwerfen (#436).
     * Anträge auf Verlängern oder Aufheben nennen nur den Halt; dessen Einträge bleiben ohnehin geschützt (1285).
     */
    public static function hasOpenHoldRequest(User $user): bool
    {
        return DB::table(AuditHolds::TABLE)->where('state', 'open')->get(['requested_by_id', 'payload'])
            ->contains(fn (object $row): bool => str_contains(strtolower($row->requested_by_id.' '.$row->payload), strtolower($user->id)));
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
            AccountLog::record('access.account.suspended', $user->organization_id, ['user_id' => $user->id, 'via' => 'account_disabled']);
            if ($last !== null) {
                SecurityLog::record('access.assignment.last_admin_suspended', $user->organization_id, ['assignment_id' => $last]);
            }

            return $last;
        });
        if ($last !== null) {
            LastOrgAdminSuspended::dispatch($user->organization_id, $last);
        }
    }

    /** Schulpräsidium (#1048), wie die Seite des Core es prüft: in einer Sitzung über Ident nach dem geprüften Token dieser Anfrage. */
    private static function isAuthority(User $user): bool
    {
        if (! RoleModel::viaIdent($user)) {
            return ApprovingAuthority::is(Organization::id(), $user->id);
        }
        $claim = request()->attributes->get(AccessGates::ROLE_CLAIM);

        return $claim instanceof RoleClaim && ApprovingAuthority::is(Organization::id(), $claim);
    }

    /** Halt mit dem geprüften Token dieser Anfrage, wie AccessHoldsController (HI10). */
    private static function holdsViaIdent(): bool
    {
        $claim = request()->attributes->get(AccessGates::ROLE_CLAIM);

        return $claim instanceof RoleClaim && ClaimAuthority::usable($claim, Organization::id())
            && ClaimAuthority::templateEntry($claim, AccessAdministration::AUDIT_HOLD) !== null;
    }

    /**
     * Ist die Person über Ident nur für den Halt angemeldet (GR11, EduKSX-Architektur #422 Punkt 2)? Kommt in der Sitzung eine
     * andere Funktion dazu, gilt sie erst mit der nächsten Anmeldung.
     */
    public static function only(User $user): bool
    {
        if (! RoleModel::viaIdent($user) || ! IdentRoles::leads() || $user->isPrimaryOffice()) {
            return false;
        }
        $claim = request()->attributes->get(AccessGates::ROLE_CLAIM);
        $roles = $claim instanceof RoleClaim ? array_column($claim->entriesAt(now()->toDateTimeImmutable()), 'role') : [];

        return $user->ident_hold_only_on !== null || IdentNewAccounts::onlyHold($roles);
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
        // Schritte an Zuweisungen und der Halt gehen auch mit Rechten aus dem Token von Ident (Core MX11, HI10), die übrigen Seiten nur mit lokalen
        $canAssign = fn (string ...$rights): bool => array_any($rights,
            fn (string $right): bool => AccessAdmin::allowsAssignments(Organization::id(), $user->id, $right));
        $open = config('eduksx.access_admin.enabled') === true && self::eligible($user)
            && (RoleModel::viaIdent($user)
                || DB::table('access_assignments')->where('organization_id', Organization::id())->where('subject', $user->id)
                    ->where('state', Assignments::ACTIVE)->whereNull('dormant_at')->exists())
            && AccessAdmin::available();
        $others = $open && ! self::only($user);

        return [
            'audit_holds.open' => $open && (RoleModel::viaIdent($user) ? self::holdsViaIdent() : $can(AccessAdministration::AUDIT_HOLD)),
            'access_assignments.open' => $others && $canAssign(AccessAdministration::ASSIGNMENTS_READ, AccessAdministration::ASSIGNMENTS_CREATE,
                AccessAdministration::APPROVALS_REVIEW, AccessAdministration::APPROVALS_APPROVE),
            'access_reviews.open' => $others && $canAssign(AccessAdministration::REVIEWS_MANAGE),
            'access_authority.open' => $others && self::isAuthority($user),
            'access_proposals.open' => $others && AccessFunctions::open() && $can(AccessAdministration::ASSIGNMENTS_CREATE),
            'access_mapping.open' => $others && AccessFunctions::open() && $can(AccessAdministration::MAPPINGS_READ),
            'access_release.open' => $others && AccessFunctions::open() && $can(AccessAdministration::MAPPINGS_READ, AccessAdministration::APPROVALS_APPROVE),
        ];
    }
}
