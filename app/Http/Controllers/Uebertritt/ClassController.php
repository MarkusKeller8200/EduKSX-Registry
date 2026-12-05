<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Transition\Access\TransitionSession;
use App\Transition\ClassStatus;
use App\Transition\Form\TransitionFormService;
use App\Transition\ReadLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Klassenliste der Klassenlehrperson (Bildschirm L3, Stories D1, D4): nur die eigene Klasse, Stand je Kind, Frist.
 */
class ClassController extends Controller
{
    public function index(Request $request): Response
    {
        $link = TransitionSession::link($request);
        $class = $link->transitionClass;
        $students = $class->students()->with(['form', 'placementDecisions'])->orderBy('family_name')->orderBy('given_name')->get();
        // Stand inkl. Elternerklärung: Leseprotokoll (Auflage 14)
        ReadLog::placementDecisions('list', $students->pluck('id')->values()->all(), $class->transition_round_id);

        return Inertia::render('uebertritt/klasse', [
            'class' => [
                'name' => $class->name,
                'school' => $class->school->name,
                'due_on' => $class->round->submission_due_on->toDateString(),
                'submitted' => $class->status === ClassStatus::Submitted,
            ],
            'students' => $students->map(function (TransitionStudent $student): array {
                $status = TransitionFormService::status($student);

                return [
                    'id' => $student->id,
                    'family_name' => $student->family_name,
                    'given_name' => $student->given_name,
                    'born_on' => $student->born_on->toDateString(),
                    'status' => $status,
                    'status_label' => TransitionFormService::statusLabel($status),
                ];
            })->values()->all(),
        ]);
    }

    /** Erfassung der Klasse abschliessen (D4): nur wenn alle Kinder abgeschlossen sind. */
    public function submit(Request $request): RedirectResponse
    {
        $class = TransitionSession::link($request)->transitionClass;
        $open = $class->students()->with(['form', 'placementDecisions'])->get()
            ->filter(fn (TransitionStudent $s): bool => in_array(TransitionFormService::status($s), ['open', 'draft'], true));
        if ($open->isNotEmpty()) {
            throw ValidationException::withMessages(['class' => 'Noch nicht abgeschlossen: '.$open->map(fn (TransitionStudent $s): string => $s->given_name.' '.$s->family_name)->implode(', ').'.']);
        }
        $class->forceFill(['status' => ClassStatus::Submitted])->save();

        return redirect('/uebertritt/klasse')->with('status', 'Die Erfassung der Klasse ist abgeschlossen. Vielen Dank.');
    }
}
