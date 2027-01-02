<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Form\FormPdf;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Handover\HandoverSheets;
use App\Transition\RoundLock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Einwilligung beim Übertritt (#1081, UT13) im Sekretariat: Antwort ab dem unterschriebenen Blatt, jederzeit auch ein Widerruf. Rechte wie die
 * übrigen Angaben der Erziehungsberechtigten (Route). Das Blatt «Weitere Angaben» gibt es hier nicht.
 */
final class HandoverConsentController extends Controller
{
    public function update(Request $request, TransitionStudent $student, int $position): RedirectResponse
    {
        $consent = HandoverConsent::validated($request);
        if ($consent) {
            RoundLock::assertWritable($student->round, 'consent');   // ein Widerruf gilt auch nach dem Abschluss der Einschulung
        }
        abort_if($student->not_entering_at !== null, 404);
        $erased = HandoverConsent::answer(self::guardian($student, $position), $consent);

        return back()->with('status', HandoverConsent::message($student, $consent, $erased));
    }

    public function sheet(Request $request, TransitionStudent $student, HandoverSheets $sheets): Response
    {
        abort_if($student->not_entering_at !== null, 404);
        // ohne Angabe die erste Person, die ein Blatt erhält
        $position = FormPdf::guardianPosition($request, $student) ?? collect(HandoverConsent::props($student)['persons'])->firstWhere('printable', true)['position'] ?? null;
        abort_if($position === null, 404);

        return FormPdf::download($sheets->consent($student, self::guardian($student, $position)), FormPdf::fileName('uebertritt-einwilligung-person-'.$position));
    }

    private static function guardian(TransitionStudent $student, int $position): TransitionGuardian
    {
        return TransitionGuardian::query()->where('transition_student_id', $student->id)->where('position', $position)->firstOrFail();
    }
}
