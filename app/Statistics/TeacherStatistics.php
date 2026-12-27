<?php

namespace App\Statistics;

use App\Models\ProvisionalPlacement;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Signature\OnsiteSignatures;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\FormSteps;
use App\Transition\Form\TransitionFormService;
use App\Transition\ParentConsent;
use Illuminate\Database\Eloquent\Collection;

/**
 * Zahlen der Klassenlehrperson (#564, Auflage 1566): nur Summen der eigenen Klasse aus den Ja/Nein-Ständen, welche die
 * Klassenliste je Kind zeigt ({@see TeacherChecklist}, {@see FormSteps}). Unterschrift ohne Rückseite, nichts zur
 * Sonderpädagogik, keine Prozentwerte. Die Zahlen zu den Zuteilungsentscheiden stehen nur im Ablauf der Klassenlehrperson
 * (#674, Auflage 1830).
 */
final class TeacherStatistics
{
    /**
     * `decisions`: Kinder mit Übertrittsempfehlung (voraussichtliche Zuteilung oder schon Abteilung im Zuteilungsentscheid 1),
     * mit erledigtem Zuteilungsentscheid 1, mit Uneinigkeit und davon mit erledigtem Zuteilungsentscheid 2. Bei Uneinigkeit
     * ist der Entscheid 1 mit der Erklärung der Eltern erledigt, sonst mit dem Abschluss des Formulars.
     *
     * @return array{students: int, not_entering: int, queries: int, checklist: array<string, int>, steps: array<string, int>, decisions: array{recommended: int, first: int, disagreed: int, second: int}}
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
        $decisions = ['recommended' => 0, 'first' => 0, 'disagreed' => 0, 'second' => 0];
        $provisional = ProvisionalPlacement::query()->whereIn('transition_student_id', $entering->modelKeys())
            ->whereNotNull('division')->pluck('transition_student_id')->flip();
        $queries = 0;
        $entering->each(function (TransitionStudent $student) use ($class, $forms, $provisional, &$checklist, &$steps, &$decisions, &$queries): void {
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
            $first = $student->placementDecisions->firstWhere('stage', 1);
            $disagreed = $first?->parent_consent === ParentConsent::Disagreed->value;
            $decisions['recommended'] += (int) ($first?->division !== null || $provisional->has($student->id));
            $decisions['first'] += (int) ($done['submitted'] || ($disagreed && $first->division !== null));
            $decisions['disagreed'] += (int) $disagreed;
            $decisions['second'] += (int) ($disagreed && $done['submitted']);
        });

        return [
            'students' => $entering->count(),
            'not_entering' => $all->count() - $entering->count(),
            'queries' => $queries,
            'checklist' => $checklist,
            'steps' => $steps,
            'decisions' => $decisions,
        ];
    }
}
