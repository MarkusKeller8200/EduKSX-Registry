<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionClass;
use App\Statistics\TeacherStatistics;
use App\Transition\Access\TransitionSession;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Form\FormSteps;
use App\Transition\Form\TransitionFormService;
use App\Transition\Overview\OwnWorkflow;
use App\Transition\Overview\ScheduleView;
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
        $own = TeacherStatistics::for($class, $forms);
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

        return Inertia::render('ueberblick/ablauf', [
            ...$this->props($class),
            'steps' => OwnWorkflow::teacher(ScheduleView::teacher($class), TeacherStatistics::for($class, $forms)),
        ]);
    }

    public function schedule(Request $request): Response
    {
        $class = $this->class($request);

        return Inertia::render('ueberblick/terminplan', [
            ...$this->props($class),
            'entries' => ScheduleView::teacher($class),
            'holidays' => ScheduleView::holidays(),
            'edit_url' => null,
        ]);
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
