<?php

namespace App\Transition\Overview;

use App\Models\TransitionClass;
use App\Statistics\TeacherStatistics;
use App\Transition\Assistant\StepState;
use App\Transition\Deadline;
use Illuminate\Support\Carbon;

/**
 * Ablauf der Klassenlehrperson (#674, Auflagen 1568, 1830): «Meine Aufgaben» nach Datum und «Alle Schritte» mit
 * Zuständigkeit, Terminen und dem Stand der eigenen Klasse. Der Stand entsteht aus den erfassten Daten, niemand bestätigt
 * eine Aufgabe. Nur Summen der Klasse, nie Angaben zu einzelnen Kindern; nur Termine aus {@see ScheduleView::teacher()}.
 *
 * @phpstan-import-type ScheduleEntry from ScheduleView
 * @phpstan-import-type TeacherNumbers from TeacherStatistics
 *
 * @phpstan-type Progress array{done: int, total: int}
 * @phpstan-type Task array{key: string, label: string, kind: string, date: string|null, until: string|null, progress: Progress|null, state: string|null, state_label: string|null, overdue: bool, due_soon: bool}
 * @phpstan-type Step array{key: string, number: int, label: string, owner: string, dates: list<ScheduleEntry>, tasks: list<string>}
 */
final class TeacherWorkflow
{
    /** Frist mit einem Tag, Zeitraum oder nur bei Uneinigkeit der Eltern */
    public const KIND_DEADLINE = 'deadline';

    public const KIND_RANGE = 'range';

    public const KIND_DISAGREEMENT = 'disagreement';

    /** Zuständigkeit, bestimmt die Farbe */
    public const OWN = 'own';

    public const PARENTS = 'parents';

    public const SCHOOL = 'school';

    public const OFFICES = [self::OWN => 'Klassenlehrperson', self::PARENTS => 'Eltern', self::SCHOOL => 'Sekundarschule'];

    /** Schritt → [Bezeichnung, Zuständigkeit, Termine, eigene Aufgaben] */
    private const STEPS = [
        'pre_information' => ['Vorinformation', self::SCHOOL, ['pre_information_on'], []],
        'inform_parents' => ['Eltern informieren', self::SCHOOL, ['info_event_on'], []],
        'talks' => ['Gespräche und Empfehlung', self::OWN,
            ['links_sent_on', 'preliminary_talk_due_on', 'assessment_due_on', 'transfer_talks_from_on', 'transfer_talks_to_on'],
            ['preliminary_talk', 'recommendation', 'conversation']],
        'requests' => ['Einteilungsgesuche', self::PARENTS, ['placement_requests_due_on'], []],
        'decision' => ['Zuteilungsentscheid', self::OWN, ['submission_due_on', 'second_submission_due_on'], ['first_decision', 'second_decision']],
        'signatures' => ['Unterschriften einholen', self::OWN, ['signatures_due_on'], ['signature']],
        'gymnasium' => ['Aufnahmeprüfung Gymnasium', self::PARENTS, ['gymnasium_exam_on', 'gymnasium_results_on'], []],
        'placement' => ['Einteilung', self::SCHOOL, ['placement_from_on', 'placement_to_on'], []],
        'closing' => ['Zuteilungsbriefe und Abschluss', self::SCHOOL,
            ['attachments_due_on', 'decision_letters_on', 'links_valid_until_on', 'effective_on', 'first_regrading_on'], []],
    ];

