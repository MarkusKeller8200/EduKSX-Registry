<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Access\TransitionSession;
use App\Transition\Form\FormPdf;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Letter\ParentLetterPdf;
use App\Transition\Parents\Reports\ParentReports;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seite «Eltern» der Klassenlehrperson (#224 E1, Menüpunkt `/uebertritt/eltern`): je Kind der eigenen Klasse und je
 * erziehungsberechtigte Person der Stand des Elternzugangs und die Aktionen Bestätigung anfordern, Zugang senden,
 * Brief (PDF), Neuer Code, Widerrufen und Vermerk «kein Elternzugang». Nur Kinder der eigenen Klasse (BOLA wie das
 * Formular, sonst 404), nur mit eingeschaltetem Elternzugang (Middleware, sonst 404). E3 ergänzt die Seite um
 * Einladungen.
 */
class ParentAccessController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $class = TransitionSession::link($request)->transitionClass;
        $students = $class->students()->entering()->with(['guardians', 'conversationAppointment'])
            ->orderBy('family_name')->orderBy('given_name')->get();
        $accesses = ParentAccess::query()->whereIn('transition_student_id', $students->pluck('id'))->get()->keyBy('transition_guardian_id');

        return Inertia::render('uebertritt/eltern', [
            'class' => ['name' => $class->name, 'school' => $class->school->name],
            'students' => $students->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                'family_name' => $student->family_name,
                'given_name' => $student->given_name,
                'has_appointment' => $student->conversationAppointment !== null,
                // Angaben (#225 E2, O8): nur «bestätigt am» und «Korrektur offen», nie der Inhalt
                'reports' => ParentReports::teacherStatus($student),
                'guardians' => $student->guardians->map(fn (TransitionGuardian $guardian): array => [
                    'id' => $guardian->id,
                    'position' => $guardian->position,
                    'name' => trim(($guardian->first_name ?? '').' '.$guardian->last_name),
                ] + ParentAccessService::status($accesses->get($guardian->id), $guardian))->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function confirm(Request $request, TransitionGuardian $guardian, EmailConfirmations $confirmations): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $confirmations->request($guardian, $this->actor($request));

        return back()->with('status', 'Die Bestätigung ist an die E-Mail-Adresse unterwegs.');
    }

    public function send(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $accesses->sendLink($guardian, $this->actor($request));

        return back()->with('status', 'Der Link zum Elternzugang ist unterwegs. Ein früherer Link gilt nicht mehr.');
    }

    /**
     * Brief als PDF (mit `fetch`, Antwort nie zwischengespeichert). Mit bestätigter Adresse mit neuem Code (besteht
     * schon einer, nur mit `new_code`: der alte Brief gilt dann nicht mehr), sonst ohne Code (kein Online-Zugang).
     */
    public function letter(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses, ParentLetterPdf $letter): Response
    {
        $this->authorizeGuardian($request, $guardian);
        $data = $request->validate(['new_code' => ['sometimes', 'boolean']]);
        $access = ParentAccessService::find($guardian);
        $withCode = $access !== null && $access->no_access_at === null && ParentAccessService::confirmed($access, $guardian);
        $replace = (bool) ($data['new_code'] ?? false);
        $code = $withCode ? $accesses->issueCode($guardian, $replace, $this->actor($request)) : null;
        $student = $guardian->student;
        $bytes = $letter->bytes($student, $guardian, $access?->refresh(), $code);
        unset($code);
        SecurityLog::record('parent_access.letter_printed', Organization::id(), [
            'student_id' => $student->id,
            'parent_access_id' => $access?->id,
            'with_code' => $withCode,
            'new_code' => $withCode && $replace,
        ], null, $this->actor($request));

        return FormPdf::download($bytes, ParentLetterPdf::FILENAME);
    }

    public function revoke(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $access = ParentAccessService::find($guardian);
        if ($access !== null) {
            $accesses->revoke($access, $this->actor($request));
        }

        return back()->with('status', 'Zugang widerrufen. Link und Code gelten nicht mehr.');
    }

    public function noAccess(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $accesses->setNoAccess($guardian, true, $this->actor($request));

        return back()->with('status', 'Vermerkt: kein Elternzugang für diese Person.');
    }

    public function allowAccess(Request $request, TransitionGuardian $guardian, ParentAccessService $accesses): RedirectResponse
    {
        $this->authorizeGuardian($request, $guardian);
        $accesses->setNoAccess($guardian, false, $this->actor($request));

        return back()->with('status', 'Vermerk «kein Elternzugang» entfernt.');
    }

    /** Nur Personen von Kindern der eigenen Klasse, eintretend (BOLA); sonst 404. */
    private function authorizeGuardian(Request $request, TransitionGuardian $guardian): void
    {
        $student = $guardian->student;
        StudentController::authorizeStudent($request, $student);
    }

    private function actor(Request $request): Actor
    {
        return new Actor('access_link', TransitionSession::link($request)->id);
    }
}
