<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Transition\Closing\DataTransfers;
use Illuminate\Http\RedirectResponse;

/** «Datenübernahme bestätigen» und zurücknehmen (#645), mit den Rechten der Seite «Abschluss und Datenübernahme». */
class DataTransferController extends Controller
{
    public function confirm(TransitionRound $round): RedirectResponse
    {
        DataTransfers::confirm($round);

        return back()->with('status', 'Datenübernahme bestätigt.');
    }

    public function revoke(TransitionRound $round): RedirectResponse
    {
        DataTransfers::revoke($round);

        return back()->with('status', 'Bestätigung zurückgenommen.');
    }
}
