<?php

namespace App\Access;

use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\RoleTakeoverSource;
use LogicException;

/**
 * Bisherige Rollen für `eduksx:rollen-uebernehmen` (#322, Plan 322 M10). Daraus entstehen nur Vorschläge; die Zuordnung
 * steht in config/eduksx.php (`access_takeover.map`).
 *
 * - «Administration» ergibt drei Vorschläge: Fachliches, Technik und Benutzerverwaltung.
 * - «Sonderpädagogik» und «Lesen» stehen nicht in der Zuordnung: Die Schule wählt die Funktion je Person.
 * - Nur aktive Konten dieser Schule; Testpersonen erhalten feste Zuweisungen (M17).
 */
final class RoleTakeover implements RoleTakeoverSource
{
    /** Teile der bisherigen «Administration» → Bezeichnung auf der Seite «Vorschläge». */
    public const ADMIN_PARTS = ['admin:fach' => 'Administration (Fachliches)', 'admin:technik' => 'Administration (Technik)', 'admin:konten' => 'Administration (Benutzerverwaltung)'];

    /** @return iterable<array{organization_id: string, subject: string, role: string}> */
    public function accounts(): iterable
    {
        if (! AccessFunctions::open()) {
            throw new LogicException('Zuerst REGISTRY_ACCESS_CORE=vorbereiten setzen.');   // der Befehl zeigt den Grund
        }
        foreach (User::query()->personal()->where('organization_id', Organization::id())->whereNull('disabled_at')->where('is_test_persona', false)->orderBy('id')->lazy() as $user) {
            foreach (self::previous($user) as $role) {
                yield ['organization_id' => Organization::id(), 'subject' => $user->id, 'role' => $role];
            }
        }
    }

    /** @return list<string> bisherige Rollen des Kontos, «Administration» in ihre Teile zerlegt */
    public static function previous(User $user): array
    {
        return array_merge(...array_map(fn (string $role): array => $role === 'admin' ? array_keys(self::ADMIN_PARTS) : [$role], $user->roleNames()));
    }

    public static function label(string $previous): string
    {
        return self::ADMIN_PARTS[$previous] ?? User::ROLE_LABELS[$previous] ?? $previous;
    }
}
