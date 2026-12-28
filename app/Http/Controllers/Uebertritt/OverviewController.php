<?php

namespace App\Http\Controllers\Uebertritt;

use App\Demo\DemoMode;
use App\Http\Controllers\Controller;
use App\Models\TransitionClass;
use App\Statistics\TeacherStatistics;
use App\Support\RegistrySettings;
use App\Transition\Access\TransitionSession;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Calendar\TeacherSubscriptions;
use App\Transition\Form\FormSteps;
use App\Transition\Form\TransitionFormService;
use App\Transition\Overview\ScheduleView;
use App\Transition\Overview\TeacherCalendar;
use App\Transition\Overview\TeacherWorkflow;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\ReadLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Überblick der Klassenlehrperson (#564): Statistik, Ablauf, Terminplan und Leitfaden der eigenen Klasse. Die Klasse kommt nur aus
 * dem Link der Sitzung; keine Parameter.
 *
 * @phpstan-import-type TeacherNumbers from TeacherStatistics
 */
class OverviewController extends Controller
{
    public function statistics(Request $request, TransitionFormService $forms): Response
    {
        $class = $this->class($request);
        $own = $this->numbers($request, $class, $forms);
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
        $own = $this->numbers($request, $class, $forms);

        return Inertia::render('uebertritt/ablauf', [
            'round' => $class->round->name,
            'class' => ['name' => $class->name, 'students' => $own['students'], 'not_entering' => $own['not_entering']],
            'tasks' => TeacherWorkflow::tasks($class, $own),
            'steps' => TeacherWorkflow::steps($class),
        ]);
    }

    /** Übertrittskalender: Terminplan mit Gesprächen und freien Fenstern der eigenen Klasse (#564, #676). */
    public function schedule(Request $request): Response
    {
        $class = $this->class($request);
        $link = TransitionSession::access($request)->link();

        return Inertia::render('uebertritt/terminplan', [
            'round' => ['id' => $class->round->id, 'name' => $class->round->name],
            'class' => ['name' => $class->name, 'school' => $class->school->name],
            // Terminfenster gibt es nur mit eingeschaltetem Elternzugang
            'parents' => ParentAccessService::enabled(),
            'entries' => ScheduleView::teacher($class),
            'holidays' => ScheduleView::holidays(),
            'sheet' => ScheduleView::sheet($class->round),
            // eigene Gespräche und freie Fenster (#676)
            ...TeacherCalendar::for($class),
            // Kalenderabo dieses Zugangs (#677); die Adresse nur direkt nach dem Erstellen
            'subscription' => [
                // nur mit Link: Das Abo gälte ohne Anmeldung weiter (#510 Paket 6g)
                'offered' => $link !== null && ! DemoMode::enabled() && ! ScheduleSubscriptionController::testing($request),
                'created_at' => $link === null ? null : TeacherSubscriptions::of($link)?->created_at->toIso8601String(),
                'url' => $request->session()->get(ScheduleSubscriptionController::FLASH),
            ],
        ]);
    }

    /** Leitfaden (#152, #685): Text ohne Personendaten, dazu die Termine der eigenen Einschulung wie im Terminplan. */
    public function guide(Request $request): Response
    {
        $class = $this->class($request);

        return Inertia::render('uebertritt/leitfaden', [
            'round' => $class->round->name,
            'school' => RegistrySettings::schoolContact(),
            'guide_url' => RegistrySettings::guideUrl(),
            'entries' => ScheduleView::teacher($class),
        ]);
    }

    /**
     * Summen aus den Zuteilungsentscheiden: Leseprotokoll wie auf der Klassenliste (Auflage 14).
     *
     * @return TeacherNumbers
     */
    private function numbers(Request $request, TransitionClass $class, TransitionFormService $forms): array
    {
        ReadLog::placementDecisions('list', $class->students()->entering()->pluck('id')->values()->all(), $class->transition_round_id);

        return TeacherStatistics::for($class, $forms, TransitionSession::access($request)->protectedData());
    }

    private function class(Request $request): TransitionClass
    {
        return TransitionSession::access($request)->transitionClass();
    }

    /** @return array<string, mixed> */
    private function props(TransitionClass $class): array
    {
        return ['area' => 'teacher', 'rounds' => [], 'round' => ['id' => $class->round->id, 'name' => $class->round->name]];
    }
}
