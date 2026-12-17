<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Transition\RoundDataDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Übertrittsdaten einer Einschulung löschen, wenn die Schullaufbahn ruht (#363, Auflage 1251): nur mit
 * transition_rounds.admin und frischem zweitem Faktor (Route), nur mit Bestätigung und erst nach der Frist.
 */
class RoundDataDeletionController extends Controller
{
    public function __invoke(Request $request, TransitionRound $round): RedirectResponse
    {
        abort_unless(RoundDataDeletion::offered(), 404);
        $request->validate(['confirm' => ['accepted']]);
        if (! RoundDataDeletion::due($round)) {
            return back()->withErrors(['round' => 'Die Übertrittsdaten sind noch nicht zum Löschen vorgeschlagen.']);
        }
        $r = RoundDataDeletion::delete($round);
        $message = "Übertrittsdaten gelöscht: {$r['deleted']} Kinder.";
        if ($r['appeal'] > 0) {
            $message .= " Zurückgestellt {$r['appeal']}: Rekurs oder Rekursfrist läuft.";
        }
        if ($r['remote'] > 0) {
            $message .= " Zurückgestellt {$r['remote']}: Dokument beim Signaturdienst noch nicht gelöscht.";
        }

        return redirect()->route('verwaltung.runden.show', $round)->with('status', $message);
    }
}
