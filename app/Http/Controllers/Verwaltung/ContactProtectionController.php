<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\Slots\AppointmentSight;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Vermerk «Kontaktangaben geschützt» je Kind (#841, U121, Auflage 2214): Der Elternzugang zeigt danach niemandem Adresse, Kontakt und
 * Notfallkontakte des Kindes oder Angaben der anderen erziehungsberechtigten Person ({@see ContactProtection}).
 * Ohne Grund; wer und wann steht in Historie (ohne Wert) und Sicherheitsprotokoll (nur IDs). Rechte wie «keine Zustellung» (Route).
 */
class ContactProtectionController extends Controller
{
    public function update(Request $request, TransitionStudent $student): RedirectResponse
    {
        $data = $request->validate(['protected' => ['required', 'boolean']]);
        RoundLock::assertWritable($student->round, 'protected');
        $set = (bool) $data['protected'];
        if (($student->contact_protected_at !== null) !== $set) {
            DB::transaction(function () use ($student, $set): void {
                AppointmentSight::lockForProtection($student->id);
                $student->forceFill(['contact_protected_at' => $set ? now() : null])->save();
            });
            SecurityLog::record('student.contact_protected', Organization::id(), ['student_id' => $student->id, 'set' => $set]);
        }

        return back()->with('status', $set
            ? '«Kontaktangaben geschützt» vermerkt. Der Elternzugang zeigt Adresse, Kontakte, Klassenlehrperson und Gesprächsort ab sofort niemandem mehr, neue Blätter nennen Schule und Klasse nicht.'
            : '«Kontaktangaben geschützt» aufgehoben.');
    }
}
