<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Transition\Access\TransitionSession;
use App\Transition\Form\DocumentPath;
use App\Transition\Process\ParentDecisionMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * PDF des Zuteilungsentscheids auf Wunsch der Eltern per E-Mail (#205, Paket Z6, Entscheid D6): Vermerk erfassen bzw.
 * zurücknehmen und senden – nur Kinder der eigenen Klasse (BOLA wie das Formular), nur wenn die Funktion eingeschaltet
 * ist (sonst 404). Senden antwortet mit JSON: das Passwort erscheint nur in dieser Antwort (nicht in Sitzung,
 * Flash-Meldung oder Browser-Historie) und wird nirgends gespeichert.
 */
class ParentMailController extends Controller
{
    public function __construct(private readonly ParentDecisionMail $mail) {}

    public function store(Request $request, TransitionStudent $student, string $document): RedirectResponse
    {
        $student = $this->authorize($request, $student);
        $this->mail->request($student, TransitionSession::access($request), DocumentPath::document($document));

        return back()->with('status', 'Wunsch der Eltern vermerkt.');
    }

    public function destroy(Request $request, TransitionStudent $student, string $document): RedirectResponse
    {
        $student = $this->authorize($request, $student);
        $this->mail->withdraw($student, DocumentPath::document($document));

        return back()->with('status', 'Vermerk gelöscht.');
    }

    public function send(Request $request, TransitionStudent $student, string $document): JsonResponse
    {
        $student = $this->authorize($request, $student);
        $data = $request->validate([
            'recipients' => ['required', 'array', 'min:1', 'max:2'],
            'recipients.*' => ['required', 'uuid'],
        ]);
        /** @var list<string> $ids */
        $ids = array_values(array_map('strval', (array) $data['recipients']));
        $result = $this->mail->send($student, DocumentPath::document($document), $ids);

        return response()->json($result, $result['sent'] > 0 ? 200 : 502)
            ->header('Cache-Control', 'no-store, private');
    }

    private function authorize(Request $request, TransitionStudent $student): TransitionStudent
    {
        abort_unless(ParentDecisionMail::enabled(), 404);
        StudentController::authorizeStudent($request, $student);
        $student->load(['guardians', 'placementDecisions', 'municipality', 'transitionClass.school', 'transitionClass.teachers']);

        return $student;
    }
}
