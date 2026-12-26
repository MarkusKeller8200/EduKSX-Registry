<?php

namespace App\Statistics;

use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Signature\OnsiteSignatures;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\FormSteps;
use App\Transition\Form\TransitionFormService;
use Illuminate\Database\Eloquent\Collection;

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
        $all = $class->students()->with(['form', 'placementDecisions', 'signatureRequests',
            'onsiteSignatures' => fn ($query) => $query->select(OnsiteSignatures::LIST_COLUMNS)])->get();
        // Erziehungsberechtigte nur, wo vor Ort unterschrieben wurde; sonst ist ohnehin nichts vollständig
        [$signed, $unsigned] = $all->partition(fn (TransitionStudent $s): bool => $s->onsiteSignatures->isNotEmpty());
        $signed->load('guardians');
        $unsigned->each(fn (TransitionStudent $s) => $s->setRelation('guardians', new Collection));
        $entering = $all->whereNull('not_entering_at');
        $checklist = array_fill_keys(array_keys(TeacherChecklist::ITEMS), 0);
        $steps = array_fill_keys(array_keys(FormSteps::ITEMS), 0);
        $queries = 0;
        $entering->each(function (TransitionStudent $student) use ($class, $forms, &$checklist, &$steps, &$queries): void {
            $student->setRelation('transitionClass', $class);
            $student->setRelation('round', $class->round);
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
