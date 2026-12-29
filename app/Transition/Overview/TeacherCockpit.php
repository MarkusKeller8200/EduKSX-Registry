<?php

namespace App\Transition\Overview;

use App\Models\ConversationAppointment;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Signature\DigitalSignature;
use App\Statistics\TeacherStatistics;
use App\Transition\Assistant\StepState;
use App\Transition\Assistant\TeacherChecklist;
use App\Transition\Deadline;
use App\Transition\Form\TransitionFormService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Übersicht der Klassenlehrperson (#673): Kennzahlen, Aufgaben und Unterschriften der eigenen Klasse aus denselben Ständen wie die
 * Checkliste ({@see TeacherStatistics}). Nur Summen; einzige Ausnahme ist die Liste der Kinder ohne Unterschrift.
 *
 * @phpstan-import-type ScheduleEntry from ScheduleView
 * @phpstan-import-type TeacherNumbers from TeacherStatistics
 *
 * @phpstan-type CockpitTask array{key: string, label: string, href: string, done: int, total: int, deadline: string|null, state: string, state_label: string, overdue: bool, due_soon: bool}
 * @phpstan-type SignatureCounts array{due_on: string|null, total: int, signed: int, missing: int, channels: array{paper: int, digital: int, onsite: int}, paper_missing: int, paper_hint: string}
 */
final class TeacherCockpit
{
    /** @var Collection<int, TransitionStudent> alle Kinder der Klasse mit den Relationen der Checkliste */
    public readonly Collection $students;

    public function __construct(private readonly TransitionClass $class, private readonly TransitionFormService $forms, private readonly bool $protected = true)
    {
        $this->students = TeacherStatistics::students($class);
    }

    /** @return list<string> Kinder, deren Stand gelesen wird (Leseprotokoll, Auflage 14) */
    public function studentIds(): array
    {
        return array_values($this->entering()->pluck('id')->all());
    }

    /**
     * @return array{figures: array{students: int, not_entering: int, queries: int, planned_talks: int, to_sign: int, checklist: array<string, int>}, tasks: list<CockpitTask>, next: array{office: string, step: string, entry: ScheduleEntry}|null}
     */
    public function overview(): array
    {
        $numbers = TeacherStatistics::of($this->students, $this->forms, $this->protected);
        $signatures = $this->signatures();

        return [
            'figures' => [
                'students' => $numbers['students'],
                'not_entering' => $numbers['not_entering'],
                'queries' => $numbers['queries'],
                'planned_talks' => ConversationAppointment::query()->whereIn('transition_student_id', $this->studentIds())->count(),
                'to_sign' => $numbers['to_sign'],
                'checklist' => $numbers['checklist'],
            ],
            'tasks' => $this->tasks($numbers, $signatures),
            'next' => $this->next(),
        ];
    }

    /**
     * Unterschriften der Eltern: dieselben Kinder wie in der Erinnerung und in der Übersicht der Verwaltung (#326), jedes
     * zählt genau einmal.
     *
     * @return SignatureCounts
     */
    public function signatures(): array
    {
        $channels = array_fill_keys(TeacherChecklist::CHANNELS, 0);
        $missing = 0;
        foreach ($this->placed() as $student) {
            $channel = TeacherChecklist::channel($student);
            if ($channel === null) {
                $missing++;
            } else {
                $channels[$channel]++;
            }
        }
        $total = $this->placed()->count();

        return [
            'due_on' => $this->class->round->signatures_due_on?->toDateString(),
            'total' => $total,
            'signed' => $total - $missing,
            'missing' => $missing,
            'channels' => $channels,
            // ersetzt die digitale Unterschrift das Papier (#731)?
            'paper_missing' => DigitalSignature::paperMissing($channels),
            'paper_hint' => DigitalSignature::paperHint(),
        ];
    }

    /** @return list<array{id: string, name: string, submitted: bool}> Kinder ohne vollständige Unterschrift */
    public function unsigned(): array
    {
        return array_values($this->placed()->reject(fn (TransitionStudent $s): bool => TeacherChecklist::signed($s))
            ->map(fn (TransitionStudent $s): array => [
                'id' => $s->id,
                'name' => $s->given_name.' '.$s->family_name,
                // unterschrieben wird erst nach dem Abschluss des Formulars
                'submitted' => $s->form?->submitted_at !== null,
            ])->all());
    }

    /**
     * Kinder, deren Blätter jetzt zu unterschreiben sind (#723): Formular abgeschlossen, Unterschrift fehlt.
     *
     * @return Collection<int, TransitionStudent>
     */
    public function toPrint(): Collection
    {
        return $this->placed()->filter(fn (TransitionStudent $s): bool => $s->form?->submitted_at !== null && ! TeacherChecklist::signed($s))->values();
    }

    /**
     * @param  TeacherNumbers  $numbers
     * @param  SignatureCounts  $signatures
     * @return list<CockpitTask>
     */
    private function tasks(array $numbers, array $signatures): array
    {
        $round = $this->class->round;
        $total = $numbers['students'];

        return [
            self::task('list', 'Klassenliste prüfen', '#filter=daten', $numbers['data_done'], $total, null),
            self::task('talks', 'Übertrittsgespräche führen', '#filter=gespraech', $numbers['checklist']['conversation'], $total, $round->transfer_talks_to_on),
            self::task('decision', 'Zuteilungsentscheid 1 übermitteln', '#filter=abschluss', $numbers['decisions']['first'], $total, Deadline::forClass($this->class)),
            // nur, wenn es Kinder mit Uneinigkeit gibt; nur die Summe (Auflage 1830)
            ...($numbers['decisions']['disagreed'] > 0 ? [self::task('second_decision', 'Zuteilungsentscheid 2 übermitteln', '#filter=abschluss', $numbers['decisions']['second'],
                $numbers['decisions']['disagreed'], TeacherWorkflow::secondDeadline($this->class))] : []),
            self::task('signatures', 'Unterschriften prüfen', '/uebertritt/unterschriften', $signatures['signed'], $signatures['total'], $round->signatures_due_on),
        ];
    }

    /** @return CockpitTask */
    private static function task(string $key, string $label, string $href, int $done, int $total, ?Carbon $deadline): array
    {
        $state = match (true) {
            $total > 0 && $done >= $total => StepState::Done,
            $done > 0 => StepState::Running,
            default => StepState::Open,
        };
        // ohne Kinder ist nichts zu tun, also auch nichts überfällig
        $pressing = $deadline !== null && $total > 0 && $state !== StepState::Done;

        return [
            'key' => $key,
            'label' => $label,
            'href' => $href,
            'done' => $done,
            'total' => $total,
            'deadline' => $deadline?->toDateString(),
            'state' => $state->value,
            'state_label' => $state->label(),
            'overdue' => $pressing && Deadline::passed($deadline),
            'due_soon' => $pressing && Deadline::soon($deadline),
        ];
    }

    /**
     * Nächster Termin aus dem Terminplan der Klassenlehrperson mit dem Schritt des Ablaufs, zu dem er gehört.
     *
     * @return array{office: string, step: string, entry: ScheduleEntry}|null
     */
    private function next(): ?array
    {
        $today = now()->toDateString();
        $entries = ScheduleView::teacher($this->class);
        $steps = TeacherWorkflow::steps($this->class);
        foreach ($entries as $entry) {
            if (($entry['until'] ?? $entry['date']) < $today) {
                continue;
            }
            foreach ($steps as $step) {
                if (in_array($entry['key'], array_column($step['dates'], 'key'), true)) {
                    return ['office' => TeacherWorkflow::OFFICES[$step['owner']], 'step' => $step['label'], 'entry' => $entry];
                }
            }
        }

        return null;
    }

    /** @return Collection<int, TransitionStudent> */
    private function entering(): Collection
    {
        return $this->students->whereNull('not_entering_at');
    }

    /** @return Collection<int, TransitionStudent> eingeteilte Kinder wie {@see TransitionStudent::scopePlaceable()} */
    private function placed(): Collection
    {
        return $this->students->reject(fn (TransitionStudent $s): bool => $s->isNotPlaced());
    }
}
