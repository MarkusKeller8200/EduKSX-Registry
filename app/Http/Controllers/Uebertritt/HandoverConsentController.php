<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Access\TransitionSession;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Handover\HandoverSheets;
use App\Transition\ReadLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Einwilligung beim Übertritt (#1081, UT13) für die Klassenlehrperson: Blatt «Einwilligung» und «Weitere Angaben» drucken, danach die Antwort
 * ab dem unterschriebenen Blatt erfassen. Nur Kinder der eigenen Klasse, bis zum Abschluss der Klasse; danach erfasst das Sekretariat.
 */
final class HandoverConsentController extends Controller
{
    public const CLOSED = 'Die Klasse ist abgeschlossen. Die Antwort erfasst jetzt das Sekretariat der neuen Schule.';

    public function update(Request $request, TransitionStudent $student, int $position): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        $consent = HandoverConsent::validated($request);
        $guardian = self::guardian($student, $position);
        $erased = HandoverConsent::answer($guardian, $consent, TransitionSession::access($request)->actor(), function (TransitionStudent $fresh) use ($request): void {
            StudentController::authorizeStudent($request, $fresh);
            if (! TransitionFormService::originOpen($fresh)) {
                throw ValidationException::withMessages(['consent' => self::CLOSED]);
            }
        });
        $student->unsetRelation('form');

        // das Löschen erhöht den Stand des Formulars: kein Konflikt beim nächsten Speichern dieser Seite
        return back()->with('saved_version:'.$student->id, TransitionFormService::version($student))->with('status', HandoverConsent::message($student, $consent, $erased));
    }

    public function sheet(Request $request, TransitionStudent $student, HandoverSheets $sheets): Response
    {
        StudentController::authorizeStudent($request, $student);
        abort_unless(TransitionFormService::originOpen($student), 404);
        // ohne Angabe die erste Person, die ein Blatt erhält
        $position = FormPdf::guardianPosition($request, $student) ?? collect(HandoverConsent::props($student)['persons'])->firstWhere('printable', true)['position'] ?? null;
        abort_if($position === null, 404);

        return FormPdf::download($sheets->consent($student, self::guardian($student, $position)), FormPdf::fileName('uebertritt-einwilligung-person-'.$position));
    }

    public function content(Request $request, TransitionStudent $student, HandoverSheets $sheets): Response
    {
        StudentController::authorizeStudent($request, $student);
        abort_unless(TransitionFormService::originOpen($student) && HandoverConsent::collects($student), 404);
        $student->load(['form', 'placementDecisions', 'details']);
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);

        return FormPdf::download($sheets->content($student), FormPdf::fileName('uebertritt-weitere-angaben'));
    }

    private static function guardian(TransitionStudent $student, int $position): TransitionGuardian
    {
        return TransitionGuardian::query()->where('transition_student_id', $student->id)->where('position', $position)->firstOrFail();
    }
}
