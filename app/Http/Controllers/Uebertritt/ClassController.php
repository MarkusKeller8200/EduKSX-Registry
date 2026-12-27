<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\ParentPreliminaryResponse;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Signature\OnsiteSignatures;
use App\Support\RegistrySettings;
use App\Transition\Access\TransitionSession;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\ClassStatus;
use App\Transition\Deadline;
use App\Transition\Form\FormSteps;
use App\Transition\Form\TransitionFormService;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\ReadLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Klassenliste der Klassenlehrperson (Bildschirm L3, Stories D1, D4): nur die eigene Klasse, Stand je Kind, Frist.
 */
class ClassController extends Controller
{
    public function index(Request $request, TransitionFormService $forms): Response
    {
        $link = TransitionSession::link($request);
        $class = $link->transitionClass;
        // Unterschriften vor Ort (#201) ohne Inhalt: die Checkliste braucht nur, wer wann unterschrieben hat
        $students = $class->students()->with(['form', 'placementDecisions', 'signatureRequests', 'guardians',
            'onsiteSignatures' => fn ($query) => $query->select(OnsiteSignatures::LIST_COLUMNS)])->orderBy('family_name')->orderBy('given_name')->get();
        // Stand inkl. Elternerklärung: Leseprotokoll (Auflage 14); Kinder «nicht eintretend» ohne Stand (#67)
        ReadLog::placementDecisions('list', $students->whereNull('not_entering_at')->pluck('id')->values()->all(), $class->transition_round_id);
        $deadline = Deadline::forClass($class);
        $preinfo = ParentAccessService::enabled();
        $given = $preinfo ? ParentPreliminaryResponse::query()->whereIn('transition_student_id', $students->pluck('id'))
            ->distinct()->pluck('transition_student_id')->flip() : collect();

        return Inertia::render('uebertritt/klasse', [
            // Aufgabe, für die das Menü die Liste öffnet (#673); ändert nur Titel und Ziel der Links, nie die Daten
            'task' => $request->route('task') ?? 'daten',
            'class' => [
                'name' => $class->name,
                'school' => $class->school->name,
                'due_on' => $deadline->toDateString(),
                'second_due_on' => $class->round->second_submission_due_on?->toDateString(),
                'extended' => $class->deadline_extended_until !== null && $class->deadline_extended_until->equalTo($deadline),
                'locked' => Deadline::passed($deadline),
                'contact' => RegistrySettings::contact(),
                'submitted' => $class->status === ClassStatus::Submitted,
            ],
            // Checkliste der eigenen Klasse (#110, Auflage 248): nur Ja/Nein je Kind, Zusammenfassung über der Tabelle
            'checklist_items' => TeacherChecklist::ITEMS,
            // Stand der Schritte je Kind (#193): nur Ja/Nein der eigenen Klasse, keine neuen Leserechte (Auflage 601)
            'step_items' => FormSteps::ITEMS,
            // Vorinformation der Eltern (#228 E5, Auflage 743, O13): nur «Rückmeldung ja/nein», nie der Inhalt; ohne
            // eingeschalteten Elternzugang keine Spalte
            'parent_preinfo' => $preinfo,
            'students' => $students->map(function (TransitionStudent $student) use ($class, $forms, $preinfo, $given): array {
                $student->setRelation('transitionClass', $class);
                // «nicht eintretend» (#67, U31): Zeile ohne Link, keine Erfassung nötig
                if ($student->not_entering_at !== null) {
                    return [
                        'id' => $student->id,
                        'family_name' => $student->family_name,
                        'given_name' => $student->given_name,
                        'born_on' => $student->born_on->toDateString(),
                        'status' => 'not_entering',
                        'status_label' => 'Tritt nicht in die Sekundarschule ein – keine Erfassung nötig',
                        'due_on' => null,
                        'locked' => false,
                        'checklist' => null,
                        'steps' => null,
                        'preinfo_given' => null,
                    ];
                }
                $status = TransitionFormService::status($student);
                $deadline = Deadline::forStudent($student);

                return [
                    'id' => $student->id,
                    'family_name' => $student->family_name,
                    'given_name' => $student->given_name,
                    'born_on' => $student->born_on->toDateString(),
                    'status' => $status,
                    'status_label' => TransitionFormService::statusLabel($status),
                    'due_on' => $deadline->toDateString(),
                    'locked' => in_array($status, ['open', 'draft'], true) && Deadline::passed($deadline),
                    'checklist' => TeacherChecklist::of($student, $forms),
                    'steps' => FormSteps::of($student),
                    'preinfo_given' => $preinfo ? $given->has($student->id) : null,
                ];
            })->values()->all(),
        ]);
    }

    /** Erfassung der Klasse abschliessen (D4): nur wenn alle Kinder abgeschlossen sind. */
    public function submit(Request $request): RedirectResponse
    {
        $id = TransitionSession::link($request)->transition_class_id;
        // unter Sperre, damit niemand dazwischen ein Kind zuweist (#634)
        DB::transaction(function () use ($id): void {
            $class = TransitionClass::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $open = $class->students()->entering()->with(['form', 'placementDecisions'])->get()
                ->filter(fn (TransitionStudent $s): bool => in_array(TransitionFormService::status($s), ['open', 'draft'], true));
            if ($open->isNotEmpty()) {
                throw ValidationException::withMessages(['class' => 'Noch nicht abgeschlossen: '.$open->map(fn (TransitionStudent $s): string => $s->given_name.' '.$s->family_name)->implode(', ').'.']);
            }
            $class->forceFill(['status' => ClassStatus::Submitted])->save();
        });

        return redirect('/uebertritt/klasse')->with('status', 'Die Erfassung der Klasse ist abgeschlossen. Vielen Dank.');
    }
}
