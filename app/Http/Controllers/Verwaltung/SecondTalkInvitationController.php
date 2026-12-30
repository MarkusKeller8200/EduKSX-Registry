<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Quantity;
use App\Transition\Process\ParentDecisionMail;
use App\Transition\Process\SecondTalkInvitation;
use App\Transition\Process\SecondTalkRequests;
use App\Transition\StudentView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Einladung der Eltern zum Zweitgespräch (#230, Kontrollpunkt 25, Auflagen 723–729): Brief als PDF sofort, E-Mail an die
 * Eltern nur mit eingeschalteter Elternmail (sonst 404, wie Z6). Routen verlangen second_talks.write und
 * placement_decisions.read_sensitive; eine Schulleitung nur für ihr Schulhaus (wie Auflage 718).
 */
class SecondTalkInvitationController extends Controller
{
    public function pdf(Request $request, TransitionStudent $student, SecondTalkInvitation $invitation): Response
    {
        $this->authorizeStudent($request, $student);
        // der Brief trägt die Adresse des Kindes (#1012, Auflage 2523)
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        StudentView::denyHiddenContacts($user, $student, 'second_talk_letter', 'Den Brief erstellt die Administration.');
        $content = $invitation->pdf($student);

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="einladung-zweitgespraech.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function mail(Request $request, TransitionStudent $student, SecondTalkInvitation $invitation): RedirectResponse
    {
        if (! ParentDecisionMail::enabled()) {
            abort(404);
        }
        $this->authorizeStudent($request, $student);
        $data = $request->validate([
            'guardian_ids' => ['required', 'array', 'min:1', 'max:4'],
            'guardian_ids.*' => ['uuid', 'distinct'],
        ], [
            'guardian_ids.required' => 'Bitte mindestens eine erziehungsberechtigte Person wählen.',
            'guardian_ids.min' => 'Bitte mindestens eine erziehungsberechtigte Person wählen.',
        ]);
        /** @var list<string> $ids */
        $ids = array_values($data['guardian_ids']);
        $result = $invitation->mail($student, $ids);
        $message = 'Einladung an '.Quantity::of($result['sent'], 'erziehungsberechtigte Person', 'erziehungsberechtigte Personen').' gesendet.';
        if ($result['failed'] > 0) {
            $message .= ' '.$result['failed'].' Versand fehlgeschlagen.';
        }

        return back()->with('status', $message);
    }

    /**
     * Dieselbe Schulhausregel wie bei den Anfragen (Auflage 718): Eine Schulleitung lädt nur für Kinder ihres Schulhauses
     * bzw. ohne Schulhaus ein; sonst 404 (Review PR #232).
     */
    private function authorizeStudent(Request $request, TransitionStudent $student): void
    {
        /** @var User $user */
        $user = $request->user();
        if ($student->not_entering_at !== null || ! SecondTalkRequests::visibleTo($user, $student)) {
            abort(404);
        }
    }
}
