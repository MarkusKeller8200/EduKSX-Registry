<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Transition\Process\SecondTalkRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Anfrage für ein Zweitgespräch durch die Klassenlehrperson (#229, Auflagen 715–722): nur auf der Seite eines Kindes der
 * eigenen Klasse (BOLA über StudentController::authorizeStudent), mit kurzer Nachricht. Die Weiterleitung an die
 * zuständige Schulleitung macht SecondTalkRequests.
 */
class SecondTalkRequestController extends Controller
{
    /** Niemand mit dem Recht vorhanden: keine Mitteilung versendet (Datenschutzprüfung PR #232). */
    public const NO_RECIPIENTS = 'Anfrage gespeichert. Zurzeit ist bei der Sekundarschule niemand für Anfragen eingerichtet, es ging keine Mitteilung hinaus. Bitte die Verwaltung der Sekundarschule direkt informieren.';

    public function store(Request $request, TransitionStudent $student, SecondTalkRequests $requests): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        $message = $request->input('message');
        $request->merge(['message' => is_string($message) ? trim($message) : $message]);
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'message' => ['required', 'string', 'max:'.SecondTalkRequests::MAX_MESSAGE],
        ], [
            'message.required' => 'Bitte eine kurze Nachricht an die Sekundarschule eintragen.',
            'message.max' => 'Die Nachricht darf höchstens '.SecondTalkRequests::MAX_MESSAGE.' Zeichen lang sein.',
        ]);
        $student->loadMissing('round');
        $result = $requests->submit($student, (string) $data['message'], (int) $data['lock_version']);

        if (! $result['created']) {
            return back()->with('status', 'Nachricht der Anfrage gespeichert.');
        }

        return back()->with('status', $result['recipients'] > 0
            ? 'Anfrage gesendet. Die zuständige Schulleitung der Sekundarschule erhält eine Mitteilung.'
            : self::NO_RECIPIENTS);
    }
}
