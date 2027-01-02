<?php

namespace App\Access;

use App\Access\Ident\IdentRoles;
use App\Auth\TwoFactor;
use App\Models\TransitionAssignmentBinding;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Organization;
use App\Testing\TestMode;
use App\Transition\Access\LeadAccounts;
use App\Transition\Access\TeacherAccounts;
use App\Transition\Access\TransitionAccesses;
use App\Transition\Access\TransitionCodes;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\TransitionTokens;
use Closure;
use DateTimeImmutable;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\AccessAdministration;
use EduKSX\Core\Access\AccessAudit;
use EduKSX\Core\Access\AccessCheck;
use EduKSX\Core\Access\AccessDecision;
use EduKSX\Core\Access\AccessGates;
use EduKSX\Core\Access\AccessManifest;
use EduKSX\Core\Access\AccessRequest;
use EduKSX\Core\Access\AccessResolver;
use EduKSX\Core\Access\AccessSession;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\ClaimEntry;
use EduKSX\Core\Access\LocalClaim;
use EduKSX\Core\Access\ManifestReleases;
use EduKSX\Core\Access\ReleasedRights;
use EduKSX\Core\Access\RightsOverview;
use EduKSX\Core\Access\RoleClaim;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Welches Rollenmodell gilt (#322, Plan 322 M1)? Einzige Stelle der Entscheidung. Schalter `REGISTRY_ACCESS_CORE`:
 *
 * - **aus** (ab Werk): Rechte aus `users.role` nach config/access/today.php; der Core kennt nur diese Matrix.
 * - **vorbereiten:** Es gelten dieselben Rechte wie bei «aus». Der Core kennt aber schon das neue Manifest
 *   (config/access/core.php) und verlangt für heikle Funktionen eine zweite Person; Zuweisungen wirken noch nicht.
 * - **ein:** nur noch die Zuweisungen des Core, jeder heikle Zugriff im Sicherheitsprotokoll (M6). Das neue Modell startet
 *   erst mit dem Vermerk des Umschalt-Befehls ({@see self::SINCE}, Paket 4b). Bis dahin verhält sich «ein» wie «vorbereiten».
 */
final class RoleModel
{
    public const OFF = 'aus';

    public const PREPARE = 'vorbereiten';

    public const ON = 'ein';

    /** Vermerk in `settings`: Zeitpunkt des Umschaltens. Keine Einstellung der Oberfläche; setzt nur der Befehl. */
    public const SINCE = 'access.core_since';

    /** Vermerk des Rückwegs: Danach vergebene Rollen gelten wieder (M12). Gilt nur zusammen mit {@see self::SINCE}. */
    public const ENDED = 'access.core_ended_at';

    /** Hinweis, wo Funktionen vergeben werden, sobald die Zuweisungen gelten. */
    private const MOVED = 'Funktionen vergibt der Organisations-Admin unter «Sicherheitsprotokoll» › «Zuweisungen».';

    /**
     * Rechte, die eine Seite der Administration öffnen; daraus folgt `administration.access` (M3). `statistics.read` bleibt,
     * obwohl die Statistik nicht mehr unter /admin liegt (#564): Im neuen Modell hat die Schulleitung nur darüber Zugang.
     */
    public const ADMINISTRATION = ['users.manage', 'settings.write', 'system.read', 'service_accounts.manage', 'statistics.read', 'developer.read'];

    /** Referenz für die Anzeige eines Rechts mit erhöhtem Schutz ohne bestimmten Datensatz; steht nie im Protokoll. */
    private const NO_RECORD = '00000000-0000-7000-8000-000000000000';

    /**
     * Auflagen, die vor der Freigabe des Manifests erfüllt sein müssen (docs/DATENSCHUTZ.md). Bis dahin gibt
     * es eine Freigabe nur auf Umgebungen ohne echte Daten ({@see self::releaseBlocked()}); dort steht der Hinweis.
     */
    private const OPEN_BEFORE_RELEASE = [
        '1424' => 'Aufenthaltsbewilligung: gelöscht; Zahlen je Umgebung und Ablauf der Sicherungen festhalten.',
        '1440' => 'Übertrittsformular: Aufgabe nennen, für die es die Nationalität braucht (Schule).',
    ];

    /** Geltungsbereich «Abgebende Schulgemeinde» des Core */
    private const MUNICIPALITY = 'sending_organization';

    /** Geltungsbereich «Übertritt» des Core */
    private const TRANSITION = 'transition';

    /** Geltungsbereich «Klasse im Übertritt» des Core */
    private const TRANSITION_CLASS = 'transition_class';

    /** Rolle Schulleitung, in beiden Modellen gleich benannt */
    private const SCHOOL_HEAD = 'school_head';

    private const MEMO = 'registry.role_model.marks';

    /** Rechte, über die nie das Manifest entscheidet (M3); `roles.confirm` steht dort nur, damit die Vergabe zwei Personen braucht. */
    private const DERIVED = ['administration.access', 'roles.confirm'];

    private const BEFORE = 'nicht umgeschaltet';

    private const SWITCHED = 'umgeschaltet';

    private const UNREADABLE = 'nicht lesbar';

    /** @var array<string, list<string>> heutige Rolle → Rechte, aufgelöst */
    private static array $today = [];

    public static function stage(): string
    {
        $value = strtolower(trim((string) config('registry.access_core', self::OFF)));

        return in_array($value, [self::PREPARE, self::ON], true) ? $value : self::OFF;
    }

    /** Matrix des heutigen Modells festhalten und dem Core das Manifest der Stellung geben. Im `register()`. */
    public static function apply(): void
    {
        config(['eduksx.access' => config('access.today')]);
        self::$today = Abilities::roles();
        if (self::stage() !== self::OFF) {
            config(['eduksx.access' => config('access.core'), 'eduksx.access_platform.emergency_role' => EmergencyAccounts::ROLE]);
        }
        app()->forgetScopedInstances();
        app()->scoped(self::MEMO, fn (): array => self::marks());
    }

    /** Nach dem Umschalten oder Rückweg in derselben Anfrage neu lesen. */
    public static function forgetMarks(): void
    {
        app()->forgetInstance(self::MEMO);
    }

    /** Gates für alle Rechte und das Zugriffsprotokoll anmelden. Im `boot()`. */
    public static function register(): void
    {
        AccessAudit::toSecurityLog();
        self::defineGates();
    }

    private static function defineGates(): void
    {
        foreach (self::abilities() as $ability) {
            Gate::define($ability, fn (mixed $user, mixed $subject = null): bool => self::decide($user, $ability, $subject));
        }
    }

    /** Gelten die Zuweisungen des Core? Auch wahr, wenn der Vermerk nicht lesbar ist: Dann hat niemand Rechte (R34). */
    public static function active(): bool
    {
        return self::stage() === self::ON && self::state() !== self::BEFORE;
    }

    /** Einmal umgeschaltet und wieder zurück? Dann gelten die bisherigen Rollen nur, soweit sie bestätigt sind (M12). */
    public static function returned(): bool
    {
        return ! self::active() && app(self::MEMO)['since'] !== null;
    }

    /** Ist der Rückweg abgeschlossen? */
    public static function ended(): bool
    {
        return app(self::MEMO)['ended'] !== null;
    }

    /** Ruht die Rolle dieses Kontos (ohne Angabe die Hauptrolle) seit dem Rückweg? */
    public static function dormant(User $user, ?string $role = null): bool
    {
        return self::returned() && $user->role !== User::TEST_ALL && ! in_array($role ?? $user->role, self::roles($user), true);
    }

    /** @return list<string> bisherige Rollen des Kontos, die gelten */
    private static function roles(User $user): array
    {
        $roles = $user->roleNames();
        ['since' => $since, 'ended' => $ended, 'readable' => $readable] = app(self::MEMO);
        if (! $readable) {
            return [];   // vielleicht nach einem Rückweg: im Zweifel keine Rechte
        }

        return $since === null || self::stage() === self::ON && $ended === null ? $roles : RoleReturn::kept($user, $roles, $since, $ended);
    }

    /** @return list<string> alle Rechte der Registry */
    public static function abilities(): array
    {
        return array_keys((array) config('access.today.abilities', []));
    }

    /**
     * Rechte eines Kontos im heutigen Modell.
     *
     * @return list<string>
     */
    public static function today(User $user): array
    {
        if (self::withheld($user)) {
            return [];
        }
        $roles = self::stage() === self::OFF ? Abilities::roles() : self::$today;

        return array_values(array_unique(array_merge(...array_map(fn (string $role): array => $roles[$role] ?? [], self::roles($user)))));
    }

    /**
     * Voraussichtliche Antwort ohne Eintrag im Protokoll, auch für andere Konten. Gibt nichts frei; dafür steht das Gate.
     */
    public static function shows(User $user, string $ability): bool
    {
        if (! self::active()) {
            return in_array($ability, self::today($user), true);
        }

        return self::derived($user, $ability, fn (string $right): bool => self::shows($user, $right)) ?? self::allows(self::view($user), $ability);
    }

    /**
     * Wie {@see shows()} für alle Rechte; liest die Zuweisungen nur einmal.
     *
     * @return array<string, bool> Recht → vorhanden, ohne Rücksicht auf ausgeschaltete Bereiche
     */
    public static function map(User $user): array
    {
        if (! self::active()) {
            $today = self::today($user);

            return array_combine(self::abilities(), array_map(fn (string $ability): bool => in_array($ability, $today, true), self::abilities()));
        }
        $view = self::view($user);
        $can = [];
        foreach (self::abilities() as $ability) {
            $can[$ability] = self::derived($user, $ability, fn (string $right): bool => self::allows($view, $right)) ?? self::allows($view, $ability);
        }

        return $can;
    }

    /** @param array{claim: RoleClaim|null, manifest: array<array-key, mixed>, entries: list<ClaimEntry>, stale: bool, scopes: array<string, list<string>>} $view */
    private static function allows(array $view, string $ability): bool
    {
        ['claim' => $claim, 'manifest' => $manifest, 'entries' => $entries, 'stale' => $stale] = $view;
        if ($claim === null || $entries === []) {
            return false;
        }
        $records = AccessManifest::elevated($manifest, $ability) ? [self::NO_RECORD] : [];

        // der zweite Faktor zeigt sich erst bei der Aktion (wie AccessGates::shows)
        return AccessResolver::decide($manifest, $entries, new AccessRequest($ability, $claim->organizationId, $view['scopes'], $records), $claim->actor, $stale, true, $claim->secondFactor)->allowed;
    }

    /**
     * Stammt das Recht nur aus der Funktion Schulleitung (#439 R5)? Dann gilt es nur für ihr Schulhaus ({@see HouseScope}). Hat das
     * Konto das Recht auch aus einer anderen Funktion oder gar nicht, ist die Antwort nein.
     */
    public static function onlySchoolHead(User $user, string $ability): bool
    {
        if (! self::active()) {
            $roles = array_filter(self::todayRoles($user), fn (string $role): bool => in_array($ability, self::todayRights($role), true));

            return $roles !== [] && array_all($roles, fn (string $role): bool => $role === self::SCHOOL_HEAD);
        }
        $view = self::view($user);
        $entries = array_filter($view['entries'], fn (ClaimEntry $entry): bool => self::allows(['entries' => [$entry]] + $view, $ability));

        return $entries !== [] && array_all($entries, fn (ClaimEntry $entry): bool => $entry->role === self::SCHOOL_HEAD);
    }

    /**
     * Zugriff der angemeldeten Person auf bestimmte Datensätze; Rechte mit erhöhtem Schutz gelten im neuen Modell nur so.
     * Das Protokoll nennt die Datensätze, je Eintrag höchstens so viele, wie der Core annimmt.
     *
     * @param  list<string>  $records  IDs
     */
    public static function allowsRecords(User $user, string $ability, array $records): bool
    {
        if (! self::active()) {
            return in_array($ability, self::today($user), true);
        }
        $claim = self::claim($user, self::secondFactorAt($user));
        if ($claim !== null && self::misfit($user, $claim, $ability)) {
            return self::refuse($claim, $ability, $records);
        }

        return $claim !== null && $records !== [] && array_all(array_chunk(array_values(array_unique($records)), AccessCheck::MAX_RECORDS),
            fn (array $chunk): bool => AccessCheck::decide($claim, new AccessRequest($ability, $claim->organizationId, [], $chunk))->allowed);
    }

    /**
     * Zustand für Administration › System und die Prüfung vor dem Umschalten (M21).
     *
     * @return list<array{name: string, status: 'ok'|'warning'|'error', text: string}>
     */
    public static function checks(): array
    {
        $raw = strtolower(trim((string) config('registry.access_core', self::OFF)));
        $checks = [match (true) {
            ! in_array($raw, [self::OFF, self::PREPARE, self::ON, ''], true) => ['name' => 'Stellung', 'status' => 'error', 'text' => 'REGISTRY_ACCESS_CORE hat keinen gültigen Wert (aus, vorbereiten, ein). Es gilt «aus».'],
            self::active() => ['name' => 'Stellung', 'status' => 'ok', 'text' => 'ein: Es gelten die Zuweisungen.'],
            self::stage() === self::ON => ['name' => 'Stellung', 'status' => 'warning', 'text' => 'ein, aber noch nicht umgeschaltet: Es gelten weiter die bisherigen Rollen.'],
            self::stage() === self::PREPARE => ['name' => 'Stellung', 'status' => 'ok', 'text' => 'vorbereiten: Es gelten die bisherigen Rollen, Zuweisungen wirken noch nicht.'],
            default => ['name' => 'Stellung', 'status' => 'ok', 'text' => 'aus: Es gelten die bisherigen Rollen.'],
        }];
        if (self::returned()) {
            $checks[] = ['name' => 'Rückweg', 'status' => 'warning', 'text' => 'Nach dem Umschalten zurückgestellt: Bisherige Rollen gelten nur, soweit ihre Zuweisungen bestätigt sind.'];
        }
        if (self::stage() !== self::OFF) {
            foreach (self::blockers() as $text) {
                $checks[] = ['name' => 'Voraussetzung', 'status' => 'error', 'text' => $text];
            }
        }

        return $checks;
    }

    /** @return list<string> Gründe, aus denen das neue Modell nicht starten darf (M21) */
    public static function blockers(): array
    {
        return array_values(array_filter([
            AccessManifest::problems((array) config('access.core')) !== [] ? 'Das Berechtigungsmanifest ist ungültig.' : null,
            ! AccessState::enabled() ? 'Der Sperrstand des Core ist ausgeschaltet.' : null,
            AccessState::localUnconfirmed() ? 'In Produktion fehlt EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION=true.' : null,
            RoleRequests::schoolHeadAddress() === null ? 'Die Funktionsadresse der Schulleitung fehlt (Administration › Einstellungen).' : null,
            self::releaseBlocked() ? 'Auflagen vor der Freigabe der Rechte sind offen ('.implode(', ', array_keys(self::openBeforeRelease())).').' : null,
            ! SecurityLog::installed() ? 'Das Sicherheitsprotokoll ist nicht eingerichtet.' : null,
        ]));
    }

    /** @return array<int, string> Nummer → offene Auflage vor der Freigabe des Manifests */
    public static function openBeforeRelease(): array
    {
        return self::OPEN_BEFORE_RELEASE;
    }

    /**
     * Sperren die offenen Auflagen die Freigabe? Nur auf Umgebungen ohne echte Daten nicht; ein unbekannter Name der
     * Umgebung sperrt.
     */
    public static function releaseBlocked(): bool
    {
        return self::openBeforeRelease() !== [] && ! self::withoutRealData();
    }

    /** Umgebung ohne echte Daten? Ein unbekannter Name zählt nicht dazu. */
    public static function withoutRealData(): bool
    {
        return app()->environment(AppServiceProvider::DEVELOPER_ENVIRONMENTS);
    }

    /**
     * Den ersten Stand hält die Einrichtung ohne zweite Person fest. Darum nur mit dem heutigen Manifest («aus»); sonst
     * gälte das neue ungeprüft als freigegeben (1367).
     */
    public static function baselineProblem(): ?string
    {
        return self::stage() !== self::OFF && ! ManifestReleases::installed(Organization::id())
            ? 'Die erste Einrichtung geht nur mit REGISTRY_ACCESS_CORE=aus. Danach auf «vorbereiten» stellen.' : null;
    }

    private static function decide(mixed $user, string $ability, mixed $subject): bool
    {
        if (! $user instanceof User) {
            return false;
        }
        if (! self::active()) {
            return in_array($ability, self::today($user), true);
        }

        $derived = self::derived($user, $ability, fn (string $right): bool => self::shows($user, $right));
        if ($derived !== null) {
            return $derived;
        }
        // Route und Seite fragen nach demselben Recht: Beim Aufbau einer Seite zählt ein erlaubter Zugriff einmal
        $page = $subject === null && self::eligible($user) ? self::page() : null;
        $key = 'registry.granted.'.$user->id.'.'.$ability;
        if ($page?->attributes->get($key) === true) {
            return true;
        }
        $claim = self::claim($user, self::secondFactorAt($user));
        $allowed = $claim !== null && self::misfit($user, $claim, $ability, $subject !== null)
            ? self::refuse($claim, $ability)
            : AccessGates::decide(fn (): ?RoleClaim => $claim, $user, $ability, $subject ?? ($claim === null ? null : (self::scopes($user, $claim) ?: null)))->allowed;
        if ($allowed) {
            $page?->attributes->set($key, true);
        }

        return $allowed;
    }

    /**
     * Rechte, über die nicht das Manifest entscheidet: aus anderen abgeleitet, ohne eigene Daten und darum ohne Eintrag (M3).
     *
     * @param  Closure(string): bool  $has
     */
    private static function derived(User $user, string $ability, Closure $has): ?bool
    {
        return match ($ability) {
            'administration.access' => array_any(self::ADMINISTRATION, fn (string $right): bool => AppServiceProvider::abilityOffered($right) && $has($right)),
            // zweite Person: im neuen Modell die Genehmigung des Core
            'roles.confirm' => self::eligible($user) && ! $user->isPrimaryOffice() && AccessAdmin::available() && (self::viaIdent($user)
                // aus dem Token (Core MX11), und erst nach der Freigabe in Ident (RO28 FS4, 1450)
                ? self::carries(self::view($user), 'roles.confirm') && AccessAdmin::allowsAssignments(Organization::id(), $user->id, AccessAdministration::APPROVALS_APPROVE)
                : AccessAdmin::allows(Organization::id(), $user->id, AccessAdministration::APPROVALS_APPROVE)),
            default => null,
        };
    }

    /**
     * Gilt eine Funktion mit dem Recht, für die ganze Schule zu genehmigen, in der laufenden Sitzung über Ident seit mindestens so vielen Tagen (1 bis 29)?
     * null, wenn Ident den Tag bei keiner nennt. Den Tag weder speichern noch protokollieren noch anzeigen (MX22).
     */
    public static function approverHeldFor(User $user, int $days): ?bool
    {
        $entries = array_filter(self::claim($user, self::secondFactorAt($user))->entries ?? [],
            fn (ClaimEntry $entry): bool => $entry->validAt(now()) && array_keys($entry->scopes) === ['organization'] && AccessAdministration::grants($entry->sourceRole, AccessAdministration::APPROVALS_APPROVE));

        return self::heldFor($entries, $days);
    }

    /** Wie {@see approverHeldFor()}, für die Kontoverwaltung. */
    public static function managerHeldFor(User $user, int $days): ?bool
    {
        return self::heldFor(self::managerEntries($user), $days);
    }

    /** @return list<string> Zuweisungen, aus denen das Recht zur Kontoverwaltung stammt */
    public static function managerAssignments(User $user): array
    {
        return array_values(array_unique(array_map(fn (ClaimEntry $entry): string => $entry->assignment, self::managerEntries($user))));
    }

    /** @return list<ClaimEntry> */
    private static function managerEntries(User $user): array
    {
        $view = self::view($user);

        return array_values(array_filter($view['entries'], fn (ClaimEntry $entry): bool => self::allows(['entries' => [$entry]] + $view, 'users.manage')));
    }

    /** @param array<array-key, ClaimEntry> $entries */
    private static function heldFor(array $entries, int $days): ?bool
    {
        return array_any($entries, fn (ClaimEntry $entry): bool => $entry->validFrom !== null)
            ? array_any($entries, fn (ClaimEntry $entry): bool => $entry->heldFor($days, now())) : null;
    }

    /**
     * Rollen und Rechte der angemeldeten Person nach dem Core (#530). Er liest den Claim nur aus seinen eigenen Gates; die Registry
     * entscheidet selbst ({@see decide()}) und setzt ihre Gates danach wieder ein.
     *
     * @return array<string, mixed> wie {@see RightsOverview::current()}
     */
    public static function overview(): array
    {
        RightsOverview::using(new AccessTexts);
        AccessGates::register(fn (mixed $user): ?RoleClaim => $user instanceof User ? self::claim($user, null) : null);
        try {
            return RightsOverview::current();
        } finally {
            self::defineGates();
        }
    }

    /**
     * Baustein des Core ausführen, der das Recht der angemeldeten Person selbst prüft (#1044): mit ihrem zweiten Faktor. Danach gelten wieder
     * die Gates der Registry.
     *
     * @template T
     *
     * @param  Closure(): T  $step
     * @return T
     */
    public static function withClaims(Closure $step): mixed
    {
        AccessGates::register(fn (mixed $user): ?RoleClaim => $user instanceof User ? self::claim($user, self::secondFactorAt($user)) : null);
        try {
            return $step();
        } finally {
            self::defineGates();
        }
    }

    /**
     * Nennt das Token von Ident Rollen, die nicht zum Konto passen ({@see fitting()})? Dann die passenden mit ihrem spätesten
     * Ende (null = unbefristet), sonst null. Die Übersicht des Core kennt diese Regel der Registry nicht.
     *
     * @return array<string, DateTimeImmutable|null>|null
     */
    public static function fittingRoles(User $user): ?array
    {
        $claim = self::claim($user, null);
        $entries = $claim === null ? [] : self::fitting($user, $claim);
        if ($claim === null || count($entries) === count(self::fromSource($claim))) {
            return null;
        }
        $roles = [];
        foreach ($entries as $entry) {
            $known = array_key_exists($entry->role, $roles);
            $roles[$entry->role] = ! $known ? $entry->validUntil : ($roles[$entry->role] === null || $entry->validUntil === null ? null : max($roles[$entry->role], $entry->validUntil));
        }

        return $roles;
    }

    /**
     * Bisherige Rollen, die gelten: nur ausserhalb des neuen Modells.
     *
     * @return list<string>
     */
    public static function todayRoles(User $user): array
    {
        return self::withheld($user) ? [] : self::roles($user);
    }

    /** @return list<string> Rechte einer bisherigen Rolle */
    public static function todayRights(string $role): array
    {
        return (self::stage() === self::OFF ? Abilities::roles() : self::$today)[$role] ?? [];
    }

    /** Claim aus den wirksamen Zuweisungen; ohne aktives Konto dieser Schule keiner (M7). */
    private static function claim(User $user, ?int $secondFactorAt): ?RoleClaim
    {
        try {
            if (! self::eligible($user)) {
                return null;
            }

            // Eigene Sitzung neben Ident: Den Claim wählt der Core nach der Anmeldung, nie beide Quellen (#432 R1, R2). Von
            // anderen Konten sind nur lokale Rollen bekannt; ein verknüpftes hat keine (R14).
            return AccessState::connected() && self::ownSession($user)
                ? AccessSession::roleClaim(request(), Organization::id(), $user->id, $secondFactorAt)
                : LocalClaim::forAccount(Organization::id(), $user->id, $secondFactorAt);
        } catch (Throwable $e) {
            report($e);

            return null;   // im Zweifel keine Rechte (R34)
        }
    }

    /** Rollen aus Ident eingeschaltet, aber unvollständig: kein Rückfall auf lokale Rollen, auch nicht auf die bisherigen (1384). */
    public static function withheld(User $user): bool
    {
        // jede Verknüpfung zählt: Fehlt der Aussteller in der Umgebung, kennt der Core ihn nicht
        return IdentRoles::broken() && DB::table(Federation::TABLE)->where('account_id', $user->id)->exists();
    }

    private static function eligible(User $user): bool
    {
        return self::state() === self::SWITCHED && self::present($user) && ! self::withheld($user);
    }

    private static function present(User $user): bool
    {
        return $user->isActive() && ! $user->isEmergency() && $user->organization_id === Organization::id() && (! $user->is_test_persona || TestMode::enabled());
    }

    /**
     * Stand eines Kontos für die Anzeige: Zuweisungen, freigegebenes Manifest und Sperrstand, beim Aufbau einer Seite einmal gelesen.
     *
     * @return array{claim: RoleClaim|null, manifest: array<array-key, mixed>, entries: list<ClaimEntry>, stale: bool, scopes: array<string, list<string>>}
     */
    private static function view(User $user): array
    {
        $request = self::page();
        $key = 'registry.role_view.'.$user->id.'.'.$user->organization_id.'.'.(self::eligible($user) ? 1 : 0).(self::ownSession($user) ? '.eigene' : '');
        $view = $request?->attributes->get($key);
        if (is_array($view)) {
            /** @var array{claim: RoleClaim|null, manifest: array<array-key, mixed>, entries: list<ClaimEntry>, stale: bool, scopes: array<string, list<string>>} $view */
            return $view;
        }
        $view = self::viewOf($user, AccessState::enabled() && ! AccessState::localUnconfirmed() ? self::claim($user, now()->getTimestamp()) : null);
        $request?->attributes->set($key, $view);

        return $view;
    }

    /** @return array{claim: RoleClaim|null, manifest: array<array-key, mixed>, entries: list<ClaimEntry>, stale: bool, scopes: array<string, list<string>>} */
    private static function viewOf(User $user, ?RoleClaim $claim): array
    {
        return $claim === null ? ['claim' => null, 'manifest' => [], 'entries' => [], 'stale' => true, 'scopes' => []]
            : [
                'claim' => $claim,
                // wie AccessCheck: nur, was die Schule freigegeben hat, für Rollen aus Ident dort (RO28, Core #468)
                'manifest' => ReleasedRights::forClaim($claim),
                'entries' => self::fitting($user, $claim),
                'stale' => AccessState::isStale($claim->organizationId, AccessState::sourceOf($claim)),
                'scopes' => self::scopes($user, $claim),
            ];
    }

    /** @return list<ClaimEntry> ohne Rollen, die es aus dieser Quelle nie gibt: kein Fehler der Zuweisung, darum ohne Hinweis */
    private static function fromSource(RoleClaim $claim): array
    {
        $never = self::neverFrom($claim);

        return array_values(array_filter(AccessState::allowed($claim), fn (ClaimEntry $entry): bool => ! in_array($entry->role, $never, true)));
    }

    /** @return list<string> */
    private static function neverFrom(RoleClaim $claim): array
    {
        return AccessState::sourceOf($claim) === AccessState::LOCAL ? array_keys(AccessFunctions::ONLY_FROM_IDENT) : AccessFunctions::NEVER_FROM_IDENT;
    }

    /** @return list<string> Rollen, die es aus der Quelle der laufenden Sitzung nie gibt (Auflagen 1544, 1545) */
    public static function impossibleRoles(User $user): array
    {
        $claim = self::claim($user, null);

        return $claim === null ? [] : self::neverFrom($claim);
    }

    /**
     * Einträge, die zur Art des Kontos passen (#433 P2, P4, P5). Lokale Zuweisungen prüft die Registry bei der Vergabe
     * ({@see AccessFunctions::problem()}), solche aus Ident erst hier: Ein Konto einer Primarschulgemeinde erhält nur deren
     * Rollen, nur für die eigene Gemeinde im offenen Übertritt, den die Zuweisung nennt, und höchstens bis zum Ende des Schuljahrs; alle anderen
     * Konten erhalten sie nie (KONZEPT-IDENT UT8, #510). Einzelne Rollen gibt es nur aus einer der beiden Quellen (Auflagen 1544, 1545);
     * jene der Leitung und der abgebenden Lehrperson gelten nur für das eigene Konto und nur mit gültiger Bindung (Auflagen 2119, 2144).
     *
     * @return list<ClaimEntry>
     */
    private static function fitting(User $user, RoleClaim $claim): array
    {
        $entries = self::fromSource($claim);
        if (AccessState::sourceOf($claim) === AccessState::LOCAL) {
            return $entries;
        }
        if ($user->isTransitionTeacher()) {
            $bound = TeacherAccounts::boundClasses($user);

            return array_values(array_filter($entries, fn (ClaimEntry $entry): bool => $entry->role === AccessFunctions::TEACHER_ROLE
                && in_array(TransitionTokens::teacherClass($entry->scopes, $entry->validUntil)?->id, $bound, true)));
        }
        $entries = array_values(array_filter($entries, fn (ClaimEntry $entry): bool => $entry->role !== AccessFunctions::TEACHER_ROLE));
        $primary = $user->isPrimaryOffice();
        $municipality = MunicipalityDeliveries::municipalityOf($user);
        $end = AccessFunctions::schoolYearEnd()->addDay();   // exklusiv
        // Was aus der Funktion der Leitung stammt, gilt nur mit gültiger Bindung, auch die Liste der Gemeinde: Beenden und die Sperre nach einer Sicherung
        // wirken so sofort, bevor EduKSX-Ident folgt, nach dem Ausschalten auch für jedes Konto, das je eine hatte (Auflagen 1516, 2119, 2144)
        $lead = fn (ClaimEntry $entry): bool => $entry->sourceRole === AccessFunctions::LEAD || $entry->role === LeadAccounts::ROLE;
        $bound = $primary && (TransitionCodes::wanted() || $user->transition_linked_on !== null) && array_any($entries, $lead) ? LeadAccounts::boundMunicipalities($user) : null;

        return array_values(array_filter($entries, fn (ClaimEntry $entry): bool => in_array($entry->role, AccessFunctions::PRIMARY_ROLES, true) === $primary
            && ($bound === null || ! $lead($entry) || in_array($entry->scopes[self::MUNICIPALITY] ?? '', $bound, true))
            && (! $primary || ($municipality !== null && $entry->validUntil !== null && $entry->validUntil <= $end
                && TransitionTokens::round($entry->scopes, $municipality, $entry->validUntil) !== null))));
    }

    /**
     * Gibt nur ein Eintrag, der nicht zum Konto passt, dieses Recht? Sonst entscheidet und protokolliert der Core, mit dem
     * wahren Grund (Auflage 1403). Nennt die Anfrage eigene Geltungsbereiche, genügt ein unpassender Eintrag mit diesem Recht: Der Core
     * sähe auch ihn, etwa für eine andere Gemeinde (1405).
     */
    private static function misfit(User $user, RoleClaim $claim, string $ability, bool $scoped = false): bool
    {
        $all = AccessState::allowed($claim);
        $view = self::viewOf($user, $claim);

        return count($view['entries']) !== count($all)
            && ($scoped ? array_any($all, fn (ClaimEntry $entry): bool => ! in_array($entry, $view['entries'], true)
                && in_array($ability, (array) ($view['manifest']['roles'][$entry->role] ?? []), true)) : (! self::allows($view, $ability) && self::allows(['entries' => $all] + $view, $ability)));
    }

    /**
     * Verweigern mit Eintrag im Protokoll wie beim Core: bei erhöhtem Schutz mit den Datensätzen.
     *
     * @param  list<string>  $records  IDs
     */
    private static function refuse(RoleClaim $claim, string $ability, array $records = []): bool
    {
        $manifest = (array) config('eduksx.access');
        if ($records === [] || ! AccessManifest::elevated($manifest, $ability)) {
            return AccessCheck::denied($ability, $claim, 'organization')->allowed;
        }
        AccessAudit::record(new AccessDecision(false, AccessDecision::NO_PATH, $ability, audit: true), $claim, 'organization', [
            'elevated' => true, 'category' => (string) ($manifest['abilities'][$ability]['category'] ?? ''),
            'records' => array_slice(array_values(array_unique($records)), 0, AccessCheck::MAX_RECORDS), 'export' => str_contains($ability, '.export'),
        ]);

        return false;
    }

    /**
     * Gilt dieses Recht für die Einschulung (KONZEPT-IDENT UT8, #510)? Rollen aus Ident gelten nur für die Übertritte, die sie nennen, und nur
     * in der eigenen Sitzung. Für andere Konten entscheidet das Recht allein, darum immer true.
     */
    public static function reachesRound(User $user, string $ability, string $roundId): bool
    {
        if (! self::active() || ! AccountRights::managedInIdent($user)) {
            return true;
        }
        $municipality = MunicipalityDeliveries::municipalityOf($user);
        if ($municipality === null || ! self::viaIdent($user)) {
            return false;
        }
        $view = self::view($user);

        return array_any($view['entries'], fn (ClaimEntry $entry): bool => self::allows(['entries' => [$entry]] + $view, $ability)
            && TransitionTokens::round($entry->scopes, $municipality, $entry->validUntil)?->id === $roundId);
    }

    /**
     * Hat das Konto dieses Recht in genau diesem Geltungsbereich (#1031)? Für Rechte der Zusatzrolle, die {@see scopes()} nie nennt. Nur
     * voraussichtlich, ohne zweiten Faktor und ohne Protokoll; vor dem Lesen entscheidet {@see allowsWithin()}.
     *
     * @param  array<string, list<string>>  $scopes
     */
    public static function showsWithin(User $user, string $ability, array $scopes): bool
    {
        return self::active() && self::allows(['scopes' => $scopes] + self::view($user), $ability);
    }

    /**
     * Wie {@see showsWithin()}, verbindlich: mit frischem zweitem Faktor und Eintrag im Sicherheitsprotokoll.
     *
     * @param  array<string, list<string>>  $scopes
     * @param  list<string>  $records  IDs
     */
    public static function allowsWithin(User $user, string $ability, array $scopes, array $records): bool
    {
        $claim = self::active() ? self::claim($user, self::secondFactorAt($user)) : null;

        return $claim !== null && AccessCheck::decide($claim, new AccessRequest($ability, $claim->organizationId, $scopes, $records))->allowed;
    }

    /**
     * Geltungsbereiche eines Primar-Kontos, immer aus dem Konto. Bei lokalen Rollen die Kennung der eigenen Gemeinde auf der Plattform, bei
     * Rollen aus Ident die geprüften Kennungen des Übertritts und der Gemeinde darin ({@see fitting()}).
     *
     * @return array<string, list<string>>
     */
    private static function scopes(User $user, RoleClaim $claim): array
    {
        if (! $user->isPrimaryOffice() && ! $user->isTransitionTeacher()) {
            return [];
        }
        if (AccessState::sourceOf($claim) !== AccessState::LOCAL) {
            $entries = self::fitting($user, $claim);
            $ids = fn (string $type): array => array_values(array_unique(array_map(fn (ClaimEntry $entry): string => $entry->scopes[$type], $entries)));
            if ($user->isTransitionTeacher()) {
                return $entries === [] ? [] : [self::TRANSITION => $ids(self::TRANSITION), self::TRANSITION_CLASS => $ids(self::TRANSITION_CLASS)];
            }

            return $entries === [] ? [] : [self::TRANSITION => $ids(self::TRANSITION), self::MUNICIPALITY => $ids(self::MUNICIPALITY)];
        }
        $id = MunicipalityDeliveries::municipalityOf($user)?->platform_id;

        return $id === null || $id === '' ? [] : [self::MUNICIPALITY => [$id]];
    }

    /**
     * Einträge einer abgebenden Lehrperson oder Leitung im Token der eigenen Sitzung, noch ohne Vergleich mit den Bindungen: nur, um sie nach der
     * Anmeldung zuzuordnen ({@see TeacherAccounts::claim()}, {@see LeadAccounts::claim()}). Gibt nie ein Recht.
     *
     * @return list<ClaimEntry>
     */
    public static function ownEntries(User $user, string $role): array
    {
        $claim = self::active() && ($user->isTransitionTeacher() || $user->isPrimaryOffice()) && self::viaIdent($user) ? self::claim($user, null) : null;

        return $claim === null ? [] : array_values(array_filter(self::fromSource($claim), fn (ClaimEntry $entry): bool => $entry->role === $role && $entry->validAt(now())));
    }

    /**
     * Gültige Bindungen der abgebenden Lehrperson, für die ihr Token das Recht zur eigenen Klasse trägt.
     *
     * @return Collection<int, TransitionAssignmentBinding>
     */
    public static function teacherBindings(User $user): Collection
    {
        if (! self::active() || ! $user->isTransitionTeacher() || ! self::viaIdent($user)) {
            return new Collection;
        }
        $view = self::view($user);
        $classes = [];
        foreach ($view['entries'] as $entry) {
            if (self::allows(['entries' => [$entry]] + $view, TeacherAccounts::RIGHT)) {
                $classes[] = TransitionTokens::teacherClass($entry->scopes, $entry->validUntil)?->id;
            }
        }

        return TransitionAccesses::usable(TransitionAssignmentBinding::query())->where('user_id', $user->id)
            ->whereIn('transition_scope_class_id', array_filter($classes))->with(['transitionClass.school', 'teacher'])->get();
    }

    /** Nach dem Zuordnen in derselben Anfrage neu lesen. */
    public static function forgetView(User $user): void
    {
        $request = self::page();
        foreach ($request === null ? [] : $request->attributes->keys() as $key) {
            if (str_starts_with($key, 'registry.role_view.'.$user->id.'.')) {
                $request->attributes->remove($key);
            }
        }
    }

    /**
     * Rechte aus den Zuweisungen, auch vor dem Umschalten: für die Prüfung davor. Ohne die abgeleiteten Rechte.
     *
     * @return list<string>
     */
    public static function assigned(User $user): array
    {
        $view = self::viewOf($user, self::present($user) ? LocalClaim::forAccount(Organization::id(), $user->id, now()->getTimestamp()) : null);

        return array_values(array_filter(self::abilities(), fn (string $ability): bool => ! in_array($ability, self::DERIVED, true) && self::allows($view, $ability)));
    }

    /**
     * Rollen der Registry in der eigenen Sitzung über Ident, nach dem Sperrstand erlaubt; null, wenn diese Sitzung nicht
     * über Ident läuft oder das Konto ein anderes ist (#432 R2, R15). Die Rolle, nicht die Funktion: Welche Funktion eine
     * Rolle erhält, passt die Schule in Ident an (R6).
     *
     * @return list<string>|null
     */
    public static function identRoles(User $user): ?array
    {
        if (! self::active() || ! self::viaIdent($user)) {
            return null;
        }
        $view = self::view($user);

        return array_values(array_unique(array_map(fn (ClaimEntry $entry): string => $entry->role, $view['stale'] ? [] : $view['entries'])));
    }

    /**
     * Hat dieses Primar-Konto in der eigenen Sitzung über Ident keine Funktion für seine Gemeinde (#433 P2)? Ein veralteter
     * Sperrstand zählt nicht dazu: Dann gelten nur heikle Rechte nicht. `mismatch`: Das Token nennt Funktionen, aber keine passende.
     *
     * @return 'none'|'mismatch'|null
     */
    public static function withoutMunicipality(User $user): ?string
    {
        if (! $user->isPrimaryOffice() || ! self::active() || ! self::viaIdent($user)) {
            return null;
        }
        ['claim' => $claim, 'entries' => $entries] = self::view($user);

        return $entries !== [] ? null : ($claim !== null && AccessState::allowed($claim) !== [] ? 'mismatch' : 'none');
    }

    /**
     * Hat dieses Konto in der eigenen Sitzung über Ident nur darum keine Rechte, weil die Schule dort keines der Rechte
     * seiner Rollen freigegeben hat (RO28)? Rollen ohne eigene Rechte zählen nicht dazu; wer mit Rechten des Core arbeiten
     * kann (Zuweisungen, Halt), braucht den Hinweis nicht.
     */
    public static function unreleased(User $user): bool
    {
        if (! self::active() || ! self::viaIdent($user)) {
            return false;
        }
        ['manifest' => $manifest, 'entries' => $entries] = self::view($user);
        $any = fn (array $manifest): bool => array_any($entries, fn (ClaimEntry $entry): bool => ($manifest['roles'][$entry->role] ?? []) !== []);

        return $any((array) config('eduksx.access')) && ! $any($manifest) && ! in_array(true, AuditHoldArea::links($user), true);
    }

    /**
     * Trägt eine Rolle dieser Sitzung das Recht nach dem freigegebenen Stand?
     *
     * @param  array{claim: RoleClaim|null, manifest: array<array-key, mixed>, entries: list<ClaimEntry>, stale: bool, scopes: array<string, list<string>>}  $view
     */
    private static function carries(array $view, string $ability): bool
    {
        return array_any($view['entries'], fn (ClaimEntry $entry): bool => in_array($ability, $view['manifest']['roles'][$entry->role] ?? [], true));
    }

    /** Wo Funktionen vergeben werden, seit sie nicht mehr am Konto stehen. */
    public static function moved(?User $user = null): string
    {
        return IdentRoles::leads() || ($user !== null && AccountRights::managedInIdent($user)) ? IdentRoles::GRANTED_THERE : self::MOVED;
    }

    /** Bezeichnung eines Rechts. */
    public static function label(string $ability): string
    {
        return ((array) config('access.core.abilities'))[$ability]['label'] ?? $ability;
    }

    /** Anfrage, die eine Seite aufbaut. Nur dort merken: Aktionen prüfen unter der Sperre neu, Befehle und Warteschlange laufen lange. */
    private static function page(): ?Request
    {
        return app()->bound('request') && request()->route() !== null && request()->isMethodSafe() ? request() : null;
    }

    /** Gehört die laufende Sitzung diesem Konto? In Befehlen und in der Warteschlange nie. */
    private static function ownSession(User $user): bool
    {
        return app()->bound('request') && request()->hasSession() && auth()->id() === $user->id;
    }

    /** Ist dieses Konto in der laufenden Sitzung über Ident angemeldet, mit Rollen von dort? */
    public static function viaIdent(User $user): bool
    {
        return AccessState::beside() && self::ownSession($user) && AccessSession::source(request()) === AccessState::IDENT;
    }

    /** Bestätigung mit dem zweiten Faktor in der Sitzung der angemeldeten Person; für andere Konten nie. */
    private static function secondFactorAt(User $user): ?int
    {
        if (! app()->bound('session') || auth()->id() !== $user->id) {
            return null;
        }
        $at = max((int) session(TwoFactor::SESSION_CONFIRMED, 0), (int) session(TwoFactor::SESSION_STEP_UP, 0));

        return $at > 0 ? $at : null;
    }

    private static function state(): string
    {
        ['since' => $since, 'ended' => $ended, 'readable' => $readable] = app(self::MEMO);

        return match (true) {
            ! $readable => self::UNREADABLE,
            $since !== null && $ended === null => self::SWITCHED,
            default => self::BEFORE,
        };
    }

    /**
     * Vermerke lesen. Schlägt das fehl, gilt weder das eine noch das andere Modell: Niemand hat Rechte.
     *
     * @return array{since: string|null, ended: string|null, readable: bool}
     */
    private static function marks(): array
    {
        try {
            $rows = DB::table('settings')->whereIn('key', [self::SINCE, self::ENDED])->pluck('value', 'key');
            $value = fn (string $key): ?string => $rows->has($key) ? (string) json_decode((string) $rows->get($key)) : null;

            return ['since' => $value(self::SINCE), 'ended' => $value(self::ENDED), 'readable' => true];
        } catch (Throwable $e) {
            report($e);

            return ['since' => null, 'ended' => null, 'readable' => false];
        }
    }
}
