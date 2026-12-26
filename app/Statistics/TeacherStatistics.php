<?php

namespace App\Statistics;

use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Signature\OnsiteSignatures;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\FormSteps;
use App\Transition\Form\TransitionFormService;

/**
 * Zahlen der Klassenlehrperson (#564, Auflage 1566): nur Summen der eigenen Klasse aus den Ja/Nein-Ständen, welche die
 * Klassenliste je Kind zeigt ({@see TeacherChecklist}, {@see FormSteps}). Unterschrift ohne Rückseite, nichts zur
 * Sonderpädagogik, keine Prozentwerte.
 */
final class TeacherStatistics
{
    /**
     * @return array{students: int, not_entering: int, queries: int, checklist: array<string, int>, steps: array<string, int>}
     */
    public static function for(TransitionClass $class, TransitionFormService $forms): array
    {
        $all = $class->students()->with(['form', 'placementDecisions', 'signatureRequests', 'guardians',
            'onsiteSignatures' => fn ($query) => $query->select(OnsiteSignatures::LIST_COLUMNS)])->get();
        $entering = $all->whereNull('not_entering_at');
        $checklist = array_fill_keys(array_keys(TeacherChecklist::ITEMS), 0);
        $steps = array_fill_keys(array_keys(FormSteps::ITEMS), 0);
        $queries = 0;
        $entering->each(function (TransitionStudent $student) use ($class, $forms, &$checklist, &$steps, &$queries): void {
            $student->setRelation('transitionClass', $class);
            $done = TeacherChecklist::of($student, $forms);
            $queries += (int) $done['query'];
            foreach (array_keys($checklist) as $key) {
                $checklist[$key] += (int) $done[$key];
            }
            foreach (FormSteps::of($student) as $key => $value) {
                $steps[$key] += (int) $value;
            }
        });

        return [
            'students' => $entering->count(),
            'not_entering' => $all->count() - $entering->count(),
            'queries' => $queries,
            'checklist' => $checklist,
            'steps' => $steps,
        ];
    }
}
