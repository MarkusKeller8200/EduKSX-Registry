<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Assistant\MunicipalityReviewService;
use App\Transition\Parents\ParentAddressCheck;
use App\Transition\RoundLock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Klassen und Klassenlehrpersonen je Gemeinde prüfen und quittieren, Einladungen gesammelt versenden (#112, Plan P1
 * E5, E6, E8). Prüfliste ohne Kinder: Klassen ohne Lehrperson, fehlende oder ungültige Adressen (nur lokal geprüft,
 * Auflage 245), mögliche Doppelte (gleiche Adresse nach lower(trim(email))) innerhalb dieser Einschulung. Lesen mit
 * placement_decisions.read; Namen und Adressen der Lehrpersonen, Quittung und Sammelversand nur mit invitations.write
 * (ohne dieses Recht nur Anzahl und Klassen).
 */
class ClassReviewController extends Controller
{
    public function index(Request $request, TransitionRound $round, MunicipalityReviewService $reviews, InvitationService $invitations): Response
    {
        $user = $this->user($request);
        $overview = $reviews->overview($round);
        $classes = TransitionClass::query()->where('transition_round_id', $round->id)
            ->with(['school', 'teachers'])->orderBy('name')->get();
        $municipalities = SendingMunicipality::query()->whereIn('id', array_keys($overview))->orderBy('name')->get();
        $byMunicipality = $classes->groupBy(fn (TransitionClass $c): string => $c->school->sending_municipality_id);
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

        $canInvite = AccountRights::granted($user, 'invitations.write');
        // Elternadressen (#327, Auflagen 1223, 1238): Namen der Kinder nur mit read_personal, sonst nur die Zahl
        $parentNames = AccountRights::granted($user, 'transition_students.read_personal');
        $parentIssues = ParentAddressCheck::byMunicipality($round);
        $closed = $round->isClosed();
        $pending = $canInvite && ! $closed && ! $round->isReopened() ? $invitations->pending($round) : null;

        return Inertia::render('verwaltung/runden/pruefliste', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value, 'closed' => $closed],
            'can_review' => $canInvite && ! $closed,
            // Namen und Adressen der Lehrpersonen nur mit invitations.write (Datenschutzprüfung P1), sonst Klassen
            'with_addresses' => $canInvite,
            'with_parent_names' => $parentNames,
            'municipalities' => $municipalities->map(function (SendingMunicipality $m) use ($overview, $byMunicipality, $byAddress, $names, $canInvite, $parentIssues, $parentNames): array {
                /** @var Collection<int, TransitionClass> $list */
                $list = $byMunicipality->get($m->id, collect());
                $teachers = $list->flatMap(fn (TransitionClass $c) => $c->teachers)->unique('id')->values();
                // Klassen je Lehrperson in dieser Gemeinde (für die Anzeige ohne Adresse)
                $classesOf = fn (iterable $ids): string => $list->filter(fn (TransitionClass $c): bool => $c->teachers->pluck('id')->intersect(collect($ids))->isNotEmpty())
                    ->map(fn (TransitionClass $c): string => $c->name)->unique()->sort()->implode(', ');
                // Domains der Gemeinde (#320)
                $allowed = TeacherEmailDomains::ofMunicipality($m);
                $classNames = $list->countBy(fn (TransitionClass $c): string => mb_strtolower($c->name));
                $review = $overview[$m->id];
                $person = fn (TransitionTeacher $t): string => trim($t->given_name.' '.$t->family_name);

                return [
                    'id' => $m->id,
                    'name' => $m->name,
                    'classes_count' => $list->count(),
                    'teachers_count' => $teachers->count(),
                    // Kinder ohne Klasse (#159 Teil B): «geprüft» erst ohne solche Kinder (Entscheid 5)
                    'unassigned_count' => $review['unassigned'],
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
                        $issue = match (true) {
                            trim($t->email) === '' => 'Adresse fehlt',
                            ! InvitationService::syntacticallyValid($t->email) => 'Adresse ungültig',
                            $allowed !== [] && ! self::domainAllowed($t->email, $allowed) => 'Domain nicht freigegeben',
                            default => null,
                        };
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
                        ...$classNames->filter(fn (int $n): bool => $n > 1)->map(fn (int $n, int|string $name): array => [
                            'key' => 'class-'.$name,
                            'subject' => 'Klasse '.$name,
                            'hint' => 'Klassenbezeichnung kommt '.$n.'-mal vor (verschiedene Schulhäuser).',
                        ])->values()->all(),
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
                ], $pending['send']),
            ],
        ]);
    }

    public function store(Request $request, TransitionRound $round, SendingMunicipality $municipality, MunicipalityReviewService $reviews): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bitte bestätigen, dass Klassen und Lehrpersonen geprüft sind.']);
        $reviews->confirm($round, $municipality, $this->user($request));

        return back()->with('status', 'Klassen und Klassenlehrpersonen von '.$municipality->name.' als geprüft bestätigt.');
    }

    public function destroy(TransitionRound $round, SendingMunicipality $municipality, MunicipalityReviewService $reviews): RedirectResponse
    {
        $withdrawn = $reviews->withdraw($round, $municipality);

        return back()->with('status', $withdrawn
            ? 'Bestätigung für '.$municipality->name.' zurückgenommen.'
            : 'Für '.$municipality->name.' bestand keine Bestätigung.');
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
