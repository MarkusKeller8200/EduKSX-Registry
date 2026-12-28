<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\User;
use App\Statistics\StatisticsArchive;
use App\Transition\Assistant\Assistant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assistent «Ablauf» je Einschulung (#110, Plan P1): Schritte mit berechnetem Stand, Stelle, Frist und Link auf die
 * bestehende Funktion. Nur Zahlen, keine Kindernamen (E8); speichert nichts. Recht transition_rounds.read.
 */
class AssistantController extends Controller
{
    public function show(Request $request, TransitionRound $round, Assistant $assistant): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        // Nach der Löschung zählte der Ablauf nur noch die zurückgestellten Kinder und verriete sie so (#669, Auflage 2151)
        $archived = StatisticsArchive::exists($round);
        $steps = $archived ? [] : $assistant->steps($assistant->snapshot($round, $user));

        return Inertia::render('verwaltung/runden/ablauf', [
            'round' => [
                'id' => $round->id,
                'name' => $round->name,
                'status' => $round->status->value,
                'status_label' => $round->statusLabel(),
            ],
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->get()
                ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            'archived' => $archived,
            'steps' => $steps,
            'offices' => array_values(array_unique(array_column($steps, 'office'))),
        ]);
    }
}
