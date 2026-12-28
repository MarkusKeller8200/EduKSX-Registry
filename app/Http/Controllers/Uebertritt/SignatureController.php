<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\SignatureRequest;
use App\Models\TransitionStudent;
use App\Signature\SignatureWorkflow;
use App\Transition\Access\TransitionSession;
use App\Transition\Deadline;
use App\Transition\SchoolModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Versand zur digitalen Unterschrift durch die Klassenlehrperson (#16, Entscheid E2): erst nach dem Abschluss des
 * Formulars, nur Kinder der eigenen Klasse (BOLA, Auflage 162). Formular (ohne Formular der Sekundarschule: ZE1 und
 * bei Nichteinigung ZE2) und Rückseite getrennt; Dokumente mit Hindernis (z. B. fehlende Adresse) werden nicht
 * versendet und gemeldet. Nach Ablauf der Frist (H1) ist der Versand gesperrt; eine abgeschlossene Einschulung hat
 * keine gültigen Links mehr (H2).
 */
class SignatureController extends Controller
{
    public function store(Request $request, TransitionStudent $student, SignatureWorkflow $workflow): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        if ($student->form?->submitted_at === null) {
            throw ValidationException::withMessages(['signature' => 'Bitte zuerst das Formular abschliessen.']);
        }
        // Fristsperre (H1, #21): nach Ablauf nur noch lesen; den Versand übernimmt dann die Verwaltung («erneut senden»)
        $deadline = Deadline::forStudent($student);
        if (Deadline::passed($deadline)) {
            throw ValidationException::withMessages(['signature' => Deadline::lockedMessage($deadline)]);
        }
        $access = TransitionSession::access($request);
        // Dokumente der Einschulung: Rückseite nur, wenn sie verwendet wird (#124, M6, Auflage 338)
        $result = $workflow->initiate($student, StudentController::signatureKinds($access, $student), $access->initiator(), $access->teacher());
        $schoolForm = SchoolModel::schoolFormFor($student);
        $messages = [];
        foreach ($result['problems'] as $kind => $problems) {
            $messages['signature.'.$kind] = SignatureWorkflow::kindLabel($kind, $schoolForm).': '.implode(' ', $problems);
        }
        if ($result['created'] === []) {
            throw ValidationException::withMessages($messages !== [] ? $messages : ['signature' => 'Nichts zu versenden.']);
        }
        $sent = SignatureWorkflow::joinLabels(array_map(fn (SignatureRequest $r): string => SignatureWorkflow::kindLabel($r->document_kind, $schoolForm), $result['created']));
        $redirect = back()->with('status', $sent.' zur Unterschrift gesendet. Die Einladungen kommen per E-Mail von Deepsign.');

        return $messages !== [] ? $redirect->withErrors($messages) : $redirect;
    }
}
