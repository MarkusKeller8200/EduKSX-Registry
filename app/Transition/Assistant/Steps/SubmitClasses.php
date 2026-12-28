<?php

namespace App\Transition\Assistant\Steps;

use App\Models\TransitionStudent;
use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use App\Transition\Deadline;
use App\Transition\ParentConsent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Schritt 7: ZE1 klassenweise übermitteln – abgeschlossene Klassen (Fortschritt der KLP). */
final class SubmitClasses extends BaseStep
{
    public function key(): string
    {
        return 'submit_classes';
    }

    public function order(): int
    {
        return 70;
    }

    public function label(): string
    {
        return 'ZE1 übermitteln';
    }

    public function office(): string
    {
        return 'Klassenlehrperson Primar';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        $classes = $snapshot->classes();

        return self::fromCounts($classes['submitted'], $classes['total']);
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        $classes = $snapshot->classes();
        $students = $snapshot->students();

        return $classes['submitted'].' von '.$classes['total'].' Klassen abgeschlossen, '
            .$students['submitted'].' von '.$students['total'].' Formularen abgeschlossen';
    }

    public function measure(RoundSnapshot $snapshot): array
    {
        $classes = $snapshot->classes();

        return ['done' => $classes['submitted'], 'total' => $classes['total'], 'text' => $classes['submitted'].' von '.$classes['total'].' Klassen abgeschlossen'];
    }

    public function deadline(RoundSnapshot $snapshot): Carbon
    {
        $round = $snapshot->round;
        $second = $round->second_submission_due_on;

        return $second !== null && $second->greaterThan($round->submission_due_on) && $this->onlySecondDecisionsOpen($snapshot) ? $second : $round->submission_due_on;
    }

    /**
     * Fehlen nur noch Kinder mit Zuteilungsentscheid 2, gilt dessen Frist: Ihre Klassen lassen sich vorher nicht abschliessen. Nur mit
     * read_sensitive, sonst verriete die Frist, dass Eltern nicht einverstanden sind (Auflagen 14, 242).
     */
    private function onlySecondDecisionsOpen(RoundSnapshot $snapshot): bool
    {
        if (! $snapshot->sensitive() || ! Deadline::passed($snapshot->round->submission_due_on)) {
            return false;
        }

        return $snapshot->remember('only_second_decisions_open', function () use ($snapshot): bool {
            $open = $snapshot->sight('placement_decisions.read_sensitive')->students(TransitionStudent::query())->where('transition_round_id', $snapshot->round->id)->entering()
                ->whereDoesntHave('form', fn (Builder $q) => $q->whereNotNull('submitted_at'))->with('placementDecisions')->get();

            return $open->isNotEmpty() && $open->every(fn (TransitionStudent $s): bool => $s->placementDecisions->firstWhere('stage', 1)?->parent_consent === ParentConsent::Disagreed->value);
        });
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->can('placement_decisions.read')
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/klassen', 'label' => 'Stand je Klasse']
            : null;
    }
}
