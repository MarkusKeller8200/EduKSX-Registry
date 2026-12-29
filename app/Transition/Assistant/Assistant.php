<?php

namespace App\Transition\Assistant;

use App\Models\TransitionRound;
use App\Models\User;
use App\Statistics\StatisticsArchive;
use App\Transition\Assistant\Steps\EscolaImport;
use App\Transition\Deadline;

/**
 * Assistent «Ablauf» je Einschulung (#110, Plan P1): Schritte aus der {@see StepRegistry} mit berechnetem Stand
 * (offen, in Bearbeitung, abgeschlossen, folgt; Zusatz «überfällig» bei Frist vorbei, «nähert sich» ab 14 Tagen vorher,
 * beides nur, solange der Schritt nicht abgeschlossen ist), Stelle, Frist und Link.
 * Aktueller Schritt = erster sichtbarer Schritt, der weder erledigt ist noch folgt und dessen Stand das Konto sieht. Speichert nichts.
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
            'progress' => $item['ended'] ? null : $item['step']->progress($snapshot),
            'note' => $item['ended'] ? 'Mit dem Abschluss der Einschulung beendet.' : $item['step']->note($snapshot),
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
     * Cockpit eines Bereichs (#758, «Zuteilung»): die genannten Schritte mit einheitlichem Stand {@see TaskStatus}, Grund bei
     * Handlungsbedarf, Fortschritt zum Rechnen und allen Seiten. «aktuell» = erster offene oder laufende Schritt des Bereichs; der
     * Ablauf kann einen anderen meinen.
     *
     * @param  list<string>  $keys
     * @return list<array{number: int, key: string, label: string, office: string, status: string, status_label: string, reason: string|null, measure: array{done: int, total: int, text: string}|null, progress: string|null, deadline: string|null, links: list<array{href: string, label: string}>, note: string|null, current: bool, known: bool}>
     */
    public function cockpit(RoundSnapshot $snapshot, array $keys): array
    {
        $currentFound = false;
        $tasks = [];
        foreach ($this->evaluate($snapshot) as ['step' => $step, 'base' => $base]) {
            if (! in_array($base['key'], $keys, true)) {
                continue;
            }
            $actionable = in_array($base['state'], [StepState::Open->value, StepState::Running->value], true);
            $attention = $actionable ? $step->attention($snapshot) : null;
            $status = TaskStatus::of(StepState::from($base['state']), $base['overdue'], $base['due_soon'], $attention !== null);
            $current = ! $currentFound && $actionable && $step->known($snapshot);
            $currentFound = $currentFound || $current;
            $tasks[] = [
                'number' => $base['number'],
                'key' => $base['key'],
                'label' => $base['label'],
                'office' => $base['office'],
                'status' => $status->value,
                'status_label' => $status->label(),
                'reason' => implode(', ', array_filter([$base['due_soon'] ? 'Frist nähert sich' : null, $attention])) ?: null,
                'measure' => $step->measure($snapshot),
                'progress' => $step->progress($snapshot),
                'deadline' => $base['deadline'],
                'links' => $step->links($snapshot),
                'note' => $step->note($snapshot),
                'current' => $current,
                'known' => $step->known($snapshot),
            ];
        }

        return $tasks;
    }

    /**
     * @return list<array{step: AssistantStep, ended: bool, base: array{number: int, total: int, key: string, label: string, office: string, state: string, state_label: string, overdue: bool, due_soon: bool, deadline: string|null, link: array{href: string, label: string}|null, current: bool}}>
     */
    private function evaluate(RoundSnapshot $snapshot): array
    {
        // Nach der Löschung rechneten die Schritte nur noch mit den zurückgestellten Kindern und verrieten sie so (#669, Auflage 2151)
        if (StatisticsArchive::exists($snapshot->round)) {
            return [];
        }
        $visible = array_values(array_filter($this->registry->steps(), fn (AssistantStep $s): bool => $s->visible($snapshot)));
        $total = count($visible);
        $currentFound = false;
        $result = [];
        foreach ($visible as $index => $step) {
            // Mit dem Abschluss endet jeder Schritt; danach löschen Fristen die Angaben, aus denen sich der Stand berechnet
            // Ausnahme: die Übergabe an die Schulverwaltung, solange Daten von Kindern da sind; sonst gingen sie unbemerkt verloren
            $ended = $snapshot->round->isClosed() && ! ($step instanceof EscolaImport && $snapshot->round->students()->exists()) && in_array($step->state($snapshot), [StepState::Open, StepState::Running], true);
            $state = $ended ? StepState::Done : $step->state($snapshot);
            $deadline = $step->deadline($snapshot);
            $actionable = $state === StepState::Open || $state === StepState::Running;
            // nach dem Abschluss mahnt keine Frist mehr, und kein Schritt ist mehr der nächste
            $pressing = $actionable && $deadline !== null;
            $current = ! $currentFound && $actionable && $step->known($snapshot);
            $currentFound = $currentFound || $current;
            $result[] = ['step' => $step, 'ended' => $ended, 'base' => [
                'number' => $index + 1,
                'total' => $total,
                'key' => $step->key(),
                'label' => $step->label(),
                'office' => $step->office(),
                'state' => $state->value,
                'state_label' => $ended ? 'Beendet' : $state->label(),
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
