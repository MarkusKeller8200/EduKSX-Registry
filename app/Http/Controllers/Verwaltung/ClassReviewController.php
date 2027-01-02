<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountAdministration;
use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Access\ClassAccesses;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Assistant\MunicipalityReviewService;
use App\Transition\Assistant\ReviewBlockers;
use App\Transition\Assistant\ReviewSnapshot;
use App\Transition\Parents\ParentAddressCheck;
use App\Transition\RoundLock;
use App\Transition\SocialSecurityNumberNotes;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * «Klassenlisten prüfen» (#112, Plan P1 E5, E6, E8; #690): je Schulgemeinde Klassen, Lehrpersonen, Prüfstatus und Hinweise,
 * Bestätigung und Sammelversand der Einladungen. Geprüft werden Klassen ohne Lehrperson, fehlende oder ungültige Adressen
 * (nur lokal, Auflage 245), nicht freigegebene Domains, mögliche Doppelte (gleiche Adresse nach lower(trim(email)))
 * innerhalb dieser Einschulung und Elternadressen. Lesen mit placement_decisions.read; Namen und Adressen der Lehrpersonen,
 * Bestätigung und Sammelversand nur mit invitations.write (ohne dieses Recht nur Anzahl und Klassen).
 */
class ClassReviewController extends Controller
{
    public function index(Request $request, TransitionRound $round, MunicipalityReviewService $reviews, InvitationService $invitations): Response
    {
        $user = $this->user($request);
        $overview = $reviews->overview($round);
        // Schulleitung: nur Klassen mit Kindern, die sie sieht (#439)
        $sight = HouseScope::sight($user, 'placement_decisions.read');
        $classes = $sight->classes(TransitionClass::query())->where('transition_round_id', $round->id)
            ->with(['school', 'teachers'])->orderBy('name')->get();
        $classes->each(fn (TransitionClass $class) => $class->setRelation('round', $round));
        $municipalities = SendingMunicipality::query()->whereIn('id', array_keys($overview))->orderBy('name')->get();
        $byMunicipality = $classes->groupBy(fn (TransitionClass $c): string => $c->school->sending_municipality_id);
        if ($sight->limited()) {
            $municipalities = $municipalities->filter(fn (SendingMunicipality $m): bool => $byMunicipality->has($m->id))->values();
        }
        // Adresse (lower(trim(email))) → Gemeinden: mögliche Doppelte nur innerhalb dieser Einschulung und Organisation
        // (Auflage 245). Je Einschulung ist eine Adresse ohnehin nur einmal erfasst (transition_teachers, eindeutig über
        // email_normalized); doppelt ist sie, wenn dieselbe Lehrperson Klassen in mehreren Gemeinden hat.
        $byAddress = [];
        foreach ($classes as $class) {
            foreach ($class->teachers as $teacher) {
                $key = self::addressKey($teacher->email);
                if ($key !== '') {
                    $byAddress[$key][$class->school->sending_municipality_id] = true;
                }
            }
        }
        $names = $municipalities->pluck('name', 'id');
        $unassigned = $sight->limited() ? $reviews->unassigned($round, sight: $sight) : null;

        $canInvite = AccountRights::granted($user, 'invitations.write');
        // Elternadressen (#327, Auflagen 1223, 1238): Namen der Kinder nur mit read_personal, sonst nur die Zahl
        $parentNames = AccountRights::granted($user, 'transition_students.read_personal');
        $parentIssues = ParentAddressCheck::byMunicipality($round, HouseScope::sight($user, ...($parentNames ? ['placement_decisions.read', 'transition_students.read_personal'] : ['placement_decisions.read'])));
        $closed = $round->isClosed();
        // Zugang je Lehrperson für die Detailansicht «Adresse ändern» (#633), nur mit invitations.write
        $accesses = $canInvite ? ClassAccesses::rows($round, $classes, true) : [];
        $pending = $canInvite && ! $closed && ! $round->isReopened() ? $invitations->pending($round) : null;

        return Inertia::render('verwaltung/runden/pruefliste', [
            'round' => TransitionClassController::roundProps($round) + ['closed' => $closed],
            'rounds' => TransitionClassController::rounds(),
            // Nachträge und gemeldete Abweichungen zur AHV-Nummer (#1081, Auflage 2757): nur Sekretariat
            'number_notes' => SocialSecurityNumbers::enabled() && ! $closed && AccountRights::granted($user, 'transition_students.write_ahv_sensitive', 'transition_students.read_personal')
                ? SocialSecurityNumberNotes::open($round)->map(fn (TransitionStudent $s): array => [
                    'id' => $s->id, 'name' => $s->family_name.' '.$s->given_name, 'class' => $s->transitionClass->name,
                    'kind' => $s->social_security_number_note, 'at' => $s->social_security_number_noted_at?->toIso8601String(),
                ])->values()->all()
                : [],
            'can_review' => $canInvite && ! $closed,
            // Namen und Adressen der Lehrpersonen nur mit invitations.write (Datenschutzprüfung P1), sonst Klassen
            'with_addresses' => $canInvite,
            'municipalities' => $municipalities->map(function (SendingMunicipality $m) use ($unassigned, $overview, $sight, $byMunicipality, $byAddress, $names, $canInvite, $parentIssues, $parentNames, $accesses): array {
                /** @var Collection<int, TransitionClass> $list */
                $list = $byMunicipality->get($m->id, collect());
                $teachers = $list->flatMap(fn (TransitionClass $c) => $c->teachers)->unique('id')->values();
                // Klassen je Lehrperson in dieser Gemeinde (für die Anzeige ohne Adresse)
                $classesOf = fn (iterable $ids): string => $list->filter(fn (TransitionClass $c): bool => $c->teachers->pluck('id')->intersect(collect($ids))->isNotEmpty())
                    ->map(fn (TransitionClass $c): string => $c->name)->unique()->sort()->implode(', ');
                // Domains der Gemeinde (#320)
                $allowed = TeacherEmailDomains::ofMunicipality($m);
                $review = $overview[$m->id];
                $person = ClassAccesses::name(...);
                $blocked = $review['unassigned'] > 0 || ReviewBlockers::message($list) !== null;
                // mit einer Auswahl der Klassen liesse sich der Prüfstand nicht vergleichen
                $changes = ! $sight->limited() && $review['stale'] && $review['reviewed_at'] !== null
                    ? ReviewSnapshot::changes($review['snapshot'], $list, $review['reviewed_at'], $review['imported_at'], $canInvite) : [];
                $changed = array_flip(array_filter(array_column($changes, 'class_id')));

                return [
                    'id' => $m->id,
                    'name' => $m->name,
                    // Prüfstatus (#690): Eine gültige Bestätigung von früher bleibt gültig
                    'status' => match (true) {
                        $review['valid'] => 'checked',
                        $blocked => 'error',
                        $review['stale'] => 'changed',
                        default => 'open',
                    },
                    'seen' => ReviewSnapshot::token($list),
                    'changes' => array_column($changes, 'text'),
                    // Bestätigung von vor #690: ohne Prüfstand sind die Änderungen nicht vollständig bekannt
                    'changes_complete' => $review['snapshot'] !== null,
                    'classes' => $list->map(fn (TransitionClass $c): array => [
                        'id' => $c->id,
                        'name' => $c->name,
                        'school' => $c->school->name,
                        'municipality_id' => $m->id,
                        'deadline_extended_until' => $c->deadline_extended_until?->toDateString(),
                        'changed' => isset($changed[$c->id]),
                        'teachers_count' => $c->teachers->count(),
                        // ohne die Notiz der Primar, sie ist für die Prüfung nicht nötig (Auflage 1892)
                        'teachers' => array_map(fn (array $t): array => ['note' => null] + $t, $accesses[$c->id] ?? []),
                    ])->values()->all(),
                    'domains' => $canInvite ? self::openDomains($teachers, $allowed, $m->archived_at === null) : [],
                    'allowed_domains' => $canInvite ? $allowed : [],
                    'classes_count' => $list->count(),
                    'teachers_count' => $teachers->count(),
                    // Kinder ohne Klasse (#159 Teil B): «geprüft» erst ohne solche Kinder (Entscheid 5)
                    'unassigned_count' => $unassigned === null ? $review['unassigned'] : ($unassigned[$m->id] ?? 0),
                    // Elternadressen (#327): nie Adressen, ohne read_personal nur die Zahl
                    'parent_address_count' => count($parentIssues[$m->id] ?? []),
                    'parent_address_issues' => $parentNames ? ($parentIssues[$m->id] ?? []) : [],
                    'review' => [
                        'reviewed_at' => $review['reviewed_at']?->toIso8601String(),
                        'reviewer' => $review['reviewer'],
                        'stale' => $review['stale'],
                        'valid' => $review['valid'],
                    ],
                    'classes_without_teacher' => $list->filter(fn (TransitionClass $c): bool => $c->teachers->isEmpty())
                        ->map(fn (TransitionClass $c): array => ['id' => $c->id, 'name' => $c->name, 'school' => $c->school->name])->values()->all(),
                    'address_issues' => $teachers->map(function (TransitionTeacher $t) use ($allowed, $canInvite, $classesOf, $person): ?array {
                        $issue = ReviewBlockers::address($t)
                            ?? ($allowed !== [] && ! self::domainAllowed($t->email, $allowed) ? 'Domain nicht freigegeben' : null);
                        if ($issue === null) {
                            return null;
                        }

                        return $canInvite
                            ? ['id' => $t->id, 'name' => $person($t), 'email' => $t->email, 'classes' => $classesOf([$t->id]), 'issue' => $issue]
                            : ['id' => $t->id, 'name' => null, 'email' => null, 'classes' => $classesOf([$t->id]), 'issue' => $issue];
                    })->filter()->values()->all(),
                    'duplicates' => [
                        ...$teachers->groupBy(fn (TransitionTeacher $t): string => self::addressKey($t->email))
                            ->filter(fn (Collection $group, int|string $key): bool => $key !== '' && count($byAddress[$key]) > 1)
                            ->map(function (Collection $group, int|string $key) use ($byAddress, $m, $names, $canInvite, $classesOf, $person): array {
                                /** @var Collection<int, TransitionTeacher> $group */
                                $others = collect(array_keys($byAddress[$key]))->reject(fn (string $id): bool => $id === $m->id)
                                    ->map(fn (string $id): string => (string) $names->get($id, '–'))->sort()->implode(', ');
                                $classes = $classesOf($group->pluck('id'));

                                return [
                                    'key' => 'teacher-'.hash('sha256', (string) $key),
                                    'subject' => $canInvite
                                        ? $group->map($person)->unique()->sort()->implode(', ').' ('.trim((string) $group->first()?->email).')'
                                        : (str_contains($classes, ',') ? 'Lehrperson der Klassen ' : 'Lehrperson der Klasse ').$classes,
                                    'hint' => 'Gleiche Adresse auch in: '.$others,
                                ];
                            })->values()->all(),
                    ],
                ];
            })->values()->all(),
            // Sammelversand (#112): Vorschau nur Lehrpersonen, keine Kinder (Auflage 244)
            'bulk' => $pending === null ? null : [
                'count' => count($pending['send']),
                'skipped' => $pending['skipped'],
                'recipients' => array_map(fn (array $p): array => [
                    'key' => $p['class']->id.'|'.$p['teacher']->id,
                    'name' => trim($p['teacher']->given_name.' '.$p['teacher']->family_name),
                    'email' => $p['teacher']->email,
                    'class' => $p['class']->name,
                    'school' => $p['class']->school->name,
                    'municipality' => (string) $names->get($p['class']->school->sending_municipality_id, '–'),
                ], $pending['send']),
                // ausgeschlossene Klassen mit Grund (#690), ohne Adressen
                'excluded' => array_map(fn (array $p): array => [
                    'key' => $p['class']->id.'|'.($p['teacher']->id ?? ''),
                    'name' => $p['teacher'] === null ? null : ClassAccesses::name($p['teacher']),
                    'class' => $p['class']->name,
                    'school' => $p['class']->school->name,
                    'municipality' => (string) $names->get($p['class']->school->sending_municipality_id, '–'),
                    'reason' => $p['reason'],
                ], $pending['excluded']),
            ],
        ]);
    }

    public function store(Request $request, TransitionRound $round, SendingMunicipality $municipality, MunicipalityReviewService $reviews): RedirectResponse
    {
        $data = $request->validate(['confirm' => ['accepted'], 'seen' => ['sometimes', 'string', 'size:64']], ['confirm.accepted' => 'Bitte bestätigen, dass Klassen und Lehrpersonen geprüft sind.']);
        $reviews->confirm($round, $municipality, $this->user($request), $data['seen'] ?? null);

        return back()->with('status', 'Klassen und Klassenlehrpersonen von '.$municipality->name.' als geprüft bestätigt.');
    }

    public function destroy(TransitionRound $round, SendingMunicipality $municipality, MunicipalityReviewService $reviews): RedirectResponse
    {
        $withdrawn = $reviews->withdraw($round, $municipality);

        return back()->with('status', $withdrawn
            ? 'Bestätigung für '.$municipality->name.' zurückgenommen.'
            : 'Für '.$municipality->name.' bestand keine Bestätigung.');
    }

    /**
     * Domain für die Lehrpersonen einer Schulgemeinde freigeben (#690, Auflage 1891): nur eine Domain, die hier gerade als nicht
     * freigegeben gemeldet ist, nie Freemail. Rechte und zweiter Faktor wie auf der Seite der Schulgemeinde (#320, Auflage 423).
     */
    public function releaseDomain(Request $request, TransitionRound $round, SendingMunicipality $municipality): RedirectResponse
    {
        RoundLock::assertWritable($round, 'domain');
        $domain = (string) $request->validate(['domain' => ['required', 'string', 'max:253']])['domain'];
        $user = $this->user($request);
        DB::transaction(function () use ($round, $municipality, $domain, $user): void {
            /** @var SendingMunicipality $locked */
            $locked = SendingMunicipality::query()->lockForUpdate()->findOrFail($municipality->id);
            $teachers = TransitionClass::query()->where('transition_round_id', $round->id)
                ->whereHas('school', fn ($q) => $q->where('sending_municipality_id', $locked->id))->with('teachers')->get()
                ->flatMap(fn (TransitionClass $c) => $c->teachers)->unique('id')->values();
            $open = collect(self::openDomains($teachers, TeacherEmailDomains::ofMunicipality($locked), $locked->archived_at === null))->firstWhere('domain', $domain);
            if ($open === null || $open['blocked'] !== null) {
                throw ValidationException::withMessages(['domain' => 'Diese Domain lässt sich hier nicht freigeben. Bitte die Seite neu laden.']);
            }
            // ohne eigene Angaben gilt die Vorgabe: Sie bleibt mit der ersten eigenen Domain erhalten
            $base = TeacherEmailDomains::own($locked) === [] ? TeacherEmailDomains::configured() : TeacherEmailDomains::split($locked->teacher_email_domains);
            $domains = implode(',', array_unique([...$base, $domain]));
            if (strlen($domains) > 1000) {
                throw ValidationException::withMessages(['domain' => 'Für diese Schulgemeinde sind zu viele Domains erfasst. Bitte zuerst auf der Seite der Schulgemeinde aufräumen.']);
            }
            $locked->forceFill(['teacher_email_domains' => $domains])->save();
            SecurityLog::record('municipality.teacher_domains_changed', $locked->organization_id, ['municipality_id' => $locked->id],
                actor: new Actor('user', $user->id));
        });

        return back()->with('status', 'Domain '.$domain.' für Lehrpersonen von '.$municipality->name.' freigegeben.');
    }

    /** Sammelversand an alle geprüften Klassen ohne aktiven Link (#112); `expected` aus der Vorschau (Auflage 244). */
    public function invite(Request $request, TransitionRound $round, InvitationService $invitations): RedirectResponse
    {
        RoundLock::assertWritable($round, 'bulk');
        $data = $request->validate(['expected' => ['required', 'integer', 'min:1', 'max:10000']]);
        try {
            $sent = $invitations->issueMissing($round, (int) $data['expected']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['bulk' => $e->getMessage()]);
        }

        // ohne Adressen in der Meldung (Auflage 243)
        return back()->with('status', ($sent === 1 ? '1 Einladung' : $sent.' Einladungen').' versendet. Bestehende Links bleiben gültig.');
    }

    /** Vergleichsschlüssel einer Adresse für mögliche Doppelte (Review P1). */
    private static function addressKey(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Nicht freigegebene Domains, je Domain einmal mit der Zahl der Lehrpersonen (#690). Ohne freigegebene Domain gibt es
     * nichts zu vergleichen, wie beim Hinweis je Adresse.
     *
     * @param  Collection<int, TransitionTeacher>  $teachers
     * @param  list<string>  $allowed
     * @return list<array{domain: string, teachers: int, blocked: string|null}>
     */
    private static function openDomains(Collection $teachers, array $allowed, bool $active): array
    {
        if ($allowed === []) {
            return [];
        }

        return array_values($teachers
            ->filter(fn (TransitionTeacher $t): bool => ReviewBlockers::address($t) === null && ! self::domainAllowed($t->email, $allowed))
            ->countBy(fn (TransitionTeacher $t): string => TeacherEmailDomains::domain($t->email))
            ->map(fn (int $count, int|string $domain): array => [
                'domain' => (string) $domain,
                'teachers' => $count,
                // gleiche Regel wie auf der Seite der Schulgemeinde: keine Freemail-Domain, gültige Schreibweise
                'blocked' => match (true) {
                    in_array((string) $domain, AccountAdministration::FREEMAIL_DOMAINS, true),
                    preg_match(TeacherEmailDomains::LIST_PATTERN, (string) $domain) !== 1 => 'Diese Domain lässt sich nicht freigeben. Bitte eine dienstliche Adresse erfassen.',
                    ! $active => 'Die Schulgemeinde ist archiviert.',
                    default => null,
                },
            ])->all());
    }

    /** @param  list<string>  $allowed */
    private static function domainAllowed(string $email, array $allowed): bool
    {
        $domain = TeacherEmailDomains::domain($email);
        foreach ($allowed as $a) {
            if ($domain === $a || str_ends_with($domain, '.'.$a)) {
                return true;
            }
        }

        return false;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
