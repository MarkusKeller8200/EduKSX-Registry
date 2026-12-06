<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\AccessLink;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Signature\SignatureException;
use App\Signature\SignatureWorkflow;
use App\Support\Organization;
use App\Transition\Access\InvitationService;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\ReadLog;
use App\Transition\StudentView;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Verwaltung Sek: Klassen einer Einschulung mit Einladungen und Stand (Stories C1, C3, G1), Kind im Detail nach Kategorie
 * (StudentView), Bestätigung der unterschriebenen Rückseite (Auflage 37). Rechte nach config/eduksx.php.
 */
class TransitionClassController extends Controller
{
    public function index(TransitionRound $round): Response
    {
        $classes = $round->classes()->with(['school.municipality', 'teachers', 'students.form', 'students.placementDecisions'])
            ->orderBy('name')->get();
        $links = AccessLink::query()->whereIn('transition_class_id', $classes->pluck('id'))->orderByDesc('created_at')->get()
            ->groupBy(fn (AccessLink $l): string => $l->transition_class_id.'|'.$l->transition_teacher_id);

        return Inertia::render('verwaltung/runden/klassen', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value],
            'classes' => $classes->map(fn (TransitionClass $class): array => [
                'id' => $class->id,
                'name' => $class->name,
                'school' => $class->school->name,
                'municipality' => $class->school->municipality->name,
                'students' => $class->students->count(),
                'submitted' => $class->students->filter(fn (TransitionStudent $s): bool => $s->form?->submitted_at !== null)->count(),
                'teachers' => $class->teachers->map(function (TransitionTeacher $teacher) use ($class, $links): array {
                    /** @var AccessLink|null $link */
                    $link = $links->get($class->id.'|'.$teacher->id)?->first();

                    return [
                        'id' => $teacher->id,
                        'name' => trim($teacher->given_name.' '.$teacher->family_name),
                        'email' => $teacher->email,
                        'link' => $link === null ? null : [
                            'id' => $link->id,
                            'sent_at' => $link->sent_at?->toIso8601String(),
                            'expires_at' => $link->expires_at->toIso8601String(),
                            'revoked' => $link->revoked_at !== null,
                            'locked' => $link->locked_at !== null,
                            'last_used_at' => $link->last_used_at?->toIso8601String(),
                        ],
                    ];
                })->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function show(Request $request, TransitionClass $class): Response
    {
        $students = $class->students()->with(['form', 'placementDecisions', 'signatureRequests.signees'])->orderBy('family_name')->orderBy('given_name')->get();
        // Ergebnis (Elternerklärung, ZE2) nur mit read_sensitive, sonst nur offen / in Arbeit / abgeschlossen
        $withResult = Gate::forUser($this->user($request))->allows('placement_decisions.read_sensitive');
        if ($withResult) {
            ReadLog::placementDecisions('list', $students->pluck('id')->values()->all(), $class->transition_round_id);
        }

        return Inertia::render('verwaltung/klassen/show', [
            'class' => ['id' => $class->id, 'name' => $class->name, 'school' => $class->school->name, 'round_id' => $class->transition_round_id],
            'students' => $students->map(function (TransitionStudent $student) use ($withResult): array {
                $status = TransitionFormService::status($student, $withResult);

                return [
                    'id' => $student->id,
                    'name' => $student->family_name.', '.$student->given_name,
                    'status' => $status,
                    'status_label' => TransitionFormService::statusLabel($status),
                    'paper_confirmed' => $student->form?->paper_signature_confirmed_at !== null,
                    // Stand der digitalen Unterschrift je Dokument (#16), ohne Inhalte
                    'signatures' => array_values(array_map(fn (array $s): array => [
                        'label' => $s['label'],
                        'status' => $s['status'],
                        'status_label' => $s['status_label'],
                    ], SignatureWorkflow::summary($student))),
                ];
            })->values()->all(),
        ]);
    }

    public function invite(Request $request, TransitionClass $class, InvitationService $invitations): RedirectResponse
    {
        $data = $request->validate(['teacher_id' => ['required', 'uuid']]);
        $teacher = TransitionTeacher::query()->findOrFail((string) $data['teacher_id']);
        try {
            $invitations->issue($class, $teacher);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['teacher_id' => $e->getMessage()]);
        }

        return back()->with('status', 'Einladung an '.$teacher->email.' versendet. Ein früherer Link gilt nicht mehr.');
    }

    public function revoke(AccessLink $link, InvitationService $invitations): RedirectResponse
    {
        $invitations->revoke($link);

        return back()->with('status', 'Link widerrufen. Bereits erfasste Angaben bleiben erhalten.');
    }

    public function unlock(AccessLink $link, InvitationService $invitations): RedirectResponse
    {
        $invitations->unlock($link);

        return back()->with('status', 'Zugang entsperrt.');
    }

    public function student(Request $request, TransitionStudent $student): Response
    {
        $user = $this->user($request);
        $student->load(['transitionClass', 'form', 'placementDecisions', 'signatureRequests.signees']);
        $sensitive = Gate::forUser($user)->allows('placement_decisions.read_sensitive');
        $status = TransitionFormService::status($student, $sensitive);
        $decisions = null;
        // Zuteilung und Elternerklärung erst nach dem Abschluss durch die Klassenlehrperson
        if ($sensitive && $student->form?->submitted_at !== null) {
            ReadLog::placementDecisions('detail', [$student->id], $student->transition_round_id);
            $decisions = $student->placementDecisions->sortBy('stage')->map(fn (PlacementDecision $d): array => [
                'stage' => $d->stage,
                'division' => $d->division,
                'parent_consent' => $d->parent_consent,
                'conversation_held_on' => $d->conversation_held_on?->toDateString(),
            ])->values()->all();
        }

        return Inertia::render('verwaltung/kinder/show', [
            'student' => StudentView::forUser($user, $student),
            'status' => $status,
            'status_label' => TransitionFormService::statusLabel($status),
            'decisions' => $decisions,
            'gymnasium' => $decisions !== null ? (bool) $student->form->is_registered_gymnasium : null,
            'private_school' => $decisions !== null ? (bool) $student->form->is_registered_private_school : null,
            'special_needs_completed' => $student->form?->special_needs_completed_at !== null,
            'paper_confirmed' => $student->form?->paper_signature_confirmed_at !== null,
            'submitted' => $student->form?->submitted_at !== null,
            // Digitale Unterschrift (#16): Stand je Dokument ohne Adressen; Download nach Recht
            'signatures' => SignatureWorkflow::summary($student),
            'signature_downloads' => [
                'form' => Gate::forUser($user)->allows('placement_decisions.read_sensitive'),
                'special_needs' => Gate::forUser($user)->allows('transition_students.read_special_needs'),
            ],
            'round_id' => $student->transition_round_id,
            'class_id' => $student->transition_class_id,
        ]);
    }

    /**
     * Papier-Rückfall (#16, Auflage 126): die unterschriebene Rückseite liegt auf Papier vor; erst danach (oder nach der
     * digitalen Unterschrift) sieht die Sek die Rückseite (Auflage 37). Verlangt eine ausdrückliche Bestätigung, schreibt
     * das Sicherheitsprotokoll mit Akteur und zieht eine laufende digitale Unterschrift der Rückseite zurück.
     */
    public function confirmPaper(Request $request, TransitionStudent $student, SignatureWorkflow $workflow): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Bitte bestätigen, dass die unterschriebene Rückseite auf Papier vorliegt.']);
        $form = $student->form;
        if ($form === null || $form->submitted_at === null || $form->special_needs_completed_at === null) {
            throw ValidationException::withMessages(['form' => 'Das Formular ist noch nicht abgeschlossen.']);
        }
        if ($form->paper_signature_confirmed_at !== null) {
            return back()->with('status', 'Die Unterschrift auf Papier ist bereits bestätigt.');
        }
        $running = SignatureRequest::query()->where('transition_student_id', $student->id)
            ->where('document_kind', SignatureRequest::KIND_SPECIAL_NEEDS)->whereIn('status', SignatureRequest::WITHDRAWABLE)->first();
        if ($running !== null) {
            try {
                $workflow->withdraw($running, $this->user($request), 'paper');
            } catch (SignatureException) {
                throw ValidationException::withMessages(['form' => 'Die laufende digitale Unterschrift liess sich nicht zurückziehen. Bitte später erneut versuchen.']);
            }
        }
        $form->forceFill(['paper_signature_confirmed_at' => now()])->save();
        SecurityLog::record('signatures.paper_confirmed', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'kind' => SignatureRequest::KIND_SPECIAL_NEEDS,
        ]);

        return back()->with('status', 'Unterschrift der Eltern auf Papier bestätigt.');
    }

    public function formPdf(Request $request, TransitionStudent $student, FormPdf $pdf): HttpResponse
    {
        if ($student->form?->submitted_at === null) {
            abort(404);   // Entwürfe sieht die Sek nicht (Auflage 26)
        }
        $user = $this->user($request);
        $withSsn = Gate::forUser($user)->allows('transition_students.read_ahv');
        $withPersonal = Gate::forUser($user)->allows('transition_students.read_personal');
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);
        if ($withSsn && $student->social_security_number !== null) {
            ReadLog::socialSecurityNumbers('pdf', [$student->id], $student->transition_round_id);
        }

        return $pdf->form($student, $withSsn, $withPersonal);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    public function specialNeedsPdf(TransitionStudent $student, FormPdf $pdf): HttpResponse
    {
        $form = $student->form;
        // sichtbar nach digitaler Unterschrift (abgelegt) oder bestätigtem Papier (#16)
        if ($form === null || $form->special_needs_completed_at === null || $form->submitted_at === null || ! SignatureWorkflow::specialNeedsSigned($student)) {
            abort(404);
        }
        ReadLog::specialNeeds('pdf', [$student->id], $student->transition_round_id);

        return $pdf->specialNeeds($student);
    }
}
