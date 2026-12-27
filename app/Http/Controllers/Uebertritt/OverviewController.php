<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionClass;
use App\Statistics\TeacherStatistics;
use App\Transition\Access\TransitionSession;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\FormSteps;
use App\Transition\Form\TransitionFormService;
use App\Transition\Overview\ScheduleView;
use App\Transition\Overview\TeacherWorkflow;
use App\Transition\ReadLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Überblick der Klassenlehrperson (#564): Statistik, Ablauf und Terminplan der eigenen Klasse. Die Klasse kommt nur aus
 * dem Link der Sitzung; keine Parameter.
 */
class OverviewController extends Controller
{
    public function statistics(Request $request, TransitionFormService $forms): Response
    {
        $class = $this->class($request);
        $own = $this->numbers($class, $forms);
        $sums = fn (array $labels, array $values): array => array_map(
            fn (string $key, string $label): array => ['label' => $label, 'value' => $values[$key]], array_keys($labels), $labels);

        return Inertia::render('ueberblick/statistik', [
            ...$this->props($class),
            'note' => 'Summen Ihrer Klasse aus den Angaben der Übersicht.',
            'tables' => [
                ['caption' => 'Kinder der Klasse', 'rows' => [
                    ['label' => 'Kinder', 'value' => $own['students']],
                    ['label' => 'Treten nicht in die Sekundarschule ein', 'value' => $own['not_entering']],
                    ['label' => 'Rückfragen der Verwaltung', 'value' => $own['queries']],
                ]],
                ['caption' => 'Checkliste: erledigte Kinder', 'rows' => $sums(TeacherChecklist::ITEMS, $own['checklist'])],
                ['caption' => 'Schritte im Formular: erledigte Kinder', 'rows' => $sums(FormSteps::ITEMS, $own['steps'])],
            ],
        ]);
    }

    public function workflow(Request $request, TransitionFormService $forms): Response
    {
        $class = $this->class($request);
        $own = $this->numbers($class, $forms);

        return Inertia::render('uebertritt/ablauf', [
            'round' => ['name' => $class->round->name, 'closed' => $class->round->isClosed()],
            'class' => ['name' => $class->name, 'students' => $own['students']],
            'tasks' => TeacherWorkflow::tasks($class, $own),
            'steps' => TeacherWorkflow::steps($class),
        ]);
    }

    public function schedule(Request $request): Response
    {
        $class = $this->class($request);

        return Inertia::render('ueberblick/terminplan', [
            ...$this->props($class),
            'entries' => ScheduleView::teacher($class),
            'holidays' => ScheduleView::holidays(),
            'sheet' => ScheduleView::sheet($class->round),
            'edit_url' => null,
        ]);
    }

    /**
     * Summen aus den Zuteilungsentscheiden: Leseprotokoll wie auf der Klassenliste (Auflage 14).
     *
     * @return array{students: int, not_entering: int, queries: int, checklist: array<string, int>, steps: array<string, int>, decisions: array{recommended: int, first: int, disagreed: int, second: int}}
     */
    private function numbers(TransitionClass $class, TransitionFormService $forms): array
    {
        ReadLog::placementDecisions('list', $class->students()->entering()->pluck('id')->values()->all(), $class->transition_round_id);

        return TeacherStatistics::for($class, $forms);
    }

    private function class(Request $request): TransitionClass
    {
        return TransitionSession::link($request)->transitionClass;
    }

    /** @return array<string, mixed> */
    private function props(TransitionClass $class): array
    {
        return ['area' => 'teacher', 'rounds' => [], 'round' => ['id' => $class->round->id, 'name' => $class->round->name]];
    }
}
