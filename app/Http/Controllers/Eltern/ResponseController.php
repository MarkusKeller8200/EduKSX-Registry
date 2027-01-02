<?php

namespace App\Http\Controllers\Eltern;

use App\Http\Controllers\Controller;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\ParentPortal;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Vorinformation im Elternzugang (#228, Paket E5, Auflage 743): «einverstanden» oder «im Gespräch besprechen». Nur die
 * eigene Antwort dieser Person (nie die der anderen Person), nie die Abteilung (O12). Änderbar bis zum Gespräch.
 */
class ResponseController extends Controller
{
    /** Erlaubte Props der Seite (zusätzlich zu den gemeinsamen Angaben); geprüft im Test */
    public const PROPS = ['portal', 'response', 'changed', 'sent_on', 'editable', 'session'];

    public function show(Request $request): Response
    {
        $access = ParentSession::access($request);

        return Inertia::render('eltern/rueckmeldung', [
            'portal' => ParentPortal::header($access),
            ...ParentPreinformation::stateOf($access),
            'editable' => ParentPreinformation::editable($access->student),
            'session' => ParentSession::remaining($request),
        ]);
    }

    public function update(Request $request, ParentPreinformation $preinfo): RedirectResponse
    {
        $access = ParentSession::access($request);
        $response = $request->validate(['response' => ['required', 'string']], ['response.required' => 'Bitte wählen Sie eine Antwort.'])['response'];
        $preinfo->submit($access, (string) $response);

        return redirect('/eltern/rueckmeldung')->with('status', PendingSubmissions::needed($access) ? PendingSubmissions::RECEIVED : 'Vielen Dank. Ihre Rückmeldung ist bei der Klassenlehrperson.');
    }
}
