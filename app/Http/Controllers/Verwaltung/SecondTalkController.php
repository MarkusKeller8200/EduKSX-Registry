<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\ParentConsent;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\ReadLog;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ZE2-Gespräche planen (#114, Schritt 9): Liste je Einschulung, Zuteilen von Sek-Lehrperson, Termin und Ort, Mitteilung
 * ohne Link. Routen verlangen second_talks.write und placement_decisions.read_sensitive, weil die Liste die
 * Elternerklärung verrät (Auflagen 196, 261); jede Liste mit Leseprotokoll. Abgeschlossene Einschulung: nur lesen.
 */
class SecondTalkController extends Controller
{
    public function index(TransitionRound $round): Response
    {
        $students = SecondTalkPlanning::students($round);
        ReadLog::placementDecisions('list', $students->pluck('id')->values()->all(), $round->id);
        // Datalist: bereits verwendete Sek-Lehrpersonen dieser Einschulung (Quelle connect ZU PRÜFEN, vorerst von Hand)
        $teachers = $students->map(fn (TransitionStudent $s): ?SecondTalkPlan => $s->secondTalkPlan)->filter()
            ->map(fn (SecondTalkPlan $p): array => ['name' => $p->secondary_teacher_name, 'email' => $p->secondary_teacher_email])
            ->unique(fn (array $t): string => mb_strtolower($t['name'].'|'.$t['email']))->sortBy('name')->values()->all();

        return Inertia::render('verwaltung/runden/ze2', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value],
            'students' => $students->map(fn (TransitionStudent $student): array => $this->row($student))->values()->all(),
            'pending' => SecondTalkPlanning::pendingCount($students),
            'teachers' => $teachers,
            'allowed_domains' => SecondTalkPlanning::allowedDomains(),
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
            return back()->with('status', 'Keine Mitteilung versendet: Es gibt keine geplanten Gespräche mit Termin ohne Mitteilung.');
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

    /** @return array<string, mixed> */
    private function row(TransitionStudent $student): array
    {
        $plan = $student->secondTalkPlan;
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
            'class_teachers' => ($class?->teachers ?? collect())->map(fn (TransitionTeacher $t): string => trim($t->given_name.' '.$t->family_name))->values()->all(),
            // ZE1 inzwischen «einverstanden»: Planung entfällt, nicht senden (Auflage 262)
            'cancelled' => ! SecondTalkPlanning::applies($student),
            'second_stage' => match (true) {
                $second === null => 'open',
                $second->parent_consent === ParentConsent::Agreed->value => 'agreed',
                $second->parent_consent === ParentConsent::Disagreed->value => 'disagreed',
                default => 'recorded',
            },
            'plan' => $plan === null ? null : [
                'lock_version' => $plan->lock_version,
                'secondary_teacher_name' => $plan->secondary_teacher_name,
                // nur für den Dialog, nicht in der Tabelle
                'secondary_teacher_email' => $plan->secondary_teacher_email,
                'date' => $plan->scheduled_at?->format('Y-m-d'),
                'time' => $plan->scheduled_at?->format('H:i'),
                'scheduled_at' => $plan->scheduled_at?->toIso8601String(),
                'place' => $plan->place,
                'notified_at' => $plan->notified_at?->toIso8601String(),
                'changed_since_notice' => $plan->changedSinceNotice(),
            ],
        ];
    }
}
