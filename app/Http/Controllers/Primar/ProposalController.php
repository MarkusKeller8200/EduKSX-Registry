<?php

namespace App\Http\Controllers\Primar;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Access\TransitionProposals;
use App\Transition\Manual\ManualEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Leitung einer abgebenden Schulgemeinde schlägt einer erfassten Lehrperson den Zugang über EduKSX-Ident vor (#510 Paket 6e). Immer dieselbe
 * Meldung: Ob schon ein Link oder ein Zugang besteht, sieht nur die Schulverwaltung (Auflage 1537).
 */
class ProposalController extends Controller
{
    public function store(Request $request, TransitionRound $round, string $class, string $teacher): RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        TransitionProposals::propose($user, ManualEntry::delivery($user, $round), $class, $teacher);

        return back()->with('status', 'Zugang vorgeschlagen. Die Sekundarschule prüft den Vorschlag.');
    }
}
