<?php

namespace App\Http\Controllers\Primar;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Access\TransitionDepartures;
use App\Transition\Manual\ManualEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Leitung einer abgebenden Schulgemeinde meldet den Austritt einer Lehrperson (#1045). Immer dieselbe Meldung (Auflage 2655). */
class DepartureController extends Controller
{
    public function store(Request $request, TransitionRound $round, string $teacher): RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        TransitionDepartures::report($user, ManualEntry::delivery($user, $round), $teacher);

        return back()->with('status', TransitionDepartures::REPORTED);
    }
}
