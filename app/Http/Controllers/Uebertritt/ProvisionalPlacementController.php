<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\PlacementDecision;
use App\Models\ProvisionalPlacement;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\Access\TransitionSession;
use App\Transition\ParentConsent;
use App\Transition\Provisional\ProvisionalPlacements;
use App\Transition\ReadLog;
use App\Transition\SchoolModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Seite «Zuteilung» der Klassenlehrperson (#288, #678): provisorische Zuteilung aller Kinder der eigenen Klasse in einer
 * Tabelle (Abteilung, Stufe je Niveaufach aus dem Sek-Modell der Einschulung). Nur die eigene Klasse (BOLA,
 * Auflage 1102); ist der ZE1 schon mit Abteilung erfasst, zeigt die Zeile den Entscheid nur zum Lesen.
 */
class ProvisionalPlacementController extends Controller
{
    public function index(Request $request): Response
    {
        $class = TransitionSession::access($request)->transitionClass();
        $students = $class->students()->entering()->with(['form', 'placementDecisions', 'round', 'transitionClass'])
            ->orderBy('family_name')->orderBy('given_name')->get();
        $proposals = ProvisionalPlacement::query()->whereIn('transition_student_id', $students->pluck('id'))->get()
            ->keyBy('transition_student_id');
        // ZE1-Werte in der Tabelle: Leseprotokoll wie in der Übersicht (Auflage 14)
        ReadLog::placementDecisions('list', $students->pluck('id')->values()->all(), $class->transition_round_id);
        // Geburtsdatum nur, wo zwei Kinder gleich heissen
        $names = $students->countBy(fn (TransitionStudent $s): string => self::name($s));

        return Inertia::render('uebertritt/zuteilung', [
            'class' => ClassController::classProps($class),
            'contact' => RegistrySettings::contact(),
            'school_model' => SchoolModel::fromRound($class->round)->props(),
            'students' => $students->map(fn (TransitionStudent $student): array => [
                'id' => $student->id,
                'name' => self::name($student),
                'born_on' => $names[self::name($student)] > 1 ? $student->born_on->toDateString() : null,
                ...self::placement($student, $proposals->get($student->id)),
            ])->values()->all(),
        ]);
    }

    /** Eine Zeile speichern; Antwort mit dem neuen Stand dieser Zeile, ohne Namen des Kindes (Datensparsamkeit). */
    public function update(Request $request, TransitionStudent $student, ProvisionalPlacements $placements): JsonResponse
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
        $saved = $placements->save($student, $data['division'] ?? null, $levels, (int) $data['lock_version']);

        return response()->json(self::placement($student, $saved));
    }

    /**
     * Stand eines Kindes: «Offen», solange die Abteilung fehlt. Ab dem ZE1 gilt der Entscheid, bei erfasstem ZE2 dessen
     * Abteilung. «ZE2 erforderlich» heisst, dass die Eltern dem ZE1 nicht zugestimmt haben (Auflage 1840).
     *
     * @return array{state: string, editable: bool, division: string, levels: object, lock_version: int}
     */
    private static function placement(TransitionStudent $student, ?ProvisionalPlacement $proposal): array
    {
        $first = $student->placementDecisions->firstWhere('stage', 1);
        $second = $student->placementDecisions->firstWhere('stage', 2);
        $decision = self::decision($first, $second);
        $division = $decision !== null ? $decision->division : $proposal?->division;

        return [
            'state' => match (true) {
                $student->form?->submitted_at !== null => 'completed',
                $decision === null => $division === null ? 'open' : 'provisional',
                $decision === $second => 'second_decided',
                $first?->parent_consent === ParentConsent::Disagreed->value => 'second_required',
                default => 'decided',
            },
            'editable' => ProvisionalPlacements::editable($student, $first),
            'division' => $division ?? '',
            'levels' => (object) (($decision !== null ? $decision->levels : $proposal?->levels) ?? []),
            'lock_version' => $proposal->lock_version ?? 0,
        ];
    }

    /** ZE2, sobald er mit der Erklärung der Eltern erfasst ist, sonst ZE1 mit Abteilung; nie der Entscheid der Schulpflege. */
    private static function decision(?PlacementDecision $first, ?PlacementDecision $second): ?PlacementDecision
    {
        if ($first?->division === null) {
            return null;
        }
        $secondCounts = $first->parent_consent === ParentConsent::Disagreed->value
            && $second?->division !== null && $second->parent_consent !== null;

        return $secondCounts ? $second : $first;
    }

    private static function name(TransitionStudent $student): string
    {
        return $student->given_name.' '.$student->family_name;
    }
}
