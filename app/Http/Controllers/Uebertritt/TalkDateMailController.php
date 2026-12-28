<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Transition\Access\TransitionSession;
use App\Transition\Process\TalkDateMails;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Datum des Standortgesprächs per E-Mail mitteilen (#744, U103): nur Kinder der eigenen Klasse, ohne Systemschalter 404. */
class TalkDateMailController extends Controller
{
    public function __invoke(Request $request, TransitionStudent $student, TalkDateMails $mails): RedirectResponse
    {
        abort_unless(TalkDateMails::enabled(), 404);
        StudentController::authorizeStudent($request, $student);
        $student->load(['guardians', 'form', 'round']);
        StudentController::assertOpen($student);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'parents' => ['required', 'boolean'],
            'teacher' => ['nullable', 'uuid'],
        ]);
        $sent = $mails->send($student, TransitionSession::access($request), (string) $data['date'], (bool) $data['parents'], $data['teacher'] ?? null);

        return back()->with('status', implode(' ', array_filter([
            'Datum mitgeteilt.',
            match (true) {
                $sent['parents'] === 1 => 'Eine Person der Eltern erhält eine E-Mail.',
                $sent['parents'] > 1 => $sent['parents'].' Personen der Eltern erhalten eine E-Mail.',
                (bool) $data['parents'] => 'Die Eltern erhalten keine E-Mail, bitte informieren Sie die Eltern selbst.',
                default => null,
            },
            $sent['parents'] > 0 && $sent['later'] !== [] ? 'Keine E-Mail an '.implode(' und ', $sent['later']).', weil eben oder heute schon mehrmals eine ausgelöst wurde. Bitte später nochmals senden.' : null,
            $sent['teacher'] ? 'Die Lehrperson der Sekundarschule erhält eine E-Mail.' : null,
        ])));
    }
}
