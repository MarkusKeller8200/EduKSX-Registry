<?php

namespace App\Http\Controllers\Verwaltung;

use App\Documents\DocumentDocx;
use App\Http\Controllers\Controller;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\GuardianAuthority;
use App\Transition\Process\BoardDecisionLetter;
use App\Transition\StudentView;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Brief «Entscheid der Schulpflege» an eine erziehungsberechtigte Person (#740): als Word, nie gespeichert. Rechte und
 * frischer zweiter Faktor wie bei der Anhörung (Route); eine Person eines anderen Kindes gibt es hier nicht (404).
 */
class BoardDecisionLetterController extends Controller
{
    public function __invoke(Request $request, TransitionStudent $student, string $guardian, BoardDecisionLetter $letter): Response
    {
        return $this->respond($request, $student, $guardian, fn (TransitionGuardian $recipient): string => $letter->docx($student, $recipient), DocumentDocx::MIME, 'attachment; filename="'.BoardDecisionLetter::FILENAME.'"');
    }

    /** Vorschau als PDF im Browser (#837): derselbe Text, immer als Entwurf gekennzeichnet, mit Leseprotokoll. */
    public function preview(Request $request, TransitionStudent $student, string $guardian, BoardDecisionLetter $letter): Response
    {
        return $this->respond($request, $student, $guardian, fn (TransitionGuardian $recipient): string => $letter->preview($student, $recipient), 'application/pdf', 'inline; filename="vorschau.pdf"');
    }

    /** @param  callable(TransitionGuardian): string  $render */
    private function respond(Request $request, TransitionStudent $student, string $guardian, callable $render, string $type, string $disposition): Response
    {
        $recipient = $student->guardians()->whereKey($guardian)->firstOrFail();
        // kein Brief an nicht berechtigte Personen (#877)
        abort_if($recipient->authority === GuardianAuthority::None, 404);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        // der Brief trägt die Adresse der Person (#1012, Auflage 2523)
        StudentView::denyHiddenContacts($user, $student, 'board_letter', 'Den Brief erstellt die Administration.');
        try {
            $content = $render($recipient);
        } catch (ValidationException $e) {
            // «zurück» wäre bei erneutem Öffnen der Brief selbst
            throw $e->redirectTo('/verwaltung/einschulungen/'.$student->transition_round_id.'/schulpflege');
        }

        return response($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
