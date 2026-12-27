<?php

namespace App\Transition\Assistant;

use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Deadline;

/**
 * Assistent «Ablauf» je Einschulung (#110, Plan P1): Schritte aus der {@see StepRegistry} mit berechnetem Stand
 * (offen, läuft, erledigt, folgt; Zusatz «überfällig» bei Frist vorbei und nicht erledigt), Stelle, Frist und Link.
 * Aktueller Schritt = erster sichtbarer Schritt, der weder erledigt ist noch folgt. Speichert nichts.
 */
final class Assistant
{
    public function __construct(
        private readonly StepRegistry $registry,
        private readonly MunicipalityReviewService $reviews,
    ) {}

    public function snapshot(TransitionRound $round, User $user): RoundSnapshot
    {
        return new RoundSnapshot($round, $user, $this->reviews);
    }

    /**
     * @return list<array{number: int, total: int, key: string, label: string, office: string, state: string, state_label: string, overdue: bool, progress: string|null, deadline: string|null, link: array{href: string, label: string}|null, note: string|null, current: bool}>
     */
    public function steps(RoundSnapshot $snapshot): array
    {
        $visible = array_values(array_filter($this->registry->steps(), fn (AssistantStep $s): bool => $s->visible($snapshot)));
        $total = count($visible);
        $currentFound = false;
        $result = [];
        foreach ($visible as $index => $step) {
            $state = $step->state($snapshot);
            $deadline = $step->deadline($snapshot);
            $actionable = $state === StepState::Open || $state === StepState::Running;
            $current = ! $currentFound && $actionable;
            $currentFound = $currentFound || $current;
            $result[] = [
                'number' => $index + 1,
                'total' => $total,
                'key' => $step->key(),
                'label' => $step->label(),
                'office' => $step->office(),
                'state' => $state->value,
                'state_label' => $state->label(),
                // «überfällig» nur bei Schritten mit eigener Funktion (nicht «folgt», Auflage 242)
                'overdue' => $actionable && $deadline !== null && Deadline::passed($deadline),
                'progress' => $step->progress($snapshot),
                'deadline' => $deadline?->toDateString(),
                'link' => $step->link($snapshot),
                'note' => $step->note($snapshot),
                'current' => $current,
            ];
        }

        return $result;
    }

    /**
     * Nächster Schritt der Einschulung («Nächster Schritt: …») mit der Seite dazu; null = keiner offen.
     *
     * @return array{label: string, link: array{href: string, label: string}|null}|null
     */
    public function next(RoundSnapshot $snapshot): ?array
    {
        foreach ($this->steps($snapshot) as $step) {
            if ($step['current']) {
                return ['label' => $step['label'], 'link' => $step['link']];
            }
        }

        return null;
    }
}
