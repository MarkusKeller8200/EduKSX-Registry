<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Access\InvitationService;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Assistant\MunicipalityReviewService;
use App\Transition\RoundLock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Klassen und Klassenlehrpersonen je Gemeinde prüfen und quittieren, Einladungen gesammelt versenden (#112, Plan P1
 * E5, E6, E8). Prüfliste ohne Kinder: Klassen ohne Lehrperson, fehlende oder ungültige Adressen (nur lokal geprüft,
 * Auflage 245), mögliche Doppelte innerhalb dieser Einschulung. Lesen mit placement_decisions.read, Quittung und
 * Sammelversand mit invitations.write.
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
        // Lehrperson → Gemeinden (Doppelte über Gemeinden hinweg, nur in dieser Einschulung)
        $teacherMunicipalities = [];
        foreach ($classes as $class) {
            foreach ($class->teachers as $teacher) {
                $teacherMunicipalities[$teacher->id][$class->school->sending_municipality_id] = true;
            }
        }
        $names = $municipalities->pluck('name', 'id');
        $configured = array_map(fn (mixed $d): string => strtolower(trim((string) $d)), (array) config('registry.teacher_email.allowed_domains', []));

        $canInvite = Gate::forUser($user)->allows('invitations.write');
        $closed = $round->isClosed();
        $pending = $canInvite && ! $closed ? $invitations->pending($round) : null;

        return Inertia::render('verwaltung/runden/pruefliste', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value, 'closed' => $closed],
            'can_review' => $canInvite && ! $closed,
            'municipalities' => $municipalities->map(function (SendingMunicipality $m) use ($overview, $byMunicipality, $teacherMunicipalities, $names, $configured): array {
                /** @var Collection<int, TransitionClass> $list */
                $list = $byMunicipality->get($m->id, collect());
                $teachers = $list->flatMap(fn (TransitionClass $c) => $c->teachers)->unique('id')->values();
                $allowed = array_values(array_filter([...$configured, $m->contact_email ? TeacherEmailDomains::domain((string) $m->contact_email) : '']));
                $classNames = $list->countBy(fn (TransitionClass $c): string => mb_strtolower($c->name));
                $review = $overview[$m->id];

                return [
                    'id' => $m->id,
                    'name' => $m->name,
                    'classes_count' => $list->count(),
                    'teachers_count' => $teachers->count(),
                    'review' => [
                        'reviewed_at' => $review['reviewed_at']?->toIso8601String(),
                        'reviewer' => $review['reviewer'],
                        'stale' => $review['stale'],
                        'valid' => $review['valid'],
                    ],
                    'classes_without_teacher' => $list->filter(fn (TransitionClass $c): bool => $c->teachers->isEmpty())
                        ->map(fn (TransitionClass $c): array => ['id' => $c->id, 'name' => $c->name, 'school' => $c->school->name])->values()->all(),
                    'address_issues' => $teachers->map(function (TransitionTeacher $t) use ($allowed): ?array {
                        $issue = match (true) {
                            trim($t->email) === '' => 'Adresse fehlt',
                            ! InvitationService::syntacticallyValid($t->email) => 'Adresse ungültig',
                            $allowed !== [] && ! self::domainAllowed($t->email, $allowed) => 'Domain nicht freigegeben',
                            default => null,
                        };

                        return $issue === null ? null : ['id' => $t->id, 'name' => trim($t->given_name.' '.$t->family_name), 'email' => $t->email, 'issue' => $issue];
                    })->filter()->values()->all(),
                    'duplicates' => [
                        ...$teachers->filter(fn (TransitionTeacher $t): bool => count($teacherMunicipalities[$t->id] ?? []) > 1)
                            ->map(fn (TransitionTeacher $t): array => [
                                'key' => 'teacher-'.$t->id,
                                'subject' => trim($t->given_name.' '.$t->family_name).' ('.$t->email.')',
                                'hint' => 'Gleiche Adresse auch in: '.collect(array_keys($teacherMunicipalities[$t->id]))
                                    ->reject(fn (string $id): bool => $id === $m->id)->map(fn (string $id): string => (string) $names->get($id, '–'))->sort()->implode(', '),
                            ])->values()->all(),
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
        return back()->with('status', $sent.' Einladung(en) versendet. Bestehende Links bleiben gültig.');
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
