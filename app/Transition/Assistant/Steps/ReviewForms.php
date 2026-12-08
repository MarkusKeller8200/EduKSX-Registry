<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;

/** Schritt 8: Formulare prüfen – Prüfstand «geprüft» / «Rückfrage» (#113). */
final class ReviewForms extends BaseStep
{
    public function key(): string
    {
        return 'review_forms';
    }

    public function order(): int
    {
        return 80;
    }

    public function label(): string
    {
        return 'Formulare prüfen';
    }

    public function office(): string
    {
        return 'Verwaltung Sek';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        $students = $snapshot->students();
        if ($students['total'] > 0 && $students['reviewed'] >= $students['total'] && $students['query'] === 0) {
            return StepState::Done;
        }

        return $students['reviewed'] > 0 || $students['query'] > 0 ? StepState::Running : StepState::Open;
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        $students = $snapshot->students();

        return $students['reviewed'].' von '.$students['submitted'].' abgeschlossenen Formularen geprüft, '
            .$students['query'].' Rückfragen offen';
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->can('placement_decisions.read')
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/pruefstand', 'label' => 'Prüfstand der Formulare']
            : null;
    }
}
