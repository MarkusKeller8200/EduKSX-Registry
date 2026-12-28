<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use Illuminate\Support\Carbon;

/** Schritt 6: Übertrittsgespräche mit den Eltern – Fortschritt der KLP (Formular begonnen je Kind, ohne Inhalte). */
final class ParentConversations extends BaseStep
{
    public function key(): string
    {
        return 'parent_conversations';
    }

    public function order(): int
    {
        return 60;
    }

    public function label(): string
    {
        return 'Übertrittsgespräche führen';
    }

    public function office(): string
    {
        return 'Klassenlehrperson Primar';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        $students = $snapshot->students();

        return self::fromCounts($students['started'], $students['total']);
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        $students = $snapshot->students();

        return $students['started'].' von '.$students['total'].' Formularen begonnen';
    }

    public function measure(RoundSnapshot $snapshot): array
    {
        $students = $snapshot->students();

        return ['done' => $students['started'], 'total' => $students['total'], 'text' => $this->progress($snapshot)];
    }

    public function deadline(RoundSnapshot $snapshot): ?Carbon
    {
        // Übertrittsgespräche laut Terminplan; das Gespräch zur voraussichtlichen Zuteilung ist ein anderes, früheres
        return $snapshot->round->transfer_talks_to_on ?? $snapshot->round->preliminary_talk_due_on;
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->can('placement_decisions.read')
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/klassen', 'label' => 'Stand je Klasse']
            : null;
    }
}
