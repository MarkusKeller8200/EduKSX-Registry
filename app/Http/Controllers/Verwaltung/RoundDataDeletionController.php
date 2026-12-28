<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Transition\RoundDataDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Übertrittsdaten einer Einschulung löschen, wenn die Schullaufbahn ruht (#363, Auflage 1251): nur mit
 * transition_rounds.admin und frischem zweitem Faktor (Route), nur mit Bestätigung samt Archiv-Vermerk (Auflage 1253),
 * nur bei abgeschlossener Einschulung und erst nach der Frist.
 */
class RoundDataDeletionController extends Controller
{
    public function __invoke(Request $request, TransitionRound $round): RedirectResponse
    {
        abort_unless(RoundDataDeletion::offered(), 404);
        // Bestätigung und Archiv-Vermerk (Auflage 1253, wie 977): Daten liegen in der Schulverwaltungsanwendung
        $request->validate(['confirm' => ['accepted'], 'archived' => ['accepted']], [
            'archived.accepted' => 'Bitte bestätigen, dass die Daten in die Schulverwaltungsanwendung übernommen sind.',
        ]);
        if (! $round->isClosed()) {
            return back()->withErrors(['round' => 'Die Einschulung ist nicht abgeschlossen.']);
        }
        if (! RoundDataDeletion::due($round)) {
            return back()->withErrors(['round' => 'Die Übertrittsdaten sind noch nicht zum Löschen vorgeschlagen.']);
        }
        $r = RoundDataDeletion::delete($round);
        $message = "Übertrittsdaten gelöscht: {$r['deleted']} Kinder.";
        if ($r['deferred'] > 0) {
            // ohne Grund je Kind: auch eine eingeschränkte Bearbeitung zählt mit (#506)
            $message .= " Zurückgestellt {$r['deferred']}: Ein Verfahren oder eine Rekursfrist läuft, ein Dokument ist beim Signaturdienst noch nicht gelöscht oder es gilt eine andere Sperre.";
        }
        if ($r['failed'] > 0) {
            $message .= " Nicht gelöscht wegen eines Fehlers: {$r['failed']}. Bitte erneut versuchen.";
        }

        return redirect()->route('verwaltung.runden.show', $round)->with('status', $message);
    }
}
