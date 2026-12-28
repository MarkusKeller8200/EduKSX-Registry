<?php

namespace App\Access;

use App\Access\Ident\IdentRoles;
use App\Models\User;
use App\Support\Organization;
use App\Support\SchoolYear;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\ManifestReleases;
use EduKSX\Core\Access\RoleCatalog;
use EduKSX\Core\Access\RoleMapping;
use EduKSX\Core\Access\RoleMappings;
use Illuminate\Support\Facades\DB;

/**
 * Funktionen, die sich in der Registry zuweisen lassen, und für welche Konten (#322, Plan 322 Abschnitt 4). Mit
 * REGISTRY_ACCESS_CORE=aus sind es nur die vier für den Halt im Sicherheitsprotokoll ({@see AuditHoldArea::ROLES}).
 */
final class AccessFunctions
{
    /** Funktionen für Konten der Verwaltung Sek, zusätzlich zu denen für den Halt. */
    public const STAFF = [
        'administration.clerk', 'administration.pupils', 'administration.pupils_head', 'administration.special_needs',
        'pedagogy.special_needs_teacher', 'pedagogy.principal', 'ict.system_admin', 'governance.subject_access', 'governance.data_owner',
    ];

    /** Funktionen für Konten einer Primarschulgemeinde: nur mit Grundlage und Enddatum im laufenden Schuljahr (M20). */
    public const PRIMARY = ['transition.administration', 'transition.administration_head'];

    /** Ohne erweiterte Rechte, wie heute «Bearbeiten» und die Primar-Konten: kein geschütztes Konto, keine Mitteilung. */
    private const PLAIN = ['administration.clerk', ...self::PRIMARY];

    /** Rollen im Modul, deren Rechte an die eigene Gemeinde gebunden sind. */
    public const PRIMARY_ROLES = ['primary_office', 'primary_staff_manager', 'primary_proposer'];

    /** Rolle im Modul, die es aus EduKSX-Ident nie gibt: Personen einer Gemeinde verwaltet nur ein Konto der Registry (Auflage 1544). */
    public const NEVER_FROM_IDENT = ['primary_staff_manager'];

    /** Abgebende Lehrperson: nur für ihre Klasse, nie für ein anderes Konto (#510 Paket 6). */
    public const TEACHER = 'transition.teacher';

    /** Leitung der Schulverwaltung einer abgebenden Gemeinde (#510, UT6) */
    public const LEAD = 'transition.administration_head';

    public const TEACHER_ROLE = 'transition_teacher';

    /** Rollen im Modul, die es nur aus EduKSX-Ident gibt, je mit der einzigen Funktion dafür (Auflage 1545). */
    public const ONLY_FROM_IDENT = ['primary_proposer' => self::LEAD, self::TEACHER_ROLE => self::TEACHER];

    /** Genehmigen als zweite Person, ohne selbst zu vergeben (1368). */
    private const APPROVERS = ['board.president', 'governance.data_owner'];

    /** Rolle im Modul, für deren Vergabe der Core eine zweite Person verlangt. */
    private const APPROVER_ROLE = 'approver';

    /** Vergebbar vor der Freigabe des Manifests. */
    private const BEFORE_RELEASE = ['board.president', 'governance.data_owner', 'governance.data_protection_officer', 'governance.security_officer'];

    private const HINTS = [
        'org_admin' => 'vergibt und entzieht Funktionen, verwaltet Konten',
        'board.president' => 'genehmigt als zweite Person',
        'governance.data_protection_officer' => 'setzt und bestätigt einen Halt im Sicherheitsprotokoll',
        'governance.security_officer' => 'setzt und bestätigt einen Halt im Sicherheitsprotokoll',
        'governance.data_owner' => 'gibt die Rechte der Registry frei, sieht keine Daten von Lernenden',
        'governance.subject_access' => 'erstellt Auskünfte nach § 20 IDG, nur zusammen mit einer Funktion der Schulverwaltung',
        'administration.clerk' => 'wie bisher «Bearbeiten»',
        'administration.pupils' => 'wie bisher «Sekretariat», mit AHV-Nummer und besonderen Angaben',
        'administration.pupils_head' => 'fachlicher Teil der bisherigen «Administration»',
        'administration.special_needs' => 'wie bisher «Sonderpädagogik»',
        'pedagogy.special_needs_teacher' => 'wie bisher «Sonderpädagogik», für Lehrpersonen',
        'pedagogy.principal' => 'wie bisher «Schulleitung Sek»',
        'ict.system_admin' => 'technischer Teil der bisherigen «Administration», ohne Daten von Lernenden',
        'transition.administration' => 'Primarschulgemeinde: liefert die Liste der eigenen Schulgemeinde',
        'transition.administration_head' => 'Primarschulgemeinde: dazu Personen der eigenen Schulgemeinde erfassen',
    ];

    /** Werden die Zuweisungen für das neue Modell vorbereitet oder gelten sie schon? */
    public static function open(): bool
    {
        return RoleModel::stage() !== RoleModel::OFF;
    }