    /**
     * Aufgaben der Klassenlehrperson nach Datum; ohne Datum am Schluss.
     *
     * @param  TeacherNumbers  $own  Summen der eigenen Klasse
     * @return list<Task>
     */
    public static function tasks(TransitionClass $class, array $own): array
    {
        $entries = array_column(ScheduleView::teacher($class), null, 'key');
        $students = $own['students'];
        $decisions = $own['decisions'];
        $of = fn (int $done, int $total): array => ['done' => $done, 'total' => $total];
        $day = fn (?array $entry): array => [$entry['date'] ?? null, $entry['until'] ?? null];
        $tasks = [
            // Das Datum je Kind bleibt auf dessen Seite (Auflage 197), darum hier ohne Zahl
            self::task('preliminary_talk', 'Voraussichtliche Zuteilung besprechen', self::KIND_DEADLINE, $day($entries['preliminary_talk_due_on'] ?? null), null),
            self::task('recommendation', 'Übertrittsempfehlung im Formular eintragen', self::KIND_DEADLINE, $day($entries['assessment_due_on'] ?? null), $of($decisions['recommended'], $students)),
            self::task('conversation', 'Übertrittsgespräche führen', isset($entries['transfer_talks_from_on']) ? self::KIND_RANGE : self::KIND_DEADLINE,
                $day($entries['transfer_talks_from_on'] ?? $entries['transfer_talks_to_on'] ?? null), $of($own['checklist']['conversation'], $students)),
            self::task('first_decision', 'Zuteilungsentscheid 1 abschliessen', self::KIND_DEADLINE, $day($entries['submission_due_on'] ?? null), $of($decisions['first'], $students)),
            self::task('signature', 'Unterschriften einholen', self::KIND_DEADLINE, $day($entries['signatures_due_on'] ?? null), $of($own['checklist']['signature'], $own['to_sign'])),
            self::task('second_decision', 'Zuteilungsentscheid 2 abschliessen', self::KIND_DISAGREEMENT, [self::secondDeadline($class)->toDateString(), null], $of($decisions['second'], $decisions['disagreed'])),
        ];
        usort($tasks, fn (array $a, array $b): int => ($a['date'] ?? '9999') <=> ($b['date'] ?? '9999'));

        return $tasks;
    }

    /**
     * Frist des Zuteilungsentscheids 2, wie {@see Deadline::forStudent()} bei Uneinigkeit. Der Terminplan lässt sie bei
     * verlängerter Frist der Klasse weg.
     */
    public static function secondDeadline(TransitionClass $class): Carbon
    {
        $first = Deadline::forClass($class);
        $second = $class->round->second_submission_due_on;

        return $second !== null && $second->greaterThan($first) ? $second->copy() : $first;
    }

    /** @return list<Step> */
    public static function steps(TransitionClass $class): array
    {
        $entries = ScheduleView::teacher($class);
        $steps = [];
        foreach (self::STEPS as $key => [$label, $owner, $dates, $tasks]) {
            $steps[] = [
                'key' => $key,
                'number' => count($steps) + 1,
                'label' => $label,
                'owner' => $owner,
                'dates' => array_values(array_filter($entries, fn (array $e): bool => in_array($e['key'], $dates, true))),
                'tasks' => $tasks,
            ];
        }

        return $steps;
    }

    /**
     * Stand aus dem Fortschritt; ohne Kinder oder ohne Zahl kein Stand und keine Warnung.
     *
     * @param  array{string|null, string|null}  $dates  Tag bzw. Zeitraum
     * @param  Progress|null  $progress
     * @return Task
     */
    private static function task(string $key, string $label, string $kind, array $dates, ?array $progress): array
    {
        [$date, $until] = $dates;
        $state = match (true) {
            $progress === null || $progress['total'] === 0 => null,
            $progress['done'] >= $progress['total'] => StepState::Done,
            $progress['done'] > 0 => StepState::Running,
            default => StepState::Open,
        };
        $pending = in_array($state, [StepState::Open, StepState::Running], true);
        // nur der erste Tag gesetzt: kein Ende, also auch keine Frist
        $openEnd = $kind === self::KIND_RANGE && $until === null;
        $due = $date === null || $openEnd ? null : Carbon::parse($until ?? $date);

        return [
            'key' => $key,
            'label' => $label,
            'kind' => $kind,
            'date' => $date,
            'until' => $until,
            'progress' => $progress,
            'state' => $state?->value,
            'state_label' => $state?->label(),
            'overdue' => $pending && $due !== null && Deadline::passed($due),
            'due_soon' => $pending && $due !== null && Deadline::soon($due),
        ];
    }
}
