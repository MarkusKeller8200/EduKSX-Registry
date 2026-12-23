<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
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
use App\Transition\ParentConsent;
use App\Transition\Process\ParentDecisionMail;
use App\Transition\Process\SecondTalkInvitation;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\Process\SecondTalkRequests;
use App\Transition\Process\SecondTalkTeachers;
use App\Transition\ReadLog;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ZE2-Gespräche planen (#114, Schritt 9): Liste je Einschulung, Zuteilen von Sek-Lehrperson (Auswahl aus der Liste der
 * Schulleitung, #216), Termin und Ort (optional: den Termin legt sonst die Klassenlehrperson fest, #215), Mitteilung
 * ohne Link. Routen verlangen second_talks.write und placement_decisions.read_sensitive, weil die Liste die
 * Elternerklärung verrät (Auflagen 196, 261); jede Liste mit Leseprotokoll. Abgeschlossene Einschulung: nur lesen.
 */
class SecondTalkController extends Controller
{
    public function index(Request $request, TransitionRound $round): Response
    {
        /** @var User $user */
        $user = $request->user();
        $students = SecondTalkPlanning::students($round);
        // Einladung der Eltern (#230): Schulhausregel wie bei den Anfragen, vorgeladen
        $context = SecondTalkRequests::context($round);
        $parentMail = ParentDecisionMail::enabled();
        if ($parentMail) {
            $students->load('guardians');
        }
        ReadLog::placementDecisions('list', $students->pluck('id')->values()->all(), $round->id);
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
            'listed' => true,
            'talks' => $counts[mb_strtolower($t->email)] ?? 0,
        ]);
        $known = $listed->pluck('email')->map(fn (string $e): string => mb_strtolower($e))->all();
        $used = $plans->map(fn (SecondTalkPlan $p): array => [
            'name' => $p->secondary_teacher_name,
            'email' => $p->secondary_teacher_email,
            'phone' => null,
            'availability' => null,
            'listed' => false,
            'talks' => $counts[mb_strtolower($p->secondary_teacher_email)] ?? 0,
        ])->reject(fn (array $t): bool => in_array(mb_strtolower($t['email']), $known, true))
            ->unique(fn (array $t): string => mb_strtolower($t['name'].'|'.$t['email']))->sortBy('name');

        return Inertia::render('verwaltung/runden/ze2', [
            'round' => [
                'id' => $round->id,
                'name' => $round->name,
                'status' => $round->status->value,
                // Zeitplan Gespräche ohne Einigung (#213)
                'second_talk_report_due_on' => $round->second_talk_report_due_on?->toDateString(),
                'second_talks_from_on' => $round->second_talks_from_on?->toDateString(),
                'second_submission_due_on' => $round->second_submission_due_on?->toDateString(),
            ],
            'students' => $students->map(fn (TransitionStudent $student): array => $this->row($student, $user, $context, $parentMail))->values()->all(),
            'pending' => SecondTalkPlanning::pendingCount($students),
            'teachers' => $listed->concat($used)->values()->all(),
            'can_manage_teachers' => AccountRights::has(request()->user(), 'second_talk_teachers.write'),
            'allowed_domains' => SecondTalkPlanning::allowedDomains(),
            // Einladung der Eltern per E-Mail (#230): nur mit eingeschalteter Elternmail (Auflage 725)
            'parent_mail' => $parentMail,
        ]);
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
        $message = 'Mitteilung an '.$result['recipients'].' Lehrperson(en) versendet.';
        if ($result['skipped'] > 0) {
            $message .= ' '.$result['skipped'].' Adresse(n) ausserhalb der erlaubten Domains nicht angeschrieben.';
        }

        return back()->with('status', $message);
    }

    public function notifyAll(TransitionRound $round, SecondTalkPlanning $planning): RedirectResponse
    {
        $result = $planning->notifyPending($round);
        if ($result['plans'] === 0) {
            return back()->with('status', 'Keine Mitteilung versendet: Es gibt keine Planung ohne Mitteilung.');
        }
        $message = 'Mitteilungen für '.$result['plans'].' Gespräch(e) an '.$result['recipients'].' Lehrperson(en) versendet.';
        if ($result['skipped'] > 0) {
            $message .= ' '.$result['skipped'].' Adresse(n) ausserhalb der erlaubten Domains nicht angeschrieben.';
        }
        if ($result['failed'] > 0) {
            $message .= ' '.$result['failed'].' Gespräch(e) ohne erlaubte Adresse nicht mitgeteilt.';
        }

        return back()->with('status', $message);
    }

    /**
     * @param  array{assign: array<string, string>, rules: array<string, string>, houses: array<string, SecondarySchoolHouse>, heads: array<string, Collection<int, User>>}  $context
     * @return array<string, mixed>
     */
    private function row(TransitionStudent $student, User $user, array $context, bool $parentMail): array
    {
        $canInvite = $student->not_entering_at === null && SecondTalkRequests::visibleTo($user, $student, $context);
        $plan = $student->secondTalkPlan;
        /** @var PlacementDecision|null $first */
        $first = $student->placementDecisions->firstWhere('stage', 1);
        /** @var PlacementDecision|null $second */
        $second = $student->placementDecisions->firstWhere('stage', 2);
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
            'second_stage' => match (true) {
                $second === null => 'open',
                $second->parent_consent === ParentConsent::Agreed->value => 'agreed',
                $second->parent_consent === ParentConsent::Disagreed->value => 'disagreed',
                default => 'recorded',
            },
            // Einladung der Eltern (#230): nur für Kinder des eigenen Schulhauses (Schulleitung, wie Auflage 718)
            'can_invite' => $canInvite,
            // Auswahl der Empfänger:innen der Elternmail (Auflage 729): nur mit eingeschalteter Elternmail
            'guardians' => $parentMail && $canInvite
                ? SecondTalkInvitation::recipients($student)->map(fn (TransitionGuardian $g): array => [
                    'id' => $g->id,
                    'name' => trim(($g->first_name ?? '').' '.$g->last_name),
                    'email' => ParentDecisionMail::maskedAddress((string) $g->email),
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
