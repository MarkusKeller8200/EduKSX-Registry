<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\PlacementDecision;
use App\Models\SecondarySchoolHouse;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkTeacher;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Features;
use App\Support\Quantity;
use App\Transition\Form\FormReviewQueue;
use App\Transition\Process\ParentDecisionMail;
use App\Transition\Process\PrimarySchoolHeads;
use App\Transition\Process\SecondTalkInvitation;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\Process\SecondTalkRequests;
use App\Transition\Process\SecondTalkState;
use App\Transition\Process\SecondTalkTeachers;
use App\Transition\ReadLog;
use App\Transition\SchoolModel;
use App\Transition\StudentView;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ZE2-Gespräche planen (#114, Schritt 9): Liste je Einschulung, Zuteilen von Sek-Lehrperson (Auswahl aus der Liste der
 * Schulleitung, #216), Termin und Ort (optional: den Termin legt sonst die Klassenlehrperson fest, #215), Mitteilung
 * ohne Link. Fälle verlangen second_talks.write und placement_decisions.read_sensitive, weil die Liste die
 * Elternerklärung verrät (Auflagen 196, 261); jede Liste mit Leseprotokoll. Abgeschlossene Einschulung: nur lesen.
 * Seite «Zweitgespräche & ZE2» (#702) mit den Registern Anfragen, Gesprächsplanung, Mitteilungen, Formularprüfung und
 * Lehrpersonen; der Server liefert nur, was die Rechte des Kontos erlauben (Auflage 1910).
 */
class SecondTalkController extends Controller
{
    /** Adresse der Seite mit gewähltem Register */
    public static function url(TransitionRound $round, string $tab): string
    {
        return route('verwaltung.runden.second_talks', ['round' => $round->id, 'reiter' => $tab], false);
    }

    public function index(Request $request, TransitionRound $round): Response
    {
        /** @var User $user */
        $user = $request->user();
        // Fälle verraten die Uneinigkeit der Eltern; die Liste der Lehrpersonen hat ein eigenes Recht (Auflage 1910)
        $cases = AccountRights::granted($user, 'second_talks.write', 'placement_decisions.read_sensitive');
        $manage = AccountRights::granted($user, 'second_talk_teachers.write');
        abort_unless($cases || $manage, 403);

        return Inertia::render('verwaltung/runden/ze2', [
            'round' => [
                'id' => $round->id,
                'name' => $round->name,
                'status' => $round->status->value,
                // Frist ZE2 verrät für sich keinen Fall; die übrigen Termine der Gespräche ohne Einigung nur mit Fällen (#213)
                'second_submission_due_on' => $round->second_submission_due_on?->toDateString(),
                'second_talk_report_due_on' => $cases ? $round->second_talk_report_due_on?->toDateString() : null,
                'second_talks_from_on' => $cases ? $round->second_talks_from_on?->toDateString() : null,
            ],
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->get()
                ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            'allowed_domains' => SecondTalkPlanning::allowedDomains(),
            'listed_teachers' => $manage ? SecondTalkTeacherController::rows($round) : null,
            'houses' => $manage ? SecondarySchoolHouse::query()->active()->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (SecondarySchoolHouse $h): array => ['id' => $h->id, 'name' => $h->name])->values()->all() : [],
            'divisions' => SchoolModel::fromRound($round)->divisionValues(),
            // Hinweis auf fehlende Stammdaten: Verweis nur für Konten, die sie auch erfassen dürfen
            'can_houses' => Features::classAssignment() && AccountRights::granted($user, 'class_assignments.write', 'placement_decisions.read_sensitive'),
            'can_schools' => AccountRights::granted($user, 'organizations.write'),
        ] + ($cases ? $this->cases($request, $user, $round) : [
            'students' => null, 'requests' => null, 'pending' => 0, 'teachers' => [], 'parent_mail' => false, 'reviews' => null, 'selection' => null,
        ]));
    }

    /** @return array<string, mixed> Fälle mit Planung, Anfragen und Prüfliste; mit Leseprotokoll */
    private function cases(Request $request, User $user, TransitionRound $round): array
    {
        $sight = HouseScope::sight($user, 'second_talks.write', 'placement_decisions.read_sensitive');
        // Schulleitung: Gespräche je Lehrperson nur aus dem eigenen Schulhaus gezählt (#439)
        $partial = $sight->limited();
        $students = SecondTalkPlanning::students($round, $sight);
        // Zuständigkeit der Anfragen, vorgeladen
        $context = SecondTalkRequests::context($round);
        $requests = SecondTalkRequests::forUser($user, $round);
        $parentMail = ParentDecisionMail::enabled();
        if ($parentMail) {
            $students->load('guardians');
        }
        $review = AccountRights::granted($user, 'placement_decisions.read') ? FormReviewQueue::secondTalks($user, $round) : null;
        ReadLog::placementDecisions('list', $students->pluck('id')->merge($requests->pluck('transition_student_id'))
            ->merge($review?->students()->pluck('id') ?? [])->unique()->values()->all(), $round->id);
        // Auswahl (#216): gemeldete Lehrpersonen der Einschulung mit Anzahl zugeteilter Gespräche (nur hier, Auflage
        // 683); dazu bereits verwendete, die nicht auf der Liste stehen (von Hand erfasst)
        $plans = $students->map(fn (TransitionStudent $s): ?SecondTalkPlan => $s->secondTalkPlan)->filter();
        $counts = $plans->countBy(fn (SecondTalkPlan $p): string => mb_strtolower($p->secondary_teacher_email))->all();
        $listed = SecondTalkTeachers::of($round)->map(fn (SecondTalkTeacher $t): array => [
            'name' => $t->name,
            'email' => $t->email,
            // Telefon und Erreichbarkeit (#222)
            'phone' => $t->phone,
            'availability' => $t->availability,
            // Schulhaus, Abteilungen und 1. Klasse (#702, Auflage 1912)
            'house' => $t->house?->name,
            'divisions' => $t->divisionValues(),
            'takes_first_class' => $t->takes_first_class,
            'listed' => true,
            'talks' => $counts[mb_strtolower($t->email)] ?? 0,
            'talks_partial' => $partial,
        ]);
        $known = $listed->pluck('email')->map(fn (string $e): string => mb_strtolower($e))->all();
        $used = $plans->map(fn (SecondTalkPlan $p): array => [
            'name' => $p->secondary_teacher_name,
            'email' => $p->secondary_teacher_email,
            'phone' => null,
            'availability' => null,
            'house' => null,
            'divisions' => [],
            'takes_first_class' => false,
            'listed' => false,
            'talks' => $counts[mb_strtolower($p->secondary_teacher_email)] ?? 0,
            'talks_partial' => $partial,
        ])->reject(fn (array $t): bool => in_array(mb_strtolower($t['email']), $known, true))
            ->unique(fn (array $t): string => mb_strtolower($t['name'].'|'.$t['email']))->sortBy('name');
        $heads = PrimarySchoolHeads::ofRound($round);
        $requested = $requests->pluck('transition_student_id')->flip();

        return [
            'students' => $students->map(fn (TransitionStudent $student): array => $this->row($student, $parentMail, StudentView::contactsHidden($user, $student)) + [
                // Schulleitung des Primarschulhauses (#703): Name und ob eine Mitteilung möglich ist (Auflage 1913)
                'primary_heads' => $heads[(string) $student->transitionClass?->sending_school_id] ?? [],
                'state' => SecondTalkState::of($student, $requested->has($student->id))->value,
            ])->values()->all(),
            'requests' => SecondTalkRequestController::rows($requests, $context, $heads),
            'pending' => SecondTalkPlanning::pendingCount($students),
            'teachers' => $listed->concat($used)->values()->all(),
            // Einladung der Eltern per E-Mail (#230): nur mit eingeschalteter Elternmail (Auflage 725)
            'parent_mail' => $parentMail,
            'reviews' => $review?->rows(),
            'selection' => $review?->selection(['liste' => $review->key()] + $request->query()),
        ];
    }

    public function update(Request $request, TransitionStudent $student, SecondTalkPlanning $planning): RedirectResponse
    {
        $request->merge([
            'secondary_teacher_name' => trim((string) $request->input('secondary_teacher_name')),
            'secondary_teacher_email' => trim((string) $request->input('secondary_teacher_email')),
            'place' => trim((string) $request->input('place')),
        ]);
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'secondary_teacher_name' => ['required', 'string', 'max:200'],
            'secondary_teacher_email' => [
                'required', 'string', 'email', 'max:254',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! SecondTalkPlanning::allowsSecondaryEmail((string) $value)) {
                        $allowed = SecondTalkPlanning::allowedDomains();
                        $fail($allowed === []
                            ? 'Für Lehrpersonen ist noch keine Domain freigegeben. Bitte die Administration informieren.'
                            : 'Nur Adressen der Schule. Erlaubt: '.implode(', ', $allowed).'.');
                    }
                },
            ],
            'date' => ['nullable', 'required_with:time', 'date_format:Y-m-d'],
            'time' => ['nullable', 'required_with:date', 'date_format:H:i'],
            'place' => ['nullable', 'string', 'max:200'],
        ], [
            'secondary_teacher_name.required' => 'Bitte den Namen der Lehrperson eintragen.',
            'secondary_teacher_email.required' => 'Bitte die E-Mail-Adresse der Lehrperson eintragen.',
            'date.required_with' => 'Bitte auch das Datum eintragen.',
            'time.required_with' => 'Bitte auch die Zeit eintragen.',
        ]);
        $date = (string) ($data['date'] ?? '');
        $place = (string) ($data['place'] ?? '');
        $planning->save($student, [
            'secondary_teacher_name' => (string) $data['secondary_teacher_name'],
            'secondary_teacher_email' => (string) $data['secondary_teacher_email'],
            'scheduled_at' => $date !== '' ? Carbon::createFromFormat('!Y-m-d H:i', $date.' '.(string) $data['time']) : null,
            'place' => $place !== '' ? $place : null,
        ], (int) $data['lock_version']);

        return back()->with('status', 'Planung gespeichert.');
    }

    public function notify(TransitionStudent $student, SecondTalkPlanning $planning): RedirectResponse
    {
        $result = $planning->notify($student);
        $message = 'Mitteilung an '.Quantity::of($result['recipients'], 'Lehrperson', 'Lehrpersonen').self::headsText($result['heads']).' versendet.';
        if ($result['skipped'] > 0) {
            $message .= ' '.Quantity::of($result['skipped'], 'Adresse', 'Adressen').' ausserhalb der erlaubten Domains nicht angeschrieben.';
        }

        return back()->with('status', $message);
    }

    public function notifyAll(Request $request, TransitionRound $round, SecondTalkPlanning $planning): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        // nur Gespräche von Kindern, die das Konto sieht (Auflage 1557)
        $result = $planning->notifyPending($round, HouseScope::sight($user, 'second_talks.write', 'placement_decisions.read_sensitive'));
        if ($result['plans'] === 0) {
            return back()->with('status', 'Keine Mitteilung versendet: Es gibt keine Planung ohne Mitteilung.');
        }
        $message = ($result['plans'] === 1 ? 'Mitteilung' : 'Mitteilungen').' für '.Quantity::of($result['plans'], 'Gespräch', 'Gespräche').' an '.Quantity::of($result['recipients'], 'Lehrperson', 'Lehrpersonen').self::headsText($result['heads']).' versendet.';
        if ($result['skipped'] > 0) {
            $message .= ' '.Quantity::of($result['skipped'], 'Adresse', 'Adressen').' ausserhalb der erlaubten Domains nicht angeschrieben.';
        }
        if ($result['failed'] > 0) {
            $message .= ' '.Quantity::of($result['failed'], 'Gespräch', 'Gespräche').' ohne erlaubte Adresse nicht mitgeteilt.';
        }

        return back()->with('status', $message);
    }

    private static function headsText(int $heads): string
    {
        return $heads > 0 ? ' und '.Quantity::of($heads, 'Schulleitung', 'Schulleitungen').' Primar' : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function row(TransitionStudent $student, bool $parentMail, bool $hidden): array
    {
        // die Liste enthält nur Kinder, die das Konto sieht (Auflage 718)
        $canInvite = $student->not_entering_at === null;
        $plan = $student->secondTalkPlan;
        /** @var PlacementDecision|null $first */
        $first = $student->placementDecisions->firstWhere('stage', 1);
        $class = $student->transitionClass;

        return [
            'id' => $student->id,
            'name' => $student->family_name.', '.$student->given_name,
            // Entwurf: Formular noch nicht abgeschlossen (Auflage 261)
            'draft' => $student->form?->submitted_at === null,
            'class' => $student->className(),
            'school' => $student->schoolName(),
            'class_teachers' => ($class->teachers ?? collect())->map(fn (TransitionTeacher $t): string => trim($t->given_name.' '.$t->family_name))->values()->all(),
            // ZE1 inzwischen «einverstanden»: Planung entfällt, nicht senden (Auflage 262)
            'cancelled' => ! SecondTalkPlanning::applies($student),
            // Antrag und Abteilungswunsch der Eltern (#214, Auflage 674): Seite nur mit read_sensitive, Leseprotokoll
            'division' => $first?->division,
            'parent_division' => SecondTalkPlanning::applies($student) ? $first?->parent_division : null,
            // Einladung der Eltern (#230): nur für Kinder des eigenen Schulhauses (Schulleitung, wie Auflage 718)
            'can_invite' => $canInvite,
            // Auswahl der Empfänger:innen der Elternmail (Auflage 729): nur mit eingeschalteter Elternmail
            // Einladungsbrief mit Adresse: bei Schutz erstellt ihn die Administration (#1012)
            'contacts_hidden' => $hidden,
            'guardians' => $parentMail && $canInvite
                ? SecondTalkInvitation::recipients($student)->map(fn (TransitionGuardian $g): array => [
                    'id' => $g->id,
                    'name' => trim(($g->first_name ?? '').' '.$g->last_name),
                    // auch gekürzt nicht bei geschützten Kontaktangaben (#1012, Auflage 2523)
                    'email' => $hidden ? null : ParentDecisionMail::maskedAddress((string) $g->email),
                ])->values()->all()
                : [],
            'plan' => $plan === null ? null : [
                'lock_version' => $plan->lock_version,
                'secondary_teacher_name' => $plan->secondary_teacher_name,
                // nur für den Dialog, nicht in der Tabelle
                'secondary_teacher_email' => $plan->secondary_teacher_email,
                'date' => $plan->scheduled_at?->format('Y-m-d'),
                'time' => $plan->scheduled_at?->format('H:i'),
                'scheduled_at' => $plan->scheduled_at?->toIso8601String(),
                'place' => $plan->place,
                // Termin von der Klassenlehrperson eingetragen (#215)
                'scheduled_by_teacher' => $plan->scheduled_by_teacher,
                'notified_at' => $plan->notified_at?->toIso8601String(),
                'changed_since_notice' => $plan->changedSinceNotice(),
            ],
        ];
    }
}
