<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\SignatureRequest;
use App\Models\TransitionStudent;
use App\Signature\SignatureWorkflow;
use App\Transition\Access\TransitionSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Versand zur digitalen Unterschrift durch die Klassenlehrperson (#16, Entscheid E2): erst nach dem Abschluss des
 * Formulars, nur Kinder der eigenen Klasse (BOLA, Auflage 162). Formular und Rückseite getrennt; Dokumente mit
 * Hindernis (z. B. fehlende Adresse) werden nicht versendet und gemeldet.
 */
class SignatureController extends Controller
{
    public function store(Request $request, TransitionStudent $student, SignatureWorkflow $workflow): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        if ($student->form?->submitted_at === null) {
            throw ValidationException::withMessages(['signature' => 'Bitte zuerst das Formular abschliessen.']);
        }
        $link = TransitionSession::link($request);
        $result = $workflow->initiate($student, SignatureRequest::KINDS, $link, $link->teacher);
        $messages = [];
        foreach ($result['problems'] as $kind => $problems) {
            $messages['signature.'.$kind] = SignatureWorkflow::KIND_LABELS[$kind].': '.implode(' ', $problems);
        }
        if ($result['created'] === []) {
            throw ValidationException::withMessages($messages !== [] ? $messages : ['signature' => 'Nichts zu versenden.']);
        }
        $sent = implode(' und ', array_map(fn (SignatureRequest $r): string => SignatureWorkflow::KIND_LABELS[$r->document_kind], $result['created']));
        $redirect = back()->with('status', $sent.' zur Unterschrift gesendet. Die Einladungen kommen per E-Mail von Deepsign.');

        return $messages !== [] ? $redirect->withErrors($messages) : $redirect;
    }
}
