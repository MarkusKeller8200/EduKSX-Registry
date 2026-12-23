<?php

namespace App\Testing;

use App\Access\AccessFunctions;
use App\Access\RoleModel;
use App\Models\User;
use App\Support\Organization;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\Assignments;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Feste Zuweisungen der Testpersonen (#322, Plan 322 M17), sobald das neue Rollenmodell vorbereitet wird oder gilt. Nur für
 * Testpersonen und darum ohne Antrag und zweite Person; ausserhalb des Testmodus haben sie keine Rechte
 * ({@see RoleModel}). «Lesen» hat keine Entsprechung und zeigt ein Konto ohne Funktion.
 */
final class PersonaFunctions
{
    /** Schlüssel der Testperson → Funktionen. */
    private const FUNCTIONS = [
        'admin' => ['administration.pupils_head', 'ict.system_admin', 'org_admin'],
        'admin2' => ['administration.pupils_head', 'ict.system_admin', 'org_admin'],
        'schulleitung' => ['pedagogy.principal', 'board.president'],
        'shp' => ['administration.special_needs'],
        'sekretariat' => ['administration.pupils'],
        'lesen' => [],
        'alle' => ['administration.pupils', 'administration.pupils_head', 'administration.special_needs', 'pedagogy.principal', 'ict.system_admin', 'org_admin'],
        'primar' => ['transition.administration'],
    ];

    /** Beginn vor so vielen Tagen, damit die Wartefrist für zweite Personen vorbei ist. */
    private const SINCE_DAYS = 30;

    private const BY = 'system';

    /** @return list<string> */
    public static function of(string $key): array
    {
        return self::FUNCTIONS[$key] ?? [];
    }

    /**
     * Fehlende Zuweisungen anlegen; beim Zurücksetzen alle neu. Was jemand beim Testen entzieht oder sperrt, bleibt bis dahin so.
     */
    public static function apply(User $persona, string $key, bool $reset): void
    {
        if (! $persona->is_test_persona || ! AccessFunctions::open()) {
            return;
        }
        $rows = DB::table('access_assignments')->where('organization_id', Organization::id())->where('subject', $persona->id);
        if ($reset) {
            $rows->clone()->delete();
            if (AccessState::isBlocked(Organization::id(), AccessState::ACCOUNT, $persona->id)) {
                AccessState::record(Organization::id(), AccessState::ACCOUNT, 'unlocked', $persona->id);
            }
        }
        $now = now()->utc();
        // abgelaufene der Primar-Verwaltung: im neuen Schuljahr wieder eine
        $present = $rows->clone()->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now->toDateTimeString()))->pluck('function_role')->all();
        foreach (array_diff(self::of($key), $present) as $function) {
            $since = $now->copy()->subDays(self::SINCE_DAYS)->toDateTimeString();
            DB::table('access_assignments')->insert([
                'id' => (string) Str::uuid7(), 'organization_id' => Organization::id(), 'actor' => Assignment::PERSON, 'subject' => $persona->id,
                'function_role' => $function, 'scopes' => json_encode(['organization' => Organization::id()]), 'state' => Assignments::ACTIVE, 'basis' => 'Testmodus',
                'valid_from' => $since,
                'valid_until' => in_array($function, AccessFunctions::PRIMARY, true) ? AccessFunctions::schoolYearEnd()->addDay()->utc()->toDateTimeString() : null,
                'requested_by_id' => self::BY, 'created_by_id' => self::BY, 'updated_by_id' => self::BY, 'created_at' => $since, 'updated_at' => $now->toDateTimeString(),
            ]);
        }
    }
}
