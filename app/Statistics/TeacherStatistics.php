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
     * @return array{students: int, not_entering: int, to_sign: int, queries: int, checklist: array<string, int>, steps: array<string, int>}
     */
    public static function for(TransitionClass $class, TransitionFormService $forms): array
    {
        return self::of(self::students($class), $forms);
    }

    /**
     * Alle Kinder der Klasse mit den Relationen, welche {@see TeacherChecklist} und {@see FormSteps} brauchen.
     *
     * @return Collection<int, TransitionStudent>
     */
    public static function students(TransitionClass $class): Collection
    {
        $all = $class->students()->with(['form', 'placementDecisions', 'signatureRequests',
            'onsiteSignatures' => fn ($query) => $query->select(OnsiteSignatures::LIST_COLUMNS)])
            ->orderBy('family_name')->orderBy('given_name')->get();
        // Erziehungsberechtigte nur, wo vor Ort unterschrieben wurde; sonst ist ohnehin nichts vollständig
        [$signed, $unsigned] = $all->partition(fn (TransitionStudent $s): bool => $s->onsiteSignatures->isNotEmpty());
        $signed->load('guardians');
        $unsigned->each(fn (TransitionStudent $s) => $s->setRelation('guardians', new Collection));
        $all->each(function (TransitionStudent $student) use ($class): void {
            $student->setRelation('transitionClass', $class);
            $student->setRelation('round', $class->round);
        });

        return $all;
    }

    /**
     * @param  Collection<int, TransitionStudent>  $all
     * @return array{students: int, not_entering: int, to_sign: int, queries: int, checklist: array<string, int>, steps: array<string, int>}
     */
    public static function of(Collection $all, TransitionFormService $forms): array
    {
        $entering = $all->whereNull('not_entering_at');
        $checklist = array_fill_keys(array_keys(TeacherChecklist::ITEMS), 0);
        $steps = array_fill_keys(array_keys(FormSteps::ITEMS), 0);
        $queries = 0;
        $entering->each(function (TransitionStudent $student) use ($forms, &$checklist, &$steps, &$queries): void {
            $done = TeacherChecklist::of($student, $forms);
            $queries += (int) $done['query'];
            // «nicht einzuteilen» braucht keine Unterschrift, wie in der Erinnerung (Auflage 1240)
            $done['signature'] = $done['signature'] && ! $student->isNotPlaced();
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
            'to_sign' => $entering->reject(fn (TransitionStudent $s): bool => $s->isNotPlaced())->count(),
            'queries' => $queries,
            'checklist' => $checklist,
            'steps' => $steps,
        ];
    }
}
