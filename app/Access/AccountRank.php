<?php

namespace App\Access;

use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\PlatformAssignments;
use EduKSX\Core\Access\RoleMapping;
use EduKSX\Core\Access\RoleMappings;
use EduKSX\Core\Accounts\AccountRank as CoreAccountRank;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Rang eines Kontos fürs Sperren und Zurücksetzen (#532; EduKSX-Architektur KONZEPT-ANMELDUNG ZF8 bis ZF10): Er entscheidet statt
 * eines Vergleichs aller Rechte. Welche Rechte welchen Rang ergeben, steht im Manifest (config/access/core.php), auch solange
 * das bisherige Rollenmodell gilt. Es zählt der höchste Rang der letzten DAYS Tage, im Zweifel der höhere: beantragte,
 * künftige, gesperrte, ruhende und in dieser Zeit beendete Zuweisungen zählen mit. Der Rang gibt nie ein Recht und steht nie
 * in einer Meldung.
 *
 * Grundlage ist der Rang des Core ({@see CoreAccountRank}, #1048); die Registry kennt dazu die bisherigen Rollen und stuft nur höher ein, nie tiefer.
 */
final class AccountRank
{
    /** kein privilegiertes Recht: eine Person setzt zurück */
    public const BASIC = 1;

    /** privilegierte, besondere oder erhöht geschützte Rechte: nur zu zweit und mit Code */
    public const PROTECTED = 2;

    /** Kontoverwaltung, Rechteverwaltung, Genehmigung: nur auf dem Server */
    public const ADMINISTRATION = 3;

    /** Notfallkonten und Plattformrollen: nie hier */
    public const PLATFORM = 4;

    public const DAYS = 7;

    /** Rechte der Konten- und der Rechteverwaltung */
    private const ADMINISTRATIVE = ['users.manage', 'roles.confirm', 'accounts.view', 'accounts.lock', 'accounts.reset_factor', 'transition_assignments.grant'];

    /** Bisherige Rolle → Rollen im Manifest, wenn sie dort nicht gleich heissen */
    private const SUCCESSORS = [
        User::PRIMARY_OFFICE_ADMIN => ['primary_office', 'primary_staff_manager'],
        'editor' => ['editor', 'primary_office_inviter'],
        'secretariat' => ['secretariat', 'primary_office_inviter', 'transition_access_reviewer'],
    ];

    public static function of(User $user): int
    {
        if ($user->isEmergency() || self::hasPlatformRole($user)) {
            return self::PLATFORM;
        }
        // die Rollen kennt nur Ident: im Zweifel der höhere Rang
        if (AccountRights::managedInIdent($user)) {
            return self::ADMINISTRATION;
        }

        return max(CoreAccountRank::of($user->id), self::ofRole($user), self::ofAssignments($user), $user->hasProtectedRights() ? self::PROTECTED : self::BASIC);
    }

    private static function ofRole(User $user): int
    {
        $since = now()->subDays(self::DAYS);
        // seit kurzem ohne erweiterte Rolle: Welche es war, steht nicht am Konto
        if ($user->protected_at?->gt($since) === true || in_array($user->role, ['admin', User::TEST_ALL], true)) {
            return self::ADMINISTRATION;
        }
        $roles = $user->subject_access_at !== null ? [$user->role, User::SUBJECT_ACCESS] : [$user->role];
        $rank = $user->role_changed_at?->gt($since) === true ? self::PROTECTED : self::BASIC;
        $manifest = (array) config('access.core');
        foreach ($roles as $role) {
            foreach (self::SUCCESSORS[$role] ?? [$role] as $name) {
                $rank = max($rank, self::ofAbilities($manifest, $manifest['roles'][$name] ?? null));
            }
        }

        return $rank;
    }

    private static function ofAssignments(User $user): int
    {
        if (config('eduksx.access_admin.enabled') !== true) {
            return self::BASIC;
        }
        $functions = DB::table('access_assignments')->where('organization_id', $user->organization_id)->where('subject', $user->id)
            ->where(fn (Builder $q) => $q->whereIn('state', [Assignments::REQUESTED, Assignments::ACTIVE, Assignments::SUSPENDED])
                ->orWhere(fn (Builder $q) => $q->where('state', '!=', Assignments::REJECTED)->where('ended_at', '>', now()->utc()->subDays(self::DAYS)->toDateTimeString())))
            ->distinct()->pluck('function_role')->map(strval(...))->all();
        if ($functions === []) {
            return self::BASIC;
        }
        // die Zuordnung der Schule; vor dem Umschalten jene aus der Vorlage
        $manifest = AccessFunctions::open() ? RoleMappings::manifest(Organization::id()) : (array) config('access.core');
        $rank = self::BASIC;
        foreach ($functions as $function) {
            $rank = max($rank, match (true) {
                $function === Assignments::ORG_ADMIN => self::ADMINISTRATION,
                in_array($function, AuditHoldArea::ROLES, true) => self::PROTECTED,
                default => self::BASIC,
            }, self::ofAbilities($manifest, RoleMapping::abilities($manifest, (array) ($manifest['function_roles'] ?? []), $function)));
        }

        return $rank;
    }

    /**
     * @param  array<array-key, mixed>  $manifest
     * @param  array<array-key, string>|null  $abilities  null = Rolle unbekannt, im Zweifel geschützt
     */
    private static function ofAbilities(array $manifest, ?array $abilities): int
    {
        if ($abilities === null) {
            return self::PROTECTED;
        }
        if (array_intersect($abilities, self::ADMINISTRATIVE) !== []) {
            return self::ADMINISTRATION;
        }

        return array_any($abilities, function (string $ability) use ($manifest): bool {
            $definition = (array) ($manifest['abilities'][$ability] ?? []);

            return ($definition['protection'] ?? null) !== 'normal' || ($definition['sensitive'] ?? false) === true || ($definition['elevated'] ?? false) === true;
        }) ? self::PROTECTED : self::BASIC;
    }

    private static function hasPlatformRole(User $user): bool
    {
        return config('eduksx.access_admin.enabled') === true && DB::table(PlatformAssignments::TABLE)->where('actor', 'person')->where('subject', $user->id)
            ->whereNotIn('state', [Assignments::REJECTED])->where(fn (Builder $q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', now()->utc()->subDays(self::DAYS)->toDateTimeString()))->exists();
    }
}
