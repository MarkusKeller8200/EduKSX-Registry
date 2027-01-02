<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\ParentPreliminaryResponse;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\Access\TransitionSession;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\ClassStatus;
use App\Transition\Deadline;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormSteps;
use App\Transition\Form\Output;
use App\Transition\Form\TransitionFormService;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Overview\TeacherCockpit;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\ReadLog;
use App\Transition\SocialSecurityNumbers;
use App\Transition\SpecialNeeds\GuestSpecialNeeds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Startseite der Klassenlehrperson (Bildschirm L3, Stories D1, D4, #673): Checkliste der eigenen Klasse mit Aufgaben und
 * Fristen, dazu der Stand der Unterschriften. Die Klasse kommt nur aus dem Link der Sitzung; keine Parameter.
 */
class ClassController extends Controller
{
    public function index(Request $request, TransitionFormService $forms): Response
    {
        $class = TransitionSession::access($request)->transitionClass();
        $cockpit = self::cockpit($request, $class, $forms);
        $students = $cockpit->students;
        $deadline = Deadline::forClass($class);
        $preinfo = ParentAccessService::enabled();
        $given = $preinfo ? ParentPreliminaryResponse::query()->whereIn('transition_student_id', $students->pluck('id'))
            ->distinct()->pluck('transition_student_id')->flip() : collect();
        $second = $class->round->second_submission_due_on;
        $submitted = $class->status === ClassStatus::Submitted;
        // AHV-Nummer nur mit einem Link, auch nicht als Stand (Auflage 1540)
        $protected = TransitionSession::access($request)->protectedData();
        // Geburtsdatum nur, wo zwei Kinder gleich heissen
        $names = $students->countBy(fn (TransitionStudent $s): string => self::name($s));

        return Inertia::render('uebertritt/uebersicht', [
            'class' => [
                ...self::classProps($class),
                'due_on' => $deadline->toDateString(),
                // eine Verlängerung gilt auch für den ZE2, wenn sie später liegt (Deadline::forStudent)
                'second_due_on' => $second === null ? null : max($second->toDateString(), $class->deadline_extended_until?->toDateString() ?? ''),
                'extended' => $class->deadline_extended_until !== null && $class->deadline_extended_until->equalTo($deadline),
                'locked' => Deadline::passed($deadline),
                'contact' => RegistrySettings::contact(),
                'contact_email' => RegistrySettings::schoolContact()['email'],
                'submitted' => $submitted,
                // mit Ident oder ausgeschaltetem Feld kein Punkt zur AHV-Nummer (#1081)
                'number_tracked' => $protected && SocialSecurityNumbers::enabled(),
                // Kinder ohne Antwort zu weiteren Angaben (#1081): Der tägliche Lauf löscht diese nach dem Abschluss
                'consent_open' => $submitted ? [] : $students->filter(fn (TransitionStudent $s): bool => $s->not_entering_at === null && HandoverConsent::state($s) === HandoverConsent::OPEN)
                    ->map(fn (TransitionStudent $s): array => ['id' => $s->id, 'name' => self::name($s)])->values()->all(),
                // Kinder ohne vollständige Unterschrift, gleich auf welchem Weg (nur die Anzahl)
                'unsigned' => $cockpit->signatures()['missing'],
            ],
            ...$cockpit->overview(),
            // Checkliste der eigenen Klasse (#110, Auflage 248): nur Ja/Nein je Kind
            'checklist_items' => TeacherChecklist::ITEMS,
            // Vorinformation der Eltern (#228 E5, Auflage 743, O13): nur «Rückmeldung ja/nein», nie der Inhalt; ohne
            // eingeschalteten Elternzugang keine Spalte
            'parent_preinfo' => $preinfo,
            'students' => $students->map(function (TransitionStudent $student) use ($forms, $preinfo, $given, $names, $submitted, $protected): array {
                $base = [
                    'id' => $student->id,
                    'name' => self::name($student),
                    'born_on' => $names[self::name($student)] > 1 ? $student->born_on->toDateString() : null,
                ];
                // «nicht eintretend» (#67, U31): Zeile ohne Link, keine Erfassung nötig
                if ($student->not_entering_at !== null) {
                    return [
                        ...$base,
                        'note' => 'Tritt nicht in die Sekundarschule ein – keine Erfassung nötig',
                        'locked' => false,
                        'checklist' => null,
                        'signature_needed' => false,
                        'data_checked' => null,
                        'preinfo_given' => null,
                        'ssn_missing' => false,
                        'ssn_editable' => false,
                    ];
                }

                $ssnMissing = $protected && ! $submitted && SocialSecurityNumbers::enabled() && ! SocialSecurityNumbers::answered($student);

                return [
                    ...$base,
                    'note' => null,
                    'locked' => $student->form?->submitted_at === null && Deadline::studentLocked($student),
                    'checklist' => TeacherChecklist::of($student, $forms, false),
                    // «nicht einzuteilen» braucht keine Unterschrift (Auflage 1240); nie weshalb (Auflage 1233)
                    'signature_needed' => ! $student->isNotPlaced(),
                    // Vermerk «Mit den Eltern geprüft» (#193, Auflage 601)
                    'data_checked' => FormSteps::of($student)['data'],
                    'preinfo_given' => $preinfo ? $given->has($student->id) : null,
                    // AHV-Nummer (Auflage 1423): nur ob sie fehlt, und nur bis zum Abschluss der Klasse
                    'ssn_missing' => $ssnMissing,
                    // nur wo sie fehlt: die Frist je Kind lässt nach der Klassenfrist auf Uneinigkeit schliessen (Auflage 1820)
                    'ssn_editable' => $ssnMissing && ! Deadline::studentLocked($student),
                ];
            })->values()->all(),
        ]);
    }

    public function signatures(Request $request, TransitionFormService $forms): Response
    {
        $class = TransitionSession::access($request)->transitionClass();
        $cockpit = self::cockpit($request, $class, $forms);

        return Inertia::render('uebertritt/unterschriften', [
            'class' => self::classProps($class),
            // Kinder erfasst, aber keines braucht eine Unterschrift?
            'has_students' => $cockpit->students->isNotEmpty(),
            'signatures' => $cockpit->signatures(),
            'unsigned' => $cockpit->unsigned(),
            // Blätter der ganzen Klasse in einem PDF (#723)
            'sheets' => $cockpit->toPrint()->count(),
            // ohne Zugang zur Rückseite kein Hinweis darauf (#510, Auflage 1540)
            'special_needs_page' => $class->round->special_needs_page && TransitionSession::access($request)->specialNeeds(),
        ]);
    }

    /** Blätter zum Unterschreiben der ganzen Klasse in einem PDF (#723, Auflage 2153); die Rückseite nur je Kind. */
    public function signatureSheets(Request $request, TransitionFormService $forms, FormPdf $pdf): HttpResponse
    {
        $class = TransitionSession::access($request)->transitionClass();
        $ids = array_values((new TeacherCockpit($class, $forms, false))->toPrint()->pluck('id')->all());
        abort_if($ids === [], 404);
        // frisch laden: Die Übersicht kennt die Erziehungsberechtigten nicht, das Blatt und sein Dokumentcode brauchen sie
        $students = $class->students()->whereKey($ids)
            ->with(['guardians', 'placementDecisions', 'form', 'round', 'municipality', 'transitionClass.school', 'transitionClass.teachers', 'onsiteSignatures'])
            ->orderBy('family_name')->orderBy('given_name')->get();
        ReadLog::placementDecisions('pdf', $ids, $class->transition_round_id);

        return $pdf->signatureSheets($students, fn (TransitionStudent $s): bool => ! Deadline::passed(Deadline::forStudent($s)), Output::fromRequest($request));
    }

    /** Stände inkl. Elternerklärung: Leseprotokoll (Auflage 14); Kinder «nicht eintretend» ohne Stand (#67). */
    private static function cockpit(Request $request, TransitionClass $class, TransitionFormService $forms): TeacherCockpit
    {
        $cockpit = new TeacherCockpit($class, $forms, false);
        ReadLog::placementDecisions('list', $cockpit->studentIds(), $class->transition_round_id);

        return $cockpit;
    }

    private static function name(TransitionStudent $student): string
    {
        return $student->given_name.' '.$student->family_name;
    }

    /** @return array{name: string, school: string, round: string} */
    public static function classProps(TransitionClass $class): array
    {
        return ['name' => $class->name, 'school' => $class->school->name, 'round' => $class->round->name];
    }

    /** Erfassung der Klasse abschliessen (D4): nur wenn alle Kinder abgeschlossen sind und nach ausdrücklicher Bestätigung (#673). */
    public function submit(Request $request): RedirectResponse
    {
        $request->validate(['confirmed' => ['accepted']], ['confirmed.accepted' => 'Bitte bestätigen Sie zuerst, dass Sie die Hinweise geprüft haben.']);
        $id = TransitionSession::access($request)->classId();
        // unter Sperre, damit niemand dazwischen ein Kind zuweist (#634)
        $actor = TransitionSession::access($request)->actor();
        DB::transaction(function () use ($id, $actor): void {
            $class = TransitionClass::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $open = $class->students()->entering()->with(['form', 'placementDecisions'])->get()
                ->filter(fn (TransitionStudent $s): bool => in_array(TransitionFormService::status($s), ['open', 'draft'], true));
            if ($open->isNotEmpty()) {
                throw ValidationException::withMessages(['class' => 'Noch nicht abgeschlossen: '.$open->map(fn (TransitionStudent $s): string => $s->given_name.' '.$s->family_name)->implode(', ').'.']);
            }
            $class->forceFill(['status' => ClassStatus::Submitted])->save();
            GuestSpecialNeeds::endClass($id, $actor);
        });

        return redirect('/uebertritt/uebersicht')->with('status', 'Die Erfassung der Klasse ist abgeschlossen. Vielen Dank.');
    }
}
