<?php

namespace App\Statistics;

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
 * (#674, Auflage 1830) und in den Aufgaben der Übersicht.
 *
 * `decisions`: Kinder mit Übertrittsempfehlung (Abteilung im Zuteilungsentscheid 1 erfasst; die provisorische Zuteilung zählt
 * nicht, Auflage 1102), mit erledigtem Zuteilungsentscheid 1, mit Uneinigkeit und davon mit erledigtem Zuteilungsentscheid 2.
 * Bei Uneinigkeit ist der Entscheid 1 mit Abteilung und Erklärung der Eltern erledigt, sonst mit dem Abschluss des Formulars.
 *
 * @phpstan-type TeacherNumbers array{students: int, not_entering: int, to_sign: int, queries: int, data_done: int, checklist: array<string, int>, steps: array<string, int>, decisions: array{recommended: int, first: int, disagreed: int, second: int}}
 */
final class TeacherStatistics
{
    /**
     * @return TeacherNumbers
     */
    public static function for(TransitionClass $class, TransitionFormService $forms, bool $protected = true): array
    {
        return self::of(self::students($class), $forms, $protected);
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
     * @param  bool  $protected  wie {@see TeacherChecklist::of()}
     * @return TeacherNumbers
     */
    public static function of(Collection $all, TransitionFormService $forms, bool $protected = true): array
    {
        $entering = $all->whereNull('not_entering_at');
        $checklist = array_fill_keys(array_keys(TeacherChecklist::ITEMS), 0);
        $steps = array_fill_keys(array_keys(FormSteps::ITEMS), 0);
        $decisions = ['recommended' => 0, 'first' => 0, 'disagreed' => 0, 'second' => 0];
        $queries = 0;
        $dataDone = 0;
        $entering->each(function (TransitionStudent $student) use ($forms, $protected, &$checklist, &$steps, &$decisions, &$queries, &$dataDone): void {
            $done = TeacherChecklist::of($student, $forms, $protected);
            $queries += (int) $done['query'];
            // «nicht einzuteilen» braucht keine Unterschrift, wie in der Erinnerung (Auflage 1240)
            $done['signature'] = $done['signature'] && ! $student->isNotPlaced();
            foreach (array_keys($checklist) as $key) {
                $checklist[$key] += (int) $done[$key];
            }
            foreach (FormSteps::of($student) as $key => $value) {
                $steps[$key] += (int) $value;
            }
            // «Mit den Eltern geprüft» ist freiwillig: Mit dem erledigten Formular ist auch die Prüfung der Daten erledigt (#723)
            $dataDone += (int) ($done['form'] || $student->form?->data_checked_at !== null);
            $first = $student->placementDecisions->firstWhere('stage', 1);
            $disagreed = $first?->parent_consent === ParentConsent::Disagreed->value;
            $decisions['recommended'] += (int) ($first?->division !== null);
            $decisions['first'] += (int) ($done['submitted'] || ($disagreed && $first->division !== null));
            $decisions['disagreed'] += (int) $disagreed;
            $decisions['second'] += (int) ($disagreed && $done['submitted']);
        });

        return [
            'students' => $entering->count(),
            'not_entering' => $all->count() - $entering->count(),
            'to_sign' => $entering->reject(fn (TransitionStudent $s): bool => $s->isNotPlaced())->count(),
            'queries' => $queries,
            'data_done' => $dataDone,
            'checklist' => $checklist,
            'steps' => $steps,
            'decisions' => $decisions,
        ];
    }
}
