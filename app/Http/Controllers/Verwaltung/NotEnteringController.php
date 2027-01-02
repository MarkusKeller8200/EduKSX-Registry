<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\DeliveredStudent;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Process\NotEnteringService;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Kind als «nicht eintretend» markieren (#67, U31, Plan P6): Recht transition_students.mark_not_entering (admin,
 * school_head), frischer zweiter Faktor (Route), ausdrückliche Bestätigung (Feld confirm). Nicht rückgängig zu machen:
 * löscht K2–K5 sofort (NotEnteringService). Kein Grund wird erfragt oder gespeichert (Auflagen 93, 194).
 */
class NotEnteringController extends Controller
{
    public function store(Request $request, TransitionStudent $student, NotEnteringService $service): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], [
            'confirm.accepted' => 'Bitte bestätigen, dass das Kind nicht in die Sekundarschule eintritt und die Angaben endgültig gelöscht werden.',
        ]);
        if ($student->not_entering_at !== null) {
            return back()->with('status', 'Das Kind ist bereits als nicht eintretend markiert.');
        }
        try {
            $result = $service->mark($student);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['not_entering' => $e->getMessage()]);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['not_entering' => 'Die Angaben zum Kind wurden gerade geändert. Bitte die Seite neu laden und erneut versuchen.']);
        }

        $user = $request->user();
        $message = 'Als nicht eintretend markiert. Erweiterte Personalien, Eltern, AHV-Nummer und Beilage «Fördermassnahmen» sind gelöscht.'
            .(DeliveredStudent::query()->where('transition_student_id', $student->id)->exists() ? ' Die Liste der Primarschule bleibt bis zum Abschluss ihrer Lieferung.' : '');
        // Anzahlen schliessen die Rückseite ein: ohne Recht für die Rückseite weder ob noch wie viele, nur ein fester
        // Hinweis (Z7, #202, Auflage 632)
        if (! $user instanceof User || ! HouseScope::granted($user, $student, 'transition_students.read_special_needs')) {
            $message .= ' Allfällige laufende digitale Unterschriften sind abgebrochen und signierte Dokumente gelöscht.';
        } else {
            if ($result['signatures_withdrawn'] > 0) {
                $message .= ' Laufende digitale Unterschriften abgebrochen: '.$result['signatures_withdrawn'].'.';
            }
            if ($result['signed_documents'] > 0) {
                $message .= ' Signierte Dokumente gelöscht: '.$result['signed_documents'].'.';
            }
        }

        return redirect()->route('verwaltung.kinder.show', $student)->with('status', $message);
    }
}
