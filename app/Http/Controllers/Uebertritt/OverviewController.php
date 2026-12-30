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
 *
 * @phpstan-type Item array{key: string, label: string, done: int, total: int, href: string|null}
 */
class OverviewController extends Controller
{
    public function statistics(Request $request, TransitionFormService $forms): Response
    {
        $class = $this->class($request);
        $own = $this->numbers($request, $class, $forms);
        $summary = self::summary($own);
        $rows = fn (array $items): array => array_map(fn (array $item): array => [
            'label' => $item['label'], 'value' => $item['total'] === 0 ? 'Nichts nötig' : $item['done'].' von '.$item['total'], 'href' => $item['href'],
        ], $items);
        $overview = '/uebertritt/uebersicht';

        return Inertia::render('ueberblick/statistik', [
            ...$this->props($class),
            'note' => 'Summen Ihrer Klasse aus den Angaben der Übersicht.',
            'class' => ['name' => $class->name, 'school' => $class->school->name, 'round' => $class->round->name],
            'progress' => $summary,
            'tables' => [
                ['caption' => 'Lernende der Klasse', 'rows' => [
                    ['label' => 'Lernende', 'value' => $own['students'], 'href' => $overview.'#filter=eintretend'],
                    ['label' => 'Treten nicht in die Sekundarschule ein', 'value' => $own['not_entering'], 'href' => $overview.'#filter=ohne_eintritt'],
                    ['label' => 'Rückfragen der Verwaltung', 'value' => $own['queries'], 'href' => $overview.'#filter=rueckfrage'],
                ]],
                ['caption' => 'Checkliste: erledigt', 'rows' => $rows($summary['checklist'])],
                ['caption' => 'Schritte im Formular: erledigt', 'rows' => $rows($summary['steps'])],
            ],
        ]);
    }

    /**
     * Fortschritt der Klasse (#915): je Schritt die Summe und der Link auf die offenen Kinder der Übersicht, ohne offene auf alle eintretenden.
     * «Zuteilung» ohne Link: Eine Liste nach Zuteilungsentscheid gibt es bewusst nicht (Auflagen 601, 1830).
     *
     * @param  TeacherNumbers  $own
     * @return array{students: int, not_entering: int, queries: int, checklist: list<Item>, steps: list<Item>}
     */
    private static function summary(array $own): array
    {
        $students = $own['students'];
        $item = fn (string $key, string $label, int $done, int $total, ?string $filter): array => [
            'key' => $key, 'label' => $label, 'done' => $done, 'total' => $total,
            'href' => $filter === null ? null : '/uebertritt/uebersicht#filter='.($done < $total ? $filter : 'eintretend'),
        ];
        $labels = TeacherChecklist::ITEMS;

        return [
            'students' => $students,
            'not_entering' => $own['not_entering'],
            'queries' => $own['queries'],
            'checklist' => [
                $item('conversation', $labels['conversation'], $own['checklist']['conversation'], $students, 'gespraech'),
                $item('form', $labels['form'], $own['checklist']['form'], $students, 'formular'),
                $item('signature', $labels['signature'], $own['checklist']['signature'], $own['to_sign'], 'unterschrift'),
                $item('submitted', $labels['submitted'], $own['checklist']['submitted'], $students, 'abschluss'),
            ],
            'steps' => [
                // wie die Übersicht: mit dem erledigten Formular ist auch die Prüfung der Daten erledigt (#723)
                $item('data', FormSteps::ITEMS['data'], $own['data_done'], $students, 'daten'),
                $item('allocation', FormSteps::ITEMS['allocation'], $own['steps']['allocation'], $students, null),
                $item('submitted', FormSteps::ITEMS['submitted'], $own['steps']['submitted'], $students, 'abschluss'),
            ],
        ];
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
            'holidays' => ScheduleView::holidays($class->round),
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
