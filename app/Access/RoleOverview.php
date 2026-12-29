<?php

namespace App\Access;

use App\Models\User;
use App\Providers\AppServiceProvider;

/**
 * Rollen der Registry mit ihren Rechten für «Rollen und Berechtigungen» (#912), im bisherigen oder im neuen Rollenmodell
 * ({@see RoleModel::active()}). Nur Texte und die Anzahl Konten, nie Namen. Zugriffe entscheidet weiter allein das Gate.
 */
final class RoleOverview
{
    public const SCHOOL = 'Ganze Schule';

    public const HOUSE = 'Schulhaus';

    private const NO_LEARNERS = 'Keine Lernenden';

    /** Bereich und Einschränkung, wo sie nicht «Sekundarschule» und «Ganze Schule» sind */
    private const PLACE = [
        'primary_office' => ['primar', 'Schulgemeinde'],
        'primary_office_admin' => ['primar', 'Schulgemeinde'],
        'primary_staff_manager' => ['primar', 'Schulgemeinde'],
        'primary_proposer' => ['primar', 'Schulgemeinde'],
        'transition_teacher' => ['zugang', 'Klasse'],
        'technician' => ['sek', self::NO_LEARNERS],
        'developer' => ['sek', self::NO_LEARNERS],
        'account_manager' => ['sek', self::NO_LEARNERS],
        'approver' => ['sek', self::NO_LEARNERS],
        'audit_hold' => ['sek', self::NO_LEARNERS],
        'primary_office_inviter' => ['sek', self::NO_LEARNERS],
        'transition_access_reviewer' => ['sek', self::NO_LEARNERS],
    ];

    /** Texte der bisherigen Rollen, die der neue Zuschnitt nicht kennt oder anders fasst */
    private const TODAY = [
        'admin' => 'Führt die Einschulung, verwaltet Konten und Einstellungen.',
        'primary_office_admin' => 'Wie «Schulverwaltung Primarschule», erfasst dazu Personen der eigenen Schulgemeinde.',
        'subject_access' => 'Zusatzrolle: erstellt Auskünfte an betroffene Personen, soweit die eigenen Leserechte reichen.',
    ];

    private const SHORT = [
        'secretariat' => 'Sekretariat', 'school_head' => 'Schulleitung', 'special_needs' => 'Sonderpäd.',
        'primary_office' => 'Schulverwaltung', 'primary_office_admin' => 'Schulverwaltung – Admin',
    ];

    /** Bereich der Rechte nach dem Teil vor dem Punkt, in der Reihenfolge der Anzeige */
    private const TOPICS = [
        'Übertritt' => ['transition_rounds', 'imports', 'invitations', 'transition_classes', 'transition_proposals', 'transition_assignments', 'primary_leads', 'primary_offices', 'organizations'],
        'Angaben der Lernenden' => ['transition_students', 'student_languages', 'student_origins'],
        'Zuteilung und Klassen' => ['placement_decisions', 'signature_requests', 'signed_decisions', 'second_talks', 'second_talk_teachers', 'placement_wishes', 'class_assignments'],
        'Eltern' => ['parent_access', 'parent_reports'],
        'Schullaufbahn' => ['career_events', 'career_measures', 'learners', 'escola_transfers'],
        'Auswertung' => ['statistics', 'transition_statistics'],
        'Primarschulgemeinde' => ['primary_deliveries', 'primary_staff'],
    ];

    private const REST = 'Administration';

    /** Besondere Angaben: Bezeichnung, Recht zum Lesen, dazu ein Recht, mit dem die Rolle sie teilweise sieht oder ungesehen weitergibt, und der Text dafür */
    private const SPECIAL = [
        ['AHV-Nummer', 'transition_students.read_ahv_sensitive', 'transition_students.export_ahv_sensitive', 'AHV-Nummer: nicht auf den Seiten, aber in den Importdateien für CMI und Escola enthalten'],
        ['Sonderpädagogische Massnahmen', 'transition_students.read_special_needs', 'escola_transfers.write', 'Sonderpädagogische Massnahmen: nicht auf den Seiten, die Übertragung ins Escola-Dossier gibt die Beilage «Fördermassnahmen» aber weiter'],
        ['Besondere Angaben der Gemeindeliste (z. B. Konfession, Gesundheit)', 'transition_students.read_special_details', 'transition_students.export_special_details', 'Besondere Angaben der Gemeindeliste (z. B. Konfession, Gesundheit): nicht auf den Seiten, aber in den Importdateien für CMI und Escola enthalten'],
        ['Abteilung, Elternerklärung, Bemerkungen, Schulpflege und Rekurs', 'placement_decisions.read_sensitive', 'placement_decisions.read_form_sensitive', 'Bemerkungen, Schulpflege und Rekurs; Abteilung und Elternerklärung sieht sie'],
    ];

