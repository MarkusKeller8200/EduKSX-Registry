<?php

namespace App\Access;

use App\Models\User;
use App\Providers\AppServiceProvider;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\LocalStanding;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Einzige Stelle für Fragen zu Rechten und Funktionen eines Kontos ausserhalb des Gates (#322, Plan 322 M6 und M8):
 * andere Personen, Konten ohne Sitzung (Mail, Befehl, Warteschlange) und Anzeige (Menü, Knopf, Startseite).
 *
 * - Still: nie ein Eintrag im Sicherheitsprotokoll. Gibt nichts frei: Vor jeder Aktion und jeder Ausgabe von Daten der
 *   angemeldeten Person steht weiter das Gate.
 * - Ein gesperrtes Konto hat keine Rechte (M7).
 *
 * Rechte liefert {@see RoleModel}. Die Funktionen (Schulleitung, Primar-Verwaltung …) kommen aus users.role,
 * nach dem Umschalten aus den Zuweisungen; ein Konto der Primar-Verwaltung erkennt man immer an seiner Gemeinde.
 */
final class AccountRights
{
    public const NOT_LOGGED = 'Der Zugriff lässt sich zurzeit nicht festhalten. Bitte später erneut versuchen.';

    private const PROTECTED = 'transition_students.read_protected';

    private const SCHOOL_HEAD = 'school_head';

    private const PRINCIPAL = 'pedagogy.principal';

    private const PRIMARY_HEAD = 'transition.administration_head';

    /** Hat dieses Konto das Recht? */
    public static function has(?User $user, string $ability): bool
    {
        if (! $user instanceof User || ! $user->isActive() || ! AppServiceProvider::abilityOffered($ability)) {
            return false;
        }

        return RoleModel::shows($user, $ability);
    }

    /**
     * Gate für Daten auf einer Seite, die auch ohne diese Rechte offen ist: Fehlt eines, bleibt es still. Sonst entscheidet
     * das Gate, und die Ausgabe zählt als Zugriff. Nur für die angemeldete Person.
     */
    public static function granted(?User $user, string ...$abilities): bool
    {
        return $user instanceof User && array_all($abilities, fn (string $ability): bool => self::has($user, $ability))
            && array_all($abilities, fn (string $ability): bool => Gate::forUser($user)->allows($ability));
    }

    /**
     * Wie {@see granted()}, für ein Recht mit erhöhtem Schutz: Der Eintrag im Protokoll nennt die Datensätze.
     *
     * @param  list<string>  $records  IDs der Kinder
     */
    public static function grantedFor(User $user, string $ability, array $records): bool
    {
        return self::has($user, $ability) && RoleModel::allowsRecords($user, $ability, $records);
    }

    /**
     * Wie {@see granted()} bzw. mit Datensätzen {@see grantedFor()}, für Ausgaben, die vollständig sein müssen: Hat die Person das
     * Recht und lässt sich der Zugriff nicht festhalten, bricht die Ausgabe ab, statt Angaben still wegzulassen (Auflage 1359).
     *
     * @param  list<string>|null  $records  IDs der Kinder bei einem Recht mit erhöhtem Schutz
     */
    public static function grantedOrFail(User $user, string $ability, ?array $records = null): bool
    {
        if (! self::has($user, $ability)) {
            return false;
        }
        $allowed = $records === null ? Gate::forUser($user)->allows($ability) : RoleModel::allowsRecords($user, $ability, $records);
        abort_unless($allowed, 503, self::NOT_LOGGED);

        return true;
    }

    /**
     * Unterschriebenes oder eingescanntes Formular: Es zeigt Nationalität und Erstsprache, darum gilt zusätzlich deren Recht (1357).
     */
    public static function authorizeSignedForm(User $user, string $studentId): void
    {
        self::authorizeStudent($user, self::PROTECTED, $studentId);
    }

    /** Gezielter Zugriff auf eine Angabe mit erhöhtem Schutz eines Kindes: 403 ohne Recht, die Ablehnung steht im Protokoll. */
    public static function authorizeStudent(User $user, string $ability, string $studentId): void
    {
        // nur mit der Funktion Schulleitung und fremdes Schulhaus: wie unbekannt (#439 R8)
        abort_unless(HouseScope::sight($user, $ability)->includesId($studentId), 404);
        if (! self::grantedOrFail($user, $ability, [$studentId])) {
            RoleModel::allowsRecords($user, $ability, [$studentId]);
            abort(403);
        }
    }

    /**
     * Alle Rechte des Kontos für die Anzeige.
     *
     * @return array<string, bool> Recht → vorhanden, für jedes bekannte Recht
     */
    public static function map(User $user): array
    {
        $active = $user->isActive();
        $can = RoleModel::map($user);

        return array_combine(array_keys($can), array_map(fn (string $ability): bool => $active && $can[$ability] && AppServiceProvider::abilityOffered($ability), array_keys($can)));
    }

    /**
     * Aktive Konten mit der Funktion Schulleitung, nach Name. Neben Ident zählt auch jedes verknüpfte Konto der Verwaltung Sek:
     * Seine Rolle kennt nur die eigene Sitzung (#432 R15). Darum gibt diese Liste nie ein Recht.
     *
     * @return Builder<User>
     */
    public static function schoolHeads(): Builder
    {
        $heads = RoleModel::active() ? User::query()->where(fn (Builder $q) => $q->whereKey(AccessFunctions::holders(self::PRINCIPAL))
            ->when(AccessState::connected(), fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->whereIn('id', DB::table(Federation::TABLE)->where('issuer', IdentAccounts::issuer())->pluck('account_id'))
                ->whereIn('role', User::STAFF_ROLES)->where('is_test_persona', false)))) : self::awake(User::query()->where('role', self::SCHOOL_HEAD));

        return $heads->inUse()->orderBy('name')->orderBy('id');
    }

    /** Funktion Schulleitung; ob das Konto aktiv ist, prüft die aufrufende Stelle. Bei einem verknüpften Konto zählt nur dessen eigene Sitzung. */
    public static function isSchoolHead(User $user): bool
    {
        $roles = RoleModel::identRoles($user);
        if ($roles !== null) {
            return in_array(self::SCHOOL_HEAD, $roles, true);
        }

        return RoleModel::active() ? in_array($user->id, AccessFunctions::holders(self::PRINCIPAL), true) : $user->role === self::SCHOOL_HEAD && ! RoleModel::dormant($user);
    }

    /**
     * @param  bool  $personas  auch die Testpersonen, nur für Testmodus und Demo (#571)
     * @return Builder<User> Konten der Verwaltung Sek, auch gesperrte; ohne Testpersonen und Notfallkonten
     */
    public static function staffAccounts(bool $personas = false): Builder
    {
        if (! $personas) {
            return User::query()->personal()->whereIn('role', User::STAFF_ROLES)->where('is_test_persona', false);
        }

        return User::query()->personal()->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereIn('role', User::STAFF_ROLES)->where('is_test_persona', false))
            ->orWhere(fn (Builder $q) => $q->whereIn('role', [...User::STAFF_ROLES, User::TEST_ALL])->where('is_test_persona', true)));
    }

    /** @return Builder<User> Konten der Primar-Verwaltung, auch gesperrte */
    public static function primaryOffices(): Builder
    {
        return User::query()->whereIn('role', User::PRIMARY_OFFICE_ROLES);
    }

    /** @return Builder<User> davon jene, die Personen ihrer Gemeinde erfassen */
    public static function primaryAdministrators(): Builder
    {
        return RoleModel::active()
            ? self::primaryOffices()->whereKey(AccessFunctions::holders(self::PRIMARY_HEAD))
            : self::awake(User::query()->where('role', User::PRIMARY_OFFICE_ADMIN));
    }

    /**
     * Ohne Rollen, die seit dem Rückweg ruhen (#322 M12).
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private static function awake(Builder $query): Builder
    {
        return RoleModel::returned() ? $query->whereKeyNot((clone $query)->get()->filter(fn (User $user): bool => RoleModel::dormant($user))->modelKeys()) : $query;
    }

    /** Leitung der Primar-Verwaltung; bei einem verknüpften Konto zählt nur dessen eigene Sitzung (#433 P6). */
    public static function isPrimaryAdministrator(User $user): bool
    {
        $roles = RoleModel::identRoles($user);
        if ($roles !== null) {
            return in_array('primary_staff_manager', $roles, true);
        }

        return RoleModel::active() ? $user->isPrimaryOffice() && in_array($user->id, AccessFunctions::holders(self::PRIMARY_HEAD), true) : $user->role === User::PRIMARY_OFFICE_ADMIN && ! RoleModel::dormant($user);
    }

    /** Konto der Verwaltung Sek, keine Testperson. */
    public static function isStaff(User $user): bool
    {
        return in_array($user->role, User::STAFF_ROLES, true) && ! $user->is_test_persona;
    }

    /** Erweiterte Rechte: dieses Konto ändert die Benutzerverwaltung nicht allein (Auflage 85). */
    public static function isElevated(User $user): bool
    {
        return in_array($user->role, User::ESCALATING_ROLES, true) || $user->role === User::TEST_ALL;
    }

    /** Führt EduKSX-Ident die Rollen dieses Kontos (#432)? Dann sind sie ausserhalb seiner Sitzung unbekannt. */
    public static function managedInIdent(User $user): bool
    {
        return RoleModel::withheld($user) || (AccessState::connected() && LocalStanding::isLinked($user->id));
    }

    /**
     * Darf die antragstellende Person den Antrag beim Entscheid noch stellen? Bei Rollen aus Ident ist das ausserhalb ihrer Sitzung
     * nicht erkennbar; geprüft wurde das Recht beim Antrag. Dann genügt ein aktives Konto ohne bekannte Sperre, auch aus Ident;
     * entscheiden muss die zweite Person.
     */
    public static function stillHas(User $user, bool $known): bool
    {
        return $known || ($user->isInUse() && self::managedInIdent($user) && ! AccessState::isBlocked($user->organization_id, AccessState::ACCOUNT, $user->id));
    }

    /** @return array<string, int> Rolle → Anzahl Konten in Gebrauch, ohne Testpersonen; nur im bisherigen Rollenmodell (#912) */
    public static function countsByRole(): array
    {
        /** @var array<string, int> $counts */
        $counts = User::query()->inUse()->where('is_test_persona', false)->toBase()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role')
            ->map(fn (mixed $total): int => (int) $total)->all();
        $counts['subject_access'] = User::query()->inUse()->where('is_test_persona', false)->whereNotNull('subject_access_at')->whereIn('role', User::SUBJECT_ACCESS_BASE_ROLES)->count();

        return $counts;
    }

    /** Bezeichnung der Funktion für die Oberfläche. */
    public static function label(User $user): string
    {
        if (RoleModel::active() && ! $user->is_test_persona) {
            if (self::managedInIdent($user)) {
                return 'Rollen in EduKSX-Ident';   // kein Auszug aus Ident, auch nicht für die eigene Sitzung (#432 R13)
            }
            $functions = array_map(AccessFunctions::label(...), RoleReturn::functions($user));

            return $functions !== [] ? implode(', ', $functions) : 'Ohne Funktion';
        }

        return (User::ROLE_LABELS[$user->role] ?? $user->role).(RoleModel::dormant($user) ? ' (gilt seit dem Rückweg nicht)' : '');
    }
}
