<?php

namespace App\Access;

use App\Models\User;
use App\Support\Organization;
use App\Transition\Delivery\DeliveryReviewRoles;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\Assignments;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Rückweg vom neuen Rollenmodell zu den bisherigen Rollen (#322, Plan 322 M12, Auflage 1327). Niemand erhält mehr, als vor
 * dem Umschalten galt und seither bestätigt blieb:
 *
 * - Eine bisherige Rolle gilt nur, wenn alle Funktionen, die daraus entstanden, zugewiesen und wirksam sind.
 * - Konten, die zwischen dem ersten Umschalten und dem Abschluss des Rückwegs angelegt wurden, haben keine Rechte.
 * - Was nach dem Vermerk des Rückwegs ({@see RoleModel::ENDED}) neu vergeben wird, gilt wie früher.
 */
final class RoleReturn
{
    /** Ohne feste Zuordnung (config/eduksx.php › access_takeover): Die Schule wählte die Funktion, eine davon genügt. */
    private const ANY_OF = [
        'special_needs' => ['administration.special_needs', 'pedagogy.special_needs_teacher'],
        'reader' => ['administration.clerk', 'administration.pupils', 'administration.pupils_head', 'administration.special_needs', 'pedagogy.special_needs_teacher', 'pedagogy.principal'],
    ];

    /**
     * Bisherige Rollen, die nach dem Rückweg noch gelten.
     *
     * @param  list<string>  $roles
     * @return list<string>
     */
    public static function kept(User $user, array $roles, string $since, ?string $ended): array
    {
        // Testpersonen gibt es nur im Testmodus; ihre Rollen sind fest
        if ($user->is_test_persona || $roles === []) {
            return $roles;
        }
        try {
            if ($ended !== null && $user->created_at?->greaterThan(Carbon::parse($ended)) === true) {
                return $roles;   // nach dem Rückweg angelegt
            }
            $functions = self::functions($user);
            $created = $user->created_at === null || $user->created_at->greaterThanOrEqualTo(Carbon::parse($since));

            return array_values(array_filter($roles, fn (string $role): bool => self::renewed($user, $role, $ended) || (! $created && self::confirmed($role, $functions))));
        } catch (Throwable $e) {
            report($e);

            return [];   // im Zweifel keine Rechte (R34)
        }
    }

    /** @return list<string> Funktionen, die für das Konto jetzt wirken */
    public static function functions(User $user): array
    {
        // Grundzuweisungen von Freigaben (#1031) bestätigen keine bisherige Rolle
        $held = array_filter(Assignments::effective(Organization::id(), $user->id), fn (Assignment $assignment): bool => ! DeliveryReviewRoles::isOwn($assignment));

        return array_values(array_unique(array_filter(array_map(fn (Assignment $assignment): ?string => $assignment->functionRole, $held))));
    }

    /** Nach dem Rückweg ausdrücklich neu vergeben? */
    private static function renewed(User $user, string $role, ?string $ended): bool
    {
        $at = $role === User::SUBJECT_ACCESS ? $user->subject_access_at : $user->role_changed_at;

        return $ended !== null && $at !== null && $at->greaterThan(Carbon::parse($ended));
    }

    /** @param  list<string>  $functions */
    private static function confirmed(string $role, array $functions): bool
    {
        if (isset(self::ANY_OF[$role])) {
            return array_intersect(self::ANY_OF[$role], $functions) !== [];
        }
        $map = (array) config('eduksx.access_takeover.map');
        $needed = array_map(fn (string $part): mixed => $map[$part] ?? null, $role === 'admin' ? array_keys(RoleTakeover::ADMIN_PARTS) : [$role]);

        return array_diff($needed, $functions) === [] && ! in_array(null, $needed, true);
    }
}
