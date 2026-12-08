<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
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
        return 'ZE1 klassenweise übermitteln';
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

    public function deadline(RoundSnapshot $snapshot): Carbon
    {
        return $snapshot->round->submission_due_on;
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->can('placement_decisions.read')
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/klassen', 'label' => 'Stand je Klasse']
            : null;
    }
}
