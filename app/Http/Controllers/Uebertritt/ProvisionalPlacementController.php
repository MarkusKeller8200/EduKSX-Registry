<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\ProvisionalPlacement;
use App\Models\TransitionStudent;
use App\Transition\Access\TransitionSession;
use App\Transition\Provisional\ProvisionalPlacements;
use App\Transition\ReadLog;
use App\Transition\SchoolModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Seite «Zuteilung» der Klassenlehrperson (#288, Paket L2): provisorische Zuteilung aller Kinder der eigenen Klasse in
 * einer Tabelle (Abteilung, Stufe je Niveaufach aus dem Sek-Modell der Einschulung). Nur die eigene Klasse (BOLA,
 * Auflage 1102); ist der ZE1 schon mit Abteilung erfasst, zeigt die Zeile ihn nur zum Lesen.
 */
class ProvisionalPlacementController extends Controller
{
    public function index(Request $request): Response
    {
        $class = TransitionSession::link($request)->transitionClass;
        $students = $class->students()->entering()->with(['form', 'placementDecisions', 'round', 'transitionClass'])
            ->orderBy('family_name')->orderBy('given_name')->get();
        $proposals = ProvisionalPlacement::query()->whereIn('transition_student_id', $students->pluck('id'))->get()
            ->keyBy('transition_student_id');
        // ZE1-Werte in der Tabelle: Leseprotokoll wie in der Übersicht (Auflage 14)
        ReadLog::placementDecisions('list', $students->pluck('id')->values()->all(), $class->transition_round_id);

        return Inertia::render('uebertritt/zuteilung', [
            'class' => ['name' => $class->name, 'school' => $class->school->name],
            'school_model' => SchoolModel::fromRound($class->round)->props(),
            'students' => $students->map(function (TransitionStudent $student) use ($proposals): array {
                $first = $student->placementDecisions->firstWhere('stage', 1);
                $decided = ($first?->division ?? null) !== null;
                $proposal = $proposals->get($student->id);

                return [
                    'id' => $student->id,
                    'family_name' => $student->family_name,
                    'given_name' => $student->given_name,
                    // erfasster ZE1 (nur lesen) bzw. provisorischer Vorschlag
                    'source' => $decided ? 'ze1' : ($proposal !== null ? 'proposal' : 'none'),
                    'editable' => ProvisionalPlacements::editable($student, $first),
                    'division' => $decided ? $first->division : ($proposal->division ?? ''),
                    'levels' => (object) ($decided ? ($first->levels ?? []) : ($proposal->levels ?? [])),
                    'lock_version' => $proposal->lock_version ?? 0,
                ];
            })->values()->all(),
        ]);
    }

    public function update(Request $request, TransitionStudent $student, ProvisionalPlacements $placements): RedirectResponse
    {
        StudentController::authorizeStudent($request, $student);
        $data = $request->validate([
            'division' => ['nullable', 'string', 'max:10'],
            'levels' => ['nullable', 'array'],
            'levels.*' => ['nullable', 'string', 'max:10'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ]);
        /** @var array<string, string|null> $levels */
        $levels = (array) ($data['levels'] ?? []);
        $placements->save($student, $data['division'] ?? null, $levels, (int) $data['lock_version']);

        // ohne Namen des Kindes (Datensparsamkeit)
        return back()->with('status', 'Zuteilung gespeichert.');
    }
}
