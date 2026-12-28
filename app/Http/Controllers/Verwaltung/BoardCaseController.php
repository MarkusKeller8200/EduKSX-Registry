<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Process\BoardCases;
use App\Transition\SchoolModel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Schulpflege und Rekurse einer Einschulung (#706, U92): Verfahrensverlauf je Kind. Recht
 * placement_decisions.read_sensitive (Route), mit Leseprotokoll; Erfassen und alles zur Anhörung nur mit
 * placement_decisions.board_write (Auflage 639). Gespeichert wird über BoardDecisionController und BoardHearingController.
 */
class BoardCaseController extends Controller
{
    public function index(Request $request, TransitionRound $round): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        $sight = HouseScope::sight($user, 'placement_decisions.read_sensitive');
        $write = AccountRights::granted($user, 'placement_decisions.board_write');

        return Inertia::render('verwaltung/runden/schulpflege', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->get()
                ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            'cases' => BoardCases::forRound($round, $sight, $write),
            'can_write' => $write,
            'places' => $write ? BoardCases::places($round, $sight) : [],
            // Sek-Modell der Einschulung (#124): Abteilungen, Niveaufächer und Stufen für die Auswahl
            'school_model' => SchoolModel::fromRound($round)->props(),
        ]);
    }
}
