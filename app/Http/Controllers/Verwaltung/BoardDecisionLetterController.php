<?php

namespace App\Http\Controllers\Verwaltung;

use App\Documents\DocumentDocx;
use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Transition\Process\BoardDecisionLetter;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Brief «Entscheid der Schulpflege» an eine erziehungsberechtigte Person (#740): als Word, nie gespeichert. Rechte und
 * frischer zweiter Faktor wie bei der Anhörung (Route); eine Person eines anderen Kindes gibt es hier nicht (404).
 */
class BoardDecisionLetterController extends Controller
{
    public function __invoke(TransitionStudent $student, string $guardian, BoardDecisionLetter $letter): Response
    {
        $recipient = $student->guardians()->whereKey($guardian)->firstOrFail();
        try {
            $content = $letter->docx($student, $recipient);
        } catch (ValidationException $e) {
            // «zurück» wäre bei erneutem Öffnen der Brief selbst
            throw $e->redirectTo('/verwaltung/einschulungen/'.$student->transition_round_id.'/schulpflege');
        }

        return response($content, 200, [
            'Content-Type' => DocumentDocx::MIME,
            'Content-Disposition' => 'attachment; filename="'.BoardDecisionLetter::FILENAME.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
