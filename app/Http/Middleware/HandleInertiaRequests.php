<?php

namespace App\Http\Middleware;

use App\Access\AccountRights;
use App\Access\AuditHoldArea;
use App\Access\HouseScope;
use App\Access\Ident\IdentHandover;
use App\Access\Ident\IdentLinks;
use App\Access\MailSettingsNotice;
use App\Approvals\RealDataGate;
use App\Demo\DemoMailbox;
use App\Demo\DemoMode;
use App\Demo\DemoTour;
use App\Http\Controllers\Verwaltung\AllocationController;
use App\Http\Controllers\Verwaltung\PlacementWishController;
use App\Http\Controllers\Verwaltung\TransitionProposalController;
use App\Models\ParentAccess;
use App\Models\SecondarySchoolHouse;
use App\Models\SendingMunicipality;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\User;
use App\Support\Appearance;
use App\Support\AppVersion;
use App\Support\Features;
use App\Support\MailSignInNotice;
use App\Support\RegistrySettings;
use App\Support\TitlePictures;
use App\Testing\TestMode;
use App\Transition\Access\TeacherAccess;
use App\Transition\Access\TeacherAccounts;
use App\Transition\Access\TransitionHandovers;
use App\Transition\Access\TransitionProposals;
use App\Transition\Access\TransitionSession;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\ParentTranslations;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Process\BoardCases;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Seiten mit Anmeldung nie zwischenspeichern (#492): Verlässt der Browser die Anwendung beim Abmelden, z. B. zu EduKSX-Ident,
     * zeigte «Zurück» sonst die alte Seite. Dateien setzen ihre Kopfzeilen selbst.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $signedIn = $request->user() !== null;
        $response = parent::handle($request, $next);
        if ($signedIn && ($response->headers->has('X-Inertia') || str_starts_with((string) $response->headers->get('Content-Type'), 'text/html'))) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        // Elternseiten nennen nie Konto, Menü und Hinweise der Verwaltung, auch wenn im selben Browser jemand angemeldet ist (Auflage 2175)
        $user = $request->is('eltern', 'eltern/*') ? null : $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Nur Anzeigename und Rechte; keine weiteren Kontodaten an die Oberfläche
            'auth' => $user instanceof User ? [
                'user' => ['name' => $user->name],
                'can' => $this->abilities($user),
                // Seite «Anmeldung mit EduKSX-Ident» im Personenmenü (#430)
                'ident' => IdentLinks::visible($user),
            ] : null,
            // Testmodus (KONZEPT-ADMIN AD23, nur dev): nur für festgelegte Tester:innen, sonst null
            'testMode' => $this->testMode($request),
            'demo' => $this->demo($request),
            // Änderung am E-Mail-Versand (#322, Auflage 1362): nur für die zweite Stelle, sonst null; im Elternzugang fehlt
            // die Angabe ganz
            ...($user instanceof User ? ['mailNotice' => fn (): ?string => MailSettingsNotice::for($user)] : []),
            // Versandkonto bei Microsoft abgemeldet (#1071): nur für die Administration, sonst null
            ...($user instanceof User ? ['mailSignIn' => fn (): ?array => MailSignInNotice::for($user)] : []),
            // Schulleitung ohne Schulhaus (#439 R6): Hinweis auf jeder Seite; nur angemeldet
            ...($user instanceof User ? ['withoutHouse' => HouseScope::sight($user, 'transition_rounds.read')->houses === []] : []),
            // Sperre vor echten Daten (#1070): Hinweis auf jeder Seite, nur angemeldet; null, sobald die Vorgaben erfüllt sind
            ...($user instanceof User ? ['realData' => fn (): ?array => RealDataGate::notice($user)] : []),
            'flash' => [
                'status' => $request->hasSession() ? $request->session()->get('status') : null,
            ],
            // Fusszeile auf allen Seiten (#93): nur Version und feste Adressen, keine Personendaten
            'footer' => fn (): array => $this->footer(),
            // Erscheinungsbild (#251, #785, DS11): Vorgaben und wählbare Themes der Schule, keine Personendaten
            'appearance' => fn (): array => Appearance::current(),
            // Ausgetauschte Titelbilder (#932): nur Abweichungen von der Vorgabe, ohne Konto nur Seiten der Klassenlehrpersonen und Eltern (Auflage 2330)
            'titlePictures' => fn (): array => TitlePictures::chosen($user !== null),
            // Seitenleiste (#165, EDX-UI:menue): nur angemeldet; öffentliche Seiten nennen die Schule nicht
            'shell' => fn (): ?array => $user instanceof User ? $this->shell($user) : null,
            ...($user instanceof User ? self::navCounts($request, $user) : []),
            // Register «Eltern» der Benutzerverwaltung (#1051) nur mit eingeschaltetem Elternzugang
            ...($user instanceof User && $request->is('admin/benutzer', 'admin/benutzer/*', 'admin/rollenantraege') ? ['parentRegister' => ParentAccessService::enabled()] : []),
            // Schulhäuser der Sek mit Farbe (#709): Farbe in allen Ansichten der Verwaltung, Menüpunkt «Schulhausregeln» ab zwei
            // aktiven. Keine Personendaten, nur mit dem Recht der Verwaltung Sek
            ...($user instanceof User && AccountRights::has($user, 'transition_rounds.read')
                ? ['secondaryHouses' => fn (): array => self::secondaryHouses()] : []),
            // Ruhende Bereiche und Optionen (#344, #347): Stand der Schalter für Menü und Schaltflächen. Nur angemeldet
            // und unter `/uebertritt` (Zugang der Klassenlehrperson samt Anmeldeseite); im Elternzugang fehlt die Angabe
            // ganz. Keine Personendaten.
            ...($user instanceof User || $request->is('uebertritt', 'uebertritt/*') ? ['features' => Features::all()] : []),
            // Seitenleiste der Klassenlehrperson (#673): eigener Name und eigenes Schulhaus, erst nach dem Code
            ...($request->is('uebertritt/*') ? ['teacher' => fn (): ?array => self::teacher($request)] : []),
            // Menüpunkt «Eltern» der Klassenlehrperson (#224): nur mit eingeschaltetem Elternzugang, sonst fehlt die
            // Angabe ganz (Auflage 730)
            ...(ParentAccessService::enabled() && $request->is('uebertritt', 'uebertritt/*') ? ['parentAccess' => true] : []),
            // Menüpunkt «Einteilungsgesuch» im Elternzugang (#746) und unter «Ansicht der Eltern» (#913): nur mit dem Systemschalter, sonst fehlt die Angabe ganz
            ...(($request->is('eltern/*') || ($user instanceof User && ParentAccessService::enabled() && AccountRights::has($user, 'parent_access.write'))) && RegistrySettings::parentWishes() ? ['parentWishes' => true] : []),
            // Freigegebene Sprachen des Elternzugangs (#842): fehlt ohne Freigabe; dazu die eigenen Übersetzungen aller Sprachen (#968); die Wahl selbst bleibt im Browser (Auflage 2223)
            ...($request->is('eltern', 'eltern/*') ? ParentTranslations::props() : []),
            // Elternzugang ohne Brief (#745): Hinweis, dass Eingaben erst nach Bestätigung gelten; der Zugang steht erst nach der Prüfung der Sitzung fest
            ...($request->is('eltern/*') && LoginWithoutLetter::allowed() ? ['parentLimited' => fn (): bool => ($access = $request->attributes->get(ParentSession::ATTRIBUTE)) instanceof ParentAccess && LoginWithoutLetter::applies($access),
                // was noch auf die Bestätigung der Schule wartet (#1046), ohne Inhalt
                'parentPending' => fn (): array => ($access = $request->attributes->get(ParentSession::ATTRIBUTE)) instanceof ParentAccess && LoginWithoutLetter::applies($access) ? PendingSubmissions::forParent($access) : []] : []),
            // nur informationsberechtigt (#877): Menü ohne Termin, Rückmeldung und Gesuch
            ...($request->is('eltern/*') && ParentAccessService::enabled() ? ['parentReadOnly' => fn (): bool => ($access = $request->attributes->get(ParentSession::ATTRIBUTE)) instanceof ParentAccess && ! $access->guardian->parental()] : []),
        ];
    }

    /**
     * Angaben für `AppFooter` aus `@eduksx/ui` (GUIDELINE §4.1): Version, Pflichtlinks in fester Reihenfolge und der
     * Quellcode der laufenden Version (AGPL-3.0 §13): Commit des Images, sonst Tag der Version.
     *
     * @return array<string, mixed>
     */
    public function footer(): array
    {
        $current = AppVersion::current();
        $repository = rtrim((string) config('registry.footer.repository'), '/');
        $build = strtolower(trim((string) config('registry.footer.build')));
        // DEV-Versionen haben keinen Tag: ohne Commit gilt der Tag der Version aus VERSION
        $ref = preg_match('/^[0-9a-f]{7,40}$/', $build) === 1 ? $build : 'v'.AppVersion::release();
        $link = function (string $key): ?string {
            $url = trim((string) config('registry.footer.'.$key));

            return $url !== '' ? $url : null;
        };

        $links = [];
        // Glossary nur, wenn es in dieser Umgebung eingebunden ist (Auflage 105)
        if (config('registry.glossary.enabled')) {
            $links[] = ['label' => 'Glossary', 'href' => (string) config('registry.glossary.origin'), 'external' => true];
        }

        return [
            'version' => $current['version'],
            // Stufe als Stempel hinter der Version (Core-Schema); «stabil» ohne Stempel und ohne Commit
            'stage' => $current['stage'],
            'build' => $current['stage'] === 'stabil' ? null : $current['build'],
            // Eigene Seiten (#97, #98, #397): Pflichtseiten W1 bis W8
            'versionHref' => '/versionen',
            'helpHref' => '/hilfe',
            'privacyHref' => '/datenschutz',
            'legalHref' => '/rechtliches',
            'imprintHref' => '/impressum',
            'apiHref' => '/api/docs',
            'developerHref' => '/entwickler',
            'aiHref' => '/ki-hinweise',
            // Lizenz der Daten (W10): Registry gibt keine Daten frei, Begründung unter «Rechtliches»
            'dataLicense' => 'Daten nicht freigegeben',
            'pagesUrl' => $link('pages'),
            'sponsorUrl' => $link('sponsor'),
            'sourceUrl' => $repository.'/tree/'.$ref,
            // Je Umgebung (REGISTRY_ISSUES_URL, Auflage 168); leer = Link entfällt
            'issuesUrl' => $link('issues'),
            'links' => $links,
        ];
    }

    /**
     * Angaben für Kopf und Fuss der Seitenleiste (KONZEPT-BAUSTEINE §2.17a): Name der Schule (nie ein fester Ortsname),
     * kurzer Commit des Images und Bezeichnung der Rolle. Keine weiteren Personendaten.
     *
     * @return array{organization: string, build: string|null, roleLabel: string}
     */
    public function shell(User $user): array
    {
        $build = strtolower(trim((string) config('registry.footer.build')));

        return [
            'organization' => RegistrySettings::school()['name'],
            'build' => preg_match('/^[0-9a-f]{7,40}$/', $build) === 1 ? substr($build, 0, 7) : null,
            'roleLabel' => AccountRights::label($user),
        ];
    }

    /** @return array{name: string, school: string, account: bool, classes: list<array{id: string, name: string, current: bool}>}|null */
    private static function teacher(Request $request): ?array
    {
        $access = $request->attributes->get(TransitionSession::ATTRIBUTE);
        if (! $access instanceof TeacherAccess) {
            return null;
        }
        $user = $request->user();

        return [
            'name' => trim($access->teacher()->given_name.' '.$access->teacher()->family_name),
            'school' => $access->transitionClass()->school->name,
            // Konto über EduKSX-Ident (#510 Paket 6g): andere Abmeldung, «Meine Angaben» und die Wahl der Klasse, wenn es mehrere sind
            'account' => $access->link() === null,
            'classes' => $access->link() === null && $user instanceof User ? array_values(TeacherAccounts::bindings($user)->map(fn (TransitionAssignmentBinding $binding): array => [
                'id' => $binding->transition_class_id, 'name' => $binding->transitionClass->name.' ('.$binding->transitionClass->school->name.')', 'current' => $binding->transition_class_id === $access->classId(),
            ])->all()) : [],
        ];
    }

    /**
     * Anzahl offener Einträge im Menü (#658, #704, #706): je Eintrag nur mit dem Recht der Seite, sonst fehlt die Angabe. Nur
     * Zahlen zur laufenden Einschulung.
     *
     * @return array<string, mixed>
     */
    private static function navCounts(Request $request, User $user): array
    {
        $counts = [];
        if (ParentAccessService::enabled() && AccountRights::has($user, 'parent_reports.write')) {
            $counts['elternmeldungen'] = fn (TransitionRound $round): int => ParentReports::openCount($round, $user);
        }
        if (AccountRights::has($user, 'transition_rounds.read') && AccountRights::has($user, 'placement_decisions.read_sensitive')) {
            $counts['zuteilung-schulpflege'] = fn (TransitionRound $round): int => BoardCases::openCount($round, HouseScope::sight($user, 'placement_decisions.read_sensitive'));
        }
        if (AccountRights::has($user, 'transition_rounds.read') && AccountRights::has($user, 'transition_proposals.decide') && TransitionProposals::visible()) {
            $counts['vorschlaege'] = TransitionProposalController::openCount(...);
        }
        if (AccountRights::has($user, 'transition_rounds.read') && AccountRights::has($user, 'placement_wishes.write')) {
            $counts['zuteilung-wuensche'] = fn (TransitionRound $round): int => PlacementWishController::openCount($round, $user);
        }

        return $counts === [] ? [] : ['navCounts' => function () use ($request, $counts): array {
            $round = $request->hasSession() ? AllocationController::menuRound($request) : null;

            return array_map(fn (callable $count): int => $round !== null ? (int) $count($round) : 0, $counts);
        }];
    }

    /** @return array<string, bool> */
    private function abilities(User $user): array
    {
        $can = AccountRights::map($user);
        // Elternzugang aus (#224, Auflage 730): kein Menüeintrag, obwohl die Rolle das Recht hat
        if (! ParentAccessService::enabled()) {
            $can['parent_access.write'] = false;
            $can['parent_reports.write'] = false;
        }

        // Zugänge abgebender Schulgemeinden über EduKSX-Ident aus (#510)
        if (($can['transition_proposals.decide'] ?? false) === true && ! TransitionProposals::visible()) {
            $can['transition_proposals.decide'] = false;
        }
        if (($can['transition_assignments.grant'] ?? false) === true && ! TransitionHandovers::visible()) {
            $can['transition_assignments.grant'] = false;
        }

        // Halt im Sicherheitsprotokoll (#415): Menüpunkte nach den Zuweisungen des Core, nicht nach der Rolle
        $can += AuditHoldArea::links($user);
        $can['ident_handover.open'] = IdentHandover::allows($user);   // Schule Ident zuordnen (#433)

        // Ruhende Bereiche (#345, #346): kein Menüpunkt; das Gate bleibt (Auskunft)
        return Features::hide($can);
    }

    /**
     * Demo-Modus (#162, #240): Banner auf jeder Seite, Zahl der Mails im Postfach der Spielwiese, der aktuelle
     * Bestätigungscode von «Test Alle Rollen» (statt Authenticator-App) und ob das Formular «Ich habe Interesse» offen ist.
     *
     * @return array{entered: bool, mails: int, code: string|null, interest: bool, tour: array<string, mixed>|null}|null
     */
    private function demo(Request $request): ?array
    {
        if (! DemoMode::enabled()) {
            return null;
        }
        $entered = DemoMode::entered($request);
        $tester = $entered ? TestMode::tester($request) : null;

        return [
            'entered' => $entered,
            'mails' => $entered ? DemoMailbox::count() : 0,
            'code' => $tester !== null ? DemoMode::confirmationCode($tester) : null,
            'interest' => DemoMode::interestRecipient() !== null,
            // Geführter Rundgang (#271): Karte mit dem aktuellen Schritt, sonst null
            'tour' => $entered ? DemoTour::props($request) : null,
        ];
    }

    /**
     * Angaben für das Banner «Testmodus»: Tester:in, aktive Testperson, Testpersonen und Klassen offener Einschulungen
     * (für die Sicht der Klassenlehrperson und der Eltern), Schulhäuser und Schulgemeinden zur Wahl. Nur Namen der Testpersonen,
     * Klassen, Schulhäuser und Gemeinden, keine Kinderdaten: Die Eltern einer Klasse lädt erst die Wahl der Klasse (#804).
     *
     * @return array<string, mixed>|null
     */
    private function testMode(Request $request): ?array
    {
        $tester = TestMode::tester($request);
        if ($tester === null) {
            return null;
        }
        $user = $request->user();
        $persona = $user instanceof User && TestMode::isPersona($user) ? $user : null;

        return [
            'tester' => $tester->name,
            'persona' => $persona !== null ? ['id' => $persona->id, 'name' => $persona->name, 'role' => AccountRights::label($persona), 'scope' => TestMode::scopeLabel($persona)] : null,
            'personas' => array_map(fn (User $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'role' => AccountRights::label($p),
                'active' => $p->isActive(),
                ...TestMode::choice($p),
            ], TestMode::existingPersonas()),
            'classes' => TransitionClass::query()
                ->with(['school', 'round'])
                ->whereHas('round', fn ($q) => $q->accessible())
                ->orderBy('name')->limit(100)->get()
                ->map(fn (TransitionClass $c): array => ['id' => $c->id, 'label' => $c->name.' – '.$c->school->name.' ('.$c->round->name.')'])
                ->values()->all(),
            'houses' => SecondarySchoolHouse::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name'])
                ->map(fn (SecondarySchoolHouse $h): array => ['id' => $h->id, 'label' => $h->name])->values()->all(),
            'municipalities' => SendingMunicipality::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
                ->map(fn (SendingMunicipality $m): array => ['id' => $m->id, 'label' => $m->name])->values()->all(),
            // Sicht der Eltern (#804): nur mit eingeschaltetem Elternzugang
            'parents' => ParentAccessService::enabled(),
            'parent' => TestMode::parentAccessId($request) !== null,
            'transition' => is_string($request->session()->get(TestMode::SESSION_TRANSITION)),
            'demo' => DemoMode::enabled(),
        ];
    }

    /** @return list<array{id: string, name: string, color: string, active: bool}> */
    private static function secondaryHouses(): array
    {
        return array_values(SecondarySchoolHouse::query()->ordered()->get()->map(fn (SecondarySchoolHouse $house): array => [
            'id' => $house->id,
            'name' => $house->name,
            'color' => $house->color ?? SecondarySchoolHouse::COLORS[0],
            'active' => $house->archived_at === null,
        ])->all());
    }
}