    /** @return list<string> alle Funktionen, die sich zurzeit zuweisen lassen */
    public static function assignable(): array
    {
        return self::open() ? [...AuditHoldArea::ROLES, ...self::STAFF, ...self::PRIMARY] : AuditHoldArea::ROLES;
    }

    /** Name der Funktion aus dem Katalog der Plattform. */
    public static function label(string $function): string
    {
        return RoleCatalog::has($function) ? RoleCatalog::get($function)['label'] : $function;
    }

    /** @return array<string, array{label: string, hint: string}> für die Erklärung auf den Seiten */
    public static function legend(): array
    {
        $legend = [];
        foreach (self::assignable() as $function) {
            $legend[$function] = ['label' => self::label($function), 'hint' => self::HINTS[$function] ?? ''];
        }

        return $legend;
    }

    /** @return list<string> Funktionen mit erweiterten Rechten: geschütztes Konto, Mitteilung an Person und Schulleitung (M19) */
    public static function elevated(): array
    {
        return array_values(array_diff([...AuditHoldArea::ROLES, ...self::STAFF, ...self::PRIMARY], once(fn (): array => self::plain())));
    }

    /**
     * Hat die Schule einer Funktion ohne erweiterte Rechte auf der Seite «Zuordnung» heikle Rechte gegeben, zählt sie nicht
     * mehr dazu.
     *
     * @return list<string>
     */
    private static function plain(): array
    {
        if (! self::open()) {
            return self::PLAIN;
        }
        $manifest = RoleMappings::manifest(Organization::id());
        $mapping = (array) ($manifest['function_roles'] ?? []);

        return array_values(array_filter(self::PLAIN, fn (string $function): bool => ! self::delicate($manifest, $mapping, $function)));
    }

    /**
     * Umgeschaltet, zurückgestellt und noch nicht abgeschlossen: Bei «aus» verlangt der Core für keine Funktion der Registry eine
     * zweite Person, und nach einem erneuten «ein» gälten solche Zuweisungen ohne neue Prüfung (1325, 1368).
     */
    public static function unfinishedReturn(): ?string
    {
        return RoleModel::returned() && ! RoleModel::ended() ? 'Die Registry ist zurückgestellt, der Rückweg aber noch nicht abgeschlossen. Bis dahin lassen sich keine Funktionen vergeben. Bitte beim Betrieb melden.' : null;
    }

    /**
     * Vergibt der Core diese Funktion nur zu zweit?
     *
     * @param  bool  $besidesApproval  nur wegen anderer Rechte als der Genehmigung selbst
     */
    public static function needsSecondPerson(string $function, bool $besidesApproval = false): bool
    {
        $manifest = RoleMappings::manifest(Organization::id());

        return self::delicate($manifest, (array) ($manifest['function_roles'] ?? []), $function, $besidesApproval ? ['roles.confirm'] : []);
    }

    /**
     * @param  array<array-key, mixed>  $manifest
     * @param  array<array-key, mixed>  $mapping
     * @param  list<string>  $except
     */
    private static function delicate(array $manifest, array $mapping, string $function, array $except = []): bool
    {
        return array_any(array_diff(RoleMapping::abilities($manifest, $mapping, $function), $except), function (string $ability) use ($manifest): bool {
            $definition = (array) ($manifest['abilities'][$ability] ?? []);

            return ($definition['sensitive'] ?? false) === true || ($definition['approval'] ?? false) === true;
        });
    }

    /** @return list<string> Kennungen der Konten mit einer wirksamen Zuweisung dieser Funktion; ohne gesperrte Konten, Zuweisungen und Funktionen */
    public static function holders(string $function): array
    {
        return array_values(DB::table('access_assignments')->where('organization_id', Organization::id())->where('function_role', $function)->where('state', Assignments::ACTIVE)->whereNull('dormant_at')
            ->distinct()->pluck('subject')->filter(fn (string $subject): bool => array_any(Assignments::effective(Organization::id(), $subject), fn (Assignment $assignment): bool => $assignment->functionRole === $function))->all());
    }

    /** Letzter Tag des laufenden Schuljahrs; länger gilt keine Zuweisung eines Primar-Kontos. */
    public static function schoolYearEnd(): CarbonImmutable
    {
        $cutoff = SchoolYear::cutoff();

        return CarbonImmutable::create(SchoolYear::current() + 1, $cutoff['month'], $cutoff['day'], 0, 0, 0, 'Europe/Zurich')->subDay();
    }

