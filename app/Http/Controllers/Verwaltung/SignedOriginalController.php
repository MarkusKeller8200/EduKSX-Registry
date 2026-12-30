<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\SignedOriginal;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Signature\SignedOriginals;
use App\Support\Organization;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\ReadLog;
use App\Transition\Scan\PaperScans;
use App\Transition\StudentView;
use Carbon\CarbonImmutable;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Unterschriebene Blätter eines Kindes im Original (#833, Auflagen 2436, 2438, 2439): ansehen mit dem Recht des Dokuments und
 * Leseprotokoll, ersetzte einzeln löschen. Nur in der Verwaltung; Lehrpersonen und Eltern sehen nie eine ersetzte Fassung.
 */
class SignedOriginalController extends Controller
{
    public function view(Request $request, TransitionStudent $student, string $original): HttpResponse
    {
        $sheet = $this->find($request, $student, $original);
        /** @var User $user */
        $user = $request->user();
        // zeigt die Kontaktangaben (#999, Auflage 2521)
        abort_if(StudentView::sheetHidden($user, $student, $sheet->document), 403);
        AccountRights::authorizeStudent($user, 'transition_students.read_personal', $student->id);
        if ($sheet->document === DocumentCodes::FORM) {
            AccountRights::authorizeSignedForm($user, $student->id);
        }
        $sheet->document === DocumentCodes::SPECIAL_NEEDS
            ? ReadLog::specialNeeds('pdf', [$student->id], $student->transition_round_id)
            : ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);
        SecurityLog::record('signed_originals.read', Organization::id(), [
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'document' => $sheet->document,
            'version' => $sheet->version,
        ]);

        return FormPdf::download(SignedOriginal::query()->findOrFail($sheet->id)->pdf(), FormPdf::fileName('unterschrieben-'.$sheet->document.'-fassung-'.$sheet->version, $student));
    }

    public function destroy(Request $request, TransitionStudent $student, string $original): RedirectResponse
    {
        $sheet = $this->find($request, $student, $original);
        // ein geltendes Blatt fällt nur mit dem Wiederöffnen weg
        abort_if($sheet->superseded_at === null, 404);
        // dieselben Sperren wie beim Löschen nach Frist (Auflage 2437); die Meldung nennt den Grund nicht
        $now = CarbonImmutable::now();
        if (Holds::appealPending($student->id, $now) || RestrictionHold::pending(RestrictionHold::STUDENTS, $student->id, $now, $sheet->delete_after)) {
            throw ValidationException::withMessages(['sheet' => 'Dieses Blatt lässt sich zurzeit nicht löschen, weil die Angaben zu diesem Kind vorerst erhalten bleiben müssen.']);
        }
        SignedOriginals::discard($sheet, $student);

        return back()->with('status', 'Ersetztes Blatt gelöscht. Kopien auf Papier oder im Escola-Dossier löscht die Schule selbst.');
    }

    private function find(Request $request, TransitionStudent $student, string $original): SignedOriginal
    {
        $sheet = SignedOriginal::query()->withoutContent()->where('transition_student_id', $student->id)->find($original) ?? abort(404);
        $user = $request->user();
        abort_unless($user instanceof User && PaperScans::mayView($user, $student, $sheet->document), 404);

        return $sheet;
    }
}