    /** Zusatzrollen des neuen Modells: öffnen Seiten nur zusammen mit dieser Rolle */
    private const WITH = [
        'primary_office_inviter' => 'editor', 'transition_access_reviewer' => 'reader',
        'primary_staff_manager' => 'primary_office', 'primary_proposer' => 'primary_office',
    ];

    /**
     * @return list<array{id: string, area: string, name: string, short: string, text: string, scope: string, with: string|null, given: string, accounts: int|null,
     *     topics: list<array{label: string, rights: list<string>}>, hidden: list<string>, rights: list<string>}>
     */
    public static function roles(): array
    {
        $active = RoleModel::active();
        $labels = (array) config($active ? 'access.core.abilities' : 'access.today.abilities');
        // nach dem Rückweg ruhen Rollen einzelner Konten (RoleModel::dormant): dann keine Zahl
        $accounts = $active || RoleModel::returned() ? null : self::accounts();
        $roles = [];
        foreach (array_keys((array) config($active ? 'access.core.roles' : 'access.today.roles')) as $role) {
            $role = (string) $role;
            if ($role === EmergencyAccounts::ROLE) {
                continue;   // gehört keiner Person und hat nie Rechte der Schule
            }
            $rights = self::rights($role, $active);
            [$area, $scope] = self::PLACE[$role] ?? ['sek', $role === 'school_head' && ! HouseScope::single() ? self::HOUSE : self::SCHOOL];
            $described = (new AccessTexts)->describeRole($role);
            $name = $active ? $described['name'] ?? $role : User::ROLE_LABELS[$role] ?? $role;
            $roles[] = [
                'id' => $role, 'area' => $area, 'name' => $name, 'short' => $active ? $name : self::SHORT[$role] ?? $name,
                'text' => $active ? $described['description'] ?? '' : self::TODAY[$role] ?? $described['description'] ?? '',
                'scope' => $scope, 'with' => $active && isset(self::WITH[$role]) ? (new AccessTexts)->describeRole(self::WITH[$role])['name'] ?? null : null, 'given' => self::given($role, $active), 'accounts' => $accounts === null ? null : $accounts[$role] ?? 0,
                'topics' => self::topics($rights, $labels), 'hidden' => $area === 'sek' && $scope !== self::NO_LEARNERS && $role !== 'subject_access' ? self::hidden($rights) : [],
                'rights' => $rights,
            ];
        }

        return [...$roles, ...self::withoutAccount()];
    }

    /**
     * Seiten mit dem Zugriff je Rolle, fertig gerechnet: Die Oberfläche erhält keine Namen von Rechten oder Adressen.
     *
     * @param  list<array{id: string, area: string, scope: string, with: string|null, rights: list<string>}>  $roles  aus {@see roles()}
     * @return list<array{area: string, group: string, label: string, sub: bool, off: bool, access: array<string, array{actions: list<string>, scope: string}>}>
     */
    public static function pages(array $roles): array
    {
        $rights = array_column($roles, 'rights', 'id');
        $pages = [];
        foreach (PageAccess::pages() as $page) {
            $access = [];
            foreach ($roles as $role) {
                if ($role['area'] !== $page['area']) {
                    continue;
                }
                $own = $role['rights'];
                $all = $role['with'] === null ? $own : [...$own, ...$rights[self::WITH[$role['id']]] ?? []];
                // Zusatzrolle: nur, was sie selbst beiträgt
                $adds = fn (string $action): bool => array_any($page['needs'][$action], fn (array $need): bool => PageAccess::allows([$need], $all) && ($role['with'] === null || array_intersect($need, $own) !== []));
                $scope = $role['scope'] === self::HOUSE && ! $page['house'] ? self::SCHOOL : $role['scope'];
                $actions = array_values(array_filter(PageAccess::ACTIONS, fn (string $action): bool => $adds($action) && ! ($scope === self::HOUSE && in_array($action, $page['whole'], true))));
                if ($actions === [] || ! PageAccess::allows($page['needs']['read'], $all)) {
                    continue;
                }
                $access[$role['id']] = ['actions' => array_values(array_unique(['read', ...$actions])), 'scope' => $scope];
            }
            $pages[] = ['area' => $page['area'], 'group' => $page['group'], 'label' => $page['label'], 'sub' => $page['sub'], 'off' => $page['off'], 'access' => $access];
        }

        return $pages;
    }

