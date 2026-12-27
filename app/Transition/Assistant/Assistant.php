<?php

namespace App\Transition\Assistant;

use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\Deadline;

/**
 * Assistent «Ablauf» je Einschulung (#110, Plan P1): Schritte aus der {@see StepRegistry} mit berechnetem Stand
 * (offen, in Bearbeitung, abgeschlossen, folgt; Zusatz «überfällig» bei Frist vorbei, «nähert sich» ab 14 Tagen vorher,
 * beides nur, solange der Schritt nicht abgeschlossen ist), Stelle, Frist und Link.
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
     * @return list<array{number: int, total: int, key: string, label: string, office: string, state: string, state_label: string, overdue: bool, due_soon: bool, progress: string|null, deadline: string|null, link: array{href: string, label: string}|null, note: string|null, current: bool}>
     */
    public function steps(RoundSnapshot $snapshot): array
    {
        return array_map(fn (array $item): array => $item['base'] + [
            'progress' => $item['step']->progress($snapshot),
            'note' => $item['step']->note($snapshot),
        ], $this->evaluate($snapshot));
    }

    /**
     * Aufgaben für das Dashboard (#662, Auflage 1791): die nicht abgeschlossenen Schritte ohne Fortschritt und Hinweis. Deren
     * genaue Zahlen umgingen sonst die Kleinzahlregel der Statistik; sie werden hier gar nicht erst berechnet.
     *
     * @return list<array{number: int, total: int, key: string, label: string, office: string, state: string, state_label: string, overdue: bool, due_soon: bool, deadline: string|null, link: array{href: string, label: string}|null, current: bool}>
     */
    public function tasks(RoundSnapshot $snapshot): array
    {
        return array_values(array_filter(array_column($this->evaluate($snapshot), 'base'), fn (array $step): bool => in_array($step['state'], [StepState::Open->value, StepState::Running->value], true)));
    }

    /**
     * @return list<array{step: AssistantStep, base: array{number: int, total: int, key: string, label: string, office: string, state: string, state_label: string, overdue: bool, due_soon: bool, deadline: string|null, link: array{href: string, label: string}|null, current: bool}}>
     */
    private function evaluate(RoundSnapshot $snapshot): array
    {
        $visible = array_values(array_filter($this->registry->steps(), fn (AssistantStep $s): bool => $s->visible($snapshot)));
        $total = count($visible);
        $currentFound = false;
        $result = [];
        foreach ($visible as $index => $step) {
            $state = $step->state($snapshot);
            $deadline = $step->deadline($snapshot);
            $actionable = $state === StepState::Open || $state === StepState::Running;
            // nach dem Abschluss der Einschulung mahnt keine Frist mehr
            $pressing = $actionable && $deadline !== null && ! $snapshot->round->isClosed();
            // und kein Schritt ist mehr der nächste
            $current = ! $currentFound && $actionable && ! $snapshot->round->isClosed();
            $currentFound = $currentFound || $current;
            $result[] = ['step' => $step, 'base' => [
                'number' => $index + 1,
                'total' => $total,
                'key' => $step->key(),
                'label' => $step->label(),
                'office' => $step->office(),
                'state' => $state->value,
                'state_label' => $state->label(),
                // «überfällig» nur bei Schritten mit eigener Funktion (nicht «folgt», Auflage 242)
                'overdue' => $pressing && Deadline::passed($deadline),
                'due_soon' => $pressing && Deadline::soon($deadline),
                'deadline' => $deadline?->toDateString(),
                'link' => $step->link($snapshot),
                'current' => $current,
            ]];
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
        foreach (array_column($this->evaluate($snapshot), 'base') as $step) {
            if ($step['current']) {
                return ['label' => $step['label'], 'link' => $step['link']];
            }
        }

        return null;
    }
}
