<?php

namespace App\Access;

use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Organization;
use DateTimeZone;

/**
 * Eigene Rollen und Rechte der angemeldeten Person (#530), in der Form von `RightsOverviewData` aus `@eduksx/ui`. Mit dem neuen
 * Rollenmodell rechnet der Core, sonst gelten die bisherigen Rollen; eine seit dem Rückweg ruhende fehlt, sonst wäre eine Sperre der
 * Zuweisung daran erkennbar. Nur Texte; nie eine Sperre, ein Halt oder eine laufende Klärung.
 */
final class OwnRights
{
    /** @return array{data: array<string, mixed>, misfit: bool} `misfit`: EduKSX-Ident nennt Rollen, die nicht zum Konto passen */
    public static function of(User $user): array
    {
        if (! RoleModel::active()) {
            return ['data' => self::today($user), 'misfit' => false];
        }
        $data = self::withoutImpossible(RoleModel::overview(), RoleModel::impossibleRoles($user));
        $fitting = RoleModel::fittingRoles($user);
        if ($fitting === null) {
            return ['data' => $data, 'misfit' => false];
        }
        $texts = new AccessTexts;
        $until = [];   // Bezeichnung → letzter Tag
        foreach ($fitting as $role => $end) {
            $until[$texts->describeRole($role)['name'] ?? ''] = $end?->modify('-1 second')->setTimezone(new DateTimeZone((string) config('app.timezone')))->format('Y-m-d');
        }
        $roles = [];
        foreach ($data['roles'] as $role) {
            if (array_key_exists($role['name'], $until)) {
                $roles[] = ['valid_until' => $until[$role['name']]] + $role;
            }
        }

        // ausgesetzte und weitere Rollen kennen die Regel zum Konto auch nicht: hier lieber keine nennen
        return ['data' => ['roles' => $roles, 'suspended' => [], 'available' => [], 'assigned_by' => null] + $data, 'misfit' => true];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $roles  gibt es aus der Quelle dieser Sitzung nie; die Übersicht des Core kennt diese Regel nicht
     * @return array<string, mixed>
     */
    private static function withoutImpossible(array $data, array $roles): array
    {
        $texts = new AccessTexts;
        $names = array_map(fn (string $role): string => $texts->describeRole($role)['name'] ?? '', $roles);
        foreach (['roles', 'inactive', 'suspended', 'available'] as $part) {
            $data[$part] = array_values(array_filter((array) $data[$part], fn (mixed $role): bool => ! is_array($role) || ! in_array($role['name'] ?? null, $names, true)));
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private static function today(User $user): array
    {
        $texts = new AccessTexts;
        $labels = (array) config('access.today.abilities');
        $roles = [];
        foreach (RoleModel::todayRoles($user) as $role) {
            $rights = [];
            foreach (array_keys($labels) as $ability) {
                if (in_array($ability, RoleModel::todayRights($role), true) && AppServiceProvider::abilityOffered($ability)) {
                    $rights[] = AccessTexts::plain($labels[$ability]['label']);
                }
            }
            $roles[] = self::role($role) + ['origin' => 'local', 'valid_from' => null, 'valid_until' => null, 'rights' => $rights];
        }

        return [
            'session' => 'full',
            'organization' => ['name' => (string) $texts->organizationName(Organization::id())],
            'basic_rights' => $texts->basicRights($user),
            'access_role' => null,
            'roles' => $roles,
            'inactive' => [],
            'suspended' => [],
            'available' => [],
            'assigned_by' => null,
        ];
    }

    /** @return array{name: string, description: null} */
    private static function role(string $role): array
    {
        return ['name' => User::ROLE_LABELS[$role] ?? $role, 'description' => null];
    }
}
