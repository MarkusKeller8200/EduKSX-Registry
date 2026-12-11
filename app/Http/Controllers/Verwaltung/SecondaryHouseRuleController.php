<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\SecondarySchoolHouse;
use App\Models\SendingSchool;
use App\Models\TransitionRound;
use App\Transition\ClassAssignment\SecondaryHouseRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Regel «Primarschulhaus → Sek-Schulhaus» je Einschulung (#223, Kontrollpunkt 1.5): Seite unter Klasseneinteilung,
 * gleiche Rechte wie die Einteilung (class_assignments.write und placement_decisions.read_sensitive, Route). Keine
 * Personendaten: nur Schulhäuser.
 */
class SecondaryHouseRuleController extends Controller
{
    public function index(TransitionRound $round): Response
    {
        $rules = SecondaryHouseRules::map($round);

        return Inertia::render('verwaltung/runden/schulhaus-regeln', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value],
            'schools' => SecondaryHouseRules::schools($round)->map(fn (SendingSchool $school): array => [
                'id' => $school->id,
                'name' => $school->name,
                'municipality' => $school->municipality->name,
                'house_id' => $rules[$school->id] ?? null,
            ])->values()->all(),
            'houses' => SecondarySchoolHouse::query()->ordered()->get()->map(fn (SecondarySchoolHouse $house): array => [
                'id' => $house->id,
                'name' => $house->name,
                'archived' => $house->archived_at !== null,
            ])->values()->all(),
        ]);
    }

    public function update(Request $request, TransitionRound $round, SecondaryHouseRules $service): RedirectResponse
    {
        $data = $request->validate([
            'rules' => ['present', 'array', 'max:500'],
            'rules.*' => ['nullable', 'uuid'],
        ]);
        $rules = [];
        foreach ((array) $data['rules'] as $key => $value) {
            if (! is_string($key) || preg_match('/^[0-9a-f-]{36}$/', $key) !== 1) {
                return back()->withErrors(['rules' => 'Ungültige Angaben.']);
            }
            $rules[$key] = is_string($value) ? $value : null;
        }
        $changed = $service->save($round, $rules);

        return back()->with('status', $changed === 0 ? 'Keine Änderung.' : ($changed === 1 ? '1 Regel geändert.' : $changed.' Regeln geändert.'));
    }
}