    /**
     * Was die Registry vor dem Core prüft: Funktion, Konto und bei Primar-Konten Grundlage und Ende.
     *
     * @param  string|null  $until  letzter Tag (JJJJ-MM-TT) wie im Formular
     * @return string|null Grund, weshalb die Zuweisung nicht möglich ist
     */
    public static function problem(?User $user, string $function, ?string $until, ?string $basis): ?string
    {
        $unfinished = self::unfinishedReturn();
        if ($unfinished !== null) {
            return $unfinished;
        }
        if (! in_array($function, self::assignable(), true)) {
            return 'Diese Funktion lässt sich in der Registry nicht zuweisen.';
        }
        if ($user === null || ! self::eligible($user)) {
            return 'Zu dieser Kennung gibt es kein aktives Konto der Verwaltung.';
        }
        if (IdentRoles::leads() || AccountRights::managedInIdent($user)) {
            return IdentRoles::GRANTED_THERE;
        }
        if ($user->isPrimaryOffice() !== in_array($function, self::PRIMARY, true)) {
            return $user->isPrimaryOffice()
                ? 'Ein Konto einer Primarschulgemeinde erhält nur eine Funktion der abgebenden Schulverwaltung.'
                : 'Diese Funktion gibt es nur für Konten einer Primarschulgemeinde.';
        }
        $unreleased = self::unreleased($function);
        if ($unreleased !== null) {
            return $unreleased;
        }
        if (in_array($function, self::elevated(), true) && self::open() && trim((string) $basis) === '') {
            return 'Diese Funktion braucht eine Grundlage: Geschäfts- oder Beschlussnummer, ohne Namen.';
        }
        if (! in_array($function, self::PRIMARY, true)) {
            return null;
        }
        if (trim((string) $basis) === '') {
            return 'Eine Funktion für eine Primarschulgemeinde braucht eine Grundlage: Vereinbarung oder Auftrag, ohne Namen.';
        }

        // gleicher Aufbau, darum genügt der Vergleich als Text
        return $until === null || $until === '' || $until > self::schoolYearEnd()->format('Y-m-d')
            ? 'Eine Funktion für eine Primarschulgemeinde endet spätestens am '.self::schoolYearEnd()->format('d.m.Y').'.' : null;
    }

    /**
     * Ohne Freigabe kennt der Core die Rechte der Funktion noch nicht und verlangte für heikle keine zweite Person. Darum
     * zuerst die Freigabe, auch für weitere `org_admin` (erhält «Benutzer verwalten», 1325). Schon vorher braucht es nur,
     * wer die Freigabe beantragt und bestätigt oder einen Halt setzt; das neue Manifest gibt diesen keine Rechte.
     */
    public static function unreleased(string $function): ?string
    {
        return self::open() && ! in_array($function, self::BEFORE_RELEASE, true) && self::pending() !== []
            ? 'Zuerst die Rechte der Registry freigeben (Seite «Freigabe»).' : null;
    }

    /** Wirkt die Funktion schon heute auf den Seiten des Core, auch wenn noch die bisherigen Rollen gelten? */
    public static function effective(string $function): bool
    {
        return RoleModel::active() || $function === Assignments::ORG_ADMIN || in_array($function, self::BEFORE_RELEASE, true);
    }

    /**
     * Zuordnung der Schule: Eine Primar-Funktion erhält nur Rollen, deren Rechte an die eigene Gemeinde gebunden sind. Wer
     * genehmigt, behält die Rolle, für die der Core eine zweite Person verlangt (1368).
     *
     * @param  list<mixed>|null  $moduleRoles  Rollen im Modul aus dem Formular, null = Vorlage
     * @return string|null Grund, weshalb die Zuordnung nicht möglich ist
     */
    public static function mappingProblem(string $function, ?array $moduleRoles): ?string
    {
        return match (true) {
            $moduleRoles === null => null,
            in_array($function, self::PRIMARY, true) && array_any($moduleRoles, fn (mixed $role): bool => ! in_array($role, self::PRIMARY_ROLES, true)) => '«'.self::label($function).'» erhält nur Rollen für die eigene Primarschulgemeinde.',
            $function === self::TEACHER && array_diff($moduleRoles, [self::TEACHER_ROLE]) !== [] => '«'.self::label($function).'» erhält nur die Rolle für die eigene Klasse.',
            array_any(self::ONLY_FROM_IDENT, fn (string $only, string $role): bool => $function !== $only && in_array($role, $moduleRoles, true)) => '«'.self::label($function).'» kann keine Rolle erhalten, die es nur für die abgebende Schule über EduKSX-Ident gibt.',
            in_array($function, self::APPROVERS, true) && ! in_array(self::APPROVER_ROLE, $moduleRoles, true) => '«'.self::label($function).'» behält die Rolle «'.self::APPROVER_ROLE.'»: Sonst liesse sich diese Funktion ohne zweite Person vergeben.',
            default => null,
        };
    }

    /** @return list<string> */
    public static function approvers(): array
    {
        return self::APPROVERS;
    }

    /** Genehmigt diese Funktion, ohne selbst zu vergeben? Vor der Freigabe des Manifests vergibt sie eine Person allein (1368). */
    public static function isApprover(string $function): bool
    {
        return in_array($function, self::APPROVERS, true);
    }

    /** @return array<string, list<string>> Rechte, die auf eine Freigabe warten */
    public static function pending(): array
    {
        return ManifestReleases::pending(Organization::id());
    }

    /** Aktives Konto dieser Schule, das überhaupt eine Funktion erhalten kann; Primar-Konten erst mit dem neuen Modell. */
    public static function eligible(User $user): bool
    {
        return ! $user->isUnconfirmed() && (AuditHoldArea::eligible($user)
            || (self::open() && $user->isPrimaryOffice() && $user->isActive() && $user->organization_id === Organization::id()));
    }
}
