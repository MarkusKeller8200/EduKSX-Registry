<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Transition\Process\ParentDecisionMail;
use App\Transition\Process\SecondTalkInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Einladung der Eltern zum Zweitgespräch (#230, Kontrollpunkt 25, Auflagen 723–729): Brief als PDF sofort, E-Mail an die
 * Eltern nur mit eingeschalteter Elternmail (sonst 404, wie Z6). Routen verlangen second_talks.write und
 * placement_decisions.read_sensitive.
 */
class SecondTalkInvitationController extends Controller
{
    public function pdf(TransitionStudent $student, SecondTalkInvitation $invitation): Response
    {
        if ($student->not_entering_at !== null) {
            abort(404);
        }
        $content = $invitation->pdf($student);

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="einladung-zweitgespraech.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function mail(TransitionStudent $student, SecondTalkInvitation $invitation): RedirectResponse
    {
        if (! ParentDecisionMail::enabled() || $student->not_entering_at !== null) {
            abort(404);
        }
        $result = $invitation->mail($student);
        $message = 'Einladung an '.$result['sent'].' erziehungsberechtigte Person(en) gesendet.';
        if ($result['failed'] > 0) {
            $message .= ' '.$result['failed'].' Versand fehlgeschlagen.';
        }

        return back()->with('status', $message);
    }
}