    /** @return list<string> */
    private static function rights(string $role, bool $active): array
    {
        $rights = $active ? array_values((array) config('access.core.roles.'.$role)) : RoleModel::todayRights($role);
        /** @var list<string> $rights */
        $rights = array_values(array_filter($rights, fn (string $right): bool => AppServiceProvider::abilityOffered($right)));
        // im neuen Modell abgeleitet (RoleModel::derived)
        if ($active && array_intersect(RoleModel::ADMINISTRATION, $rights) !== []) {
            $rights[] = 'administration.access';
        }

        return $rights;
    }

    /** @return array<string, int> Rolle → Anzahl Konten in Gebrauch, ohne Testpersonen */
    private static function accounts(): array
    {
        /** @var array<string, int> $counts */
        $counts = User::query()->inUse()->where('is_test_persona', false)->toBase()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role')
            ->map(fn (mixed $total): int => (int) $total)->all();
        $counts['subject_access'] = User::query()->inUse()->where('is_test_persona', false)->whereNotNull('subject_access_at')->whereIn('role', User::SUBJECT_ACCESS_BASE_ROLES)->count();

        return $counts;
    }

    private static function given(string $role, bool $active): string
    {
        return match (true) {
            $role === 'transition_teacher', $role === 'primary_proposer' => 'Zuweisung in EduKSX-Ident',
            $active => 'Organisations-Admin, unter «Zuweisungen»',
            in_array($role, User::PRIMARY_OFFICE_ROLES, true) => 'Einladung der Schulverwaltung Sek',
            in_array($role, User::ESCALATING_ROLES, true), $role === 'subject_access' => 'Antrag und zweite Person',
            default => 'Administration',
        };
    }

    /**
     * @param  list<string>  $rights
     * @param  array<array-key, mixed>  $labels
     * @return list<array{label: string, rights: list<string>}>
     */
    private static function topics(array $rights, array $labels): array
    {
        $topics = [];
        foreach (array_keys($labels) as $right) {
            $label = $labels[$right]['label'] ?? null;
            if (! in_array($right, $rights, true) || ! is_string($label)) {
                continue;
            }
            $prefix = explode('.', (string) $right)[0];
            $topic = array_find_key(self::TOPICS, fn (array $prefixes): bool => in_array($prefix, $prefixes, true)) ?? self::REST;
            $topics[$topic][] = AccessTexts::plain($label);
        }
        $ordered = [];
        foreach ([...array_keys(self::TOPICS), self::REST] as $topic) {
            if (isset($topics[$topic])) {
                $ordered[] = ['label' => $topic, 'rights' => $topics[$topic]];
            }
        }

        return $ordered;
    }

    /**
     * @param  list<string>  $rights
     * @return list<string>
     */
    private static function hidden(array $rights): array
    {
        $hidden = [];
        foreach (self::SPECIAL as [$label, $read, $partly, $text]) {
            if (! in_array($read, $rights, true)) {
                $hidden[] = in_array($partly, $rights, true) ? $text : $label;
            }
        }

        return $hidden;
    }

    /** @return list<array{id: string, area: string, name: string, short: string, text: string, scope: string, with: string|null, given: string, accounts: null, topics: list<array{label: string, rights: list<string>}>, hidden: list<string>, rights: list<string>}> */
    private static function withoutAccount(): array
    {
        return [
            [
                'id' => 'teacher', 'area' => 'zugang', 'name' => 'Klassenlehrperson Primar', 'short' => 'Klassenlehrperson',
                'text' => 'Bearbeitet die Übertrittsformulare der eigenen Klasse, mit Link und Code.', 'scope' => 'Klasse', 'with' => null, 'given' => 'Einladung der Schulverwaltung Sek', 'accounts' => null,
                'topics' => [['label' => 'Eigene Klasse', 'rights' => ['Formulare, Zuteilung und Beilage «Fördermassnahmen» der eigenen Klasse bearbeiten', 'AHV-Nummer der eigenen Klasse erfassen', 'Gespräche und Terminfenster planen', 'Elternzugänge der eigenen Klasse senden']]],
                'hidden' => [], 'rights' => [PageAccess::TEACHER],
            ],
            [
                'id' => 'parent', 'area' => 'zugang', 'name' => 'Eltern', 'short' => 'Eltern',
                'text' => 'Sehen und bestätigen die Angaben zum eigenen Kind, mit Brief oder E-Mail und Code.', 'scope' => 'Eigenes Kind', 'with' => null, 'given' => 'Klassenlehrperson', 'accounts' => null,
                'topics' => [['label' => 'Eigenes Kind', 'rights' => ['Angaben prüfen und Korrekturen melden', 'Gesprächstermin buchen', 'Rückmeldung und Einteilungsgesuch abgeben']]],
                'hidden' => [], 'rights' => [PageAccess::PARENT],
            ],
        ];
    }
}
