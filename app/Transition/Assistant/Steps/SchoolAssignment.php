<?php

namespace App\Transition\Assistant\Steps;

use App\Support\Features;
use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use App\Transition\ClassAssignment\ClassAssignmentOverview;
use Illuminate\Support\Carbon;

/**
 * Schritt 11: Schulhaus- und Klasseneinteilung (#31, K5, Entscheide F8, F9). «abgeschlossen» = Abschlussvermerk gesetzt,
 * sonst «in Bearbeitung». Fortschritt nur als Zahlen ohne Abteilungen: mit placement_decisions.read_sensitive «N von M Kindern
 * eingeteilt» (M = einteilbar, mit massgebender Zuteilung), nach dem Abschluss zusätzlich Kinder, die seither ohne
 * Klasse dazugekommen sind. Ohne das Recht nur «N Kinder mit Klasse, M nur mit Schulhaus», ohne Gesamtzahl der
 * eintretenden Kinder (sonst liesse sich «Zuteilung offen» errechnen, Auflage 527). Link nur mit
 * class_assignments.write und read_sensitive.
 */
final class SchoolAssignment extends BaseStep
{
    public function key(): string
    {
        return 'school_assignment';
    }

    public function order(): int
    {
        return 110;
    }

    public function label(): string
    {
        return 'Lernende einteilen';
    }

    public function office(): string
    {
        return 'Schulleitung Sek';
    }

    /** Ruht die Klasseneinteilung (#344), fehlt der Schritt im Ablauf; sonst bliebe er für immer «in Bearbeitung». */
    public function visible(RoundSnapshot $snapshot): bool
    {
        return Features::classAssignment();
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        // Abteilung nachträglich geändert: wieder in Bearbeitung, sichtbar nur mit read_sensitive (Auflage 527)
        if ($snapshot->round->placement_completed_at !== null && $this->divisionChanged($snapshot) > 0) {
            return StepState::Running;
        }

        return $snapshot->round->placement_completed_at !== null ? StepState::Done : ($this->started($snapshot) ? StepState::Running : StepState::Open);
    }

    private function divisionChanged(RoundSnapshot $snapshot): int
    {
        return $snapshot->sensitive() ? $this->sensitiveCounts($snapshot)['division_changed'] : 0;
    }

    /** @return array{eligible: int, with_class: int, division_changed: int} */
    private function sensitiveCounts(RoundSnapshot $snapshot): array
    {
        return $snapshot->remember('class_assignment_counts', function () use ($snapshot): array {
            $students = ClassAssignmentOverview::students($snapshot->round, $snapshot->sight('transition_rounds.read', 'placement_decisions.read_sensitive'));
            $counts = ClassAssignmentOverview::counts($students);

            return ['eligible' => $counts['eligible'], 'with_class' => $counts['with_class'], 'division_changed' => ClassAssignmentOverview::divisionChanged($students)];
        });
    }

    /** Erst mit dem ersten eingeteilten Kind «in Bearbeitung». */
    private function started(RoundSnapshot $snapshot): bool
    {
        $basic = $snapshot->remember('class_assignment_basic', fn (): array => ClassAssignmentOverview::basicCounts($snapshot->round, $snapshot->sight()));

        return $basic['with_class'] + $basic['house_only'] > 0;
    }

    public function deadline(RoundSnapshot $snapshot): ?Carbon
    {
        return $snapshot->round->placement_to_on;
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        if ($snapshot->sensitive()) {
            $counts = $this->sensitiveCounts($snapshot);
            $open = $counts['eligible'] - $counts['with_class'];
            $progress = $counts['with_class'].' von '.self::children($counts['eligible']).' eingeteilt';
            if ($snapshot->round->placement_completed_at === null) {
                return $progress.', '.$open.' noch ohne Klasse';
            }

            // nach dem Abschluss nur noch Kinder nennen, die seither ohne Klasse dazugekommen sind (F8)
            $progress .= $open > 0 ? ', '.self::nominative($open).' seit Abschluss ohne Klasse' : '';
            $changed = $counts['division_changed'];

            return $changed > 0 ? $progress.', '.self::nominative($changed).' wegen geänderter Abteilung neu einteilen' : $progress;
        }
        // ohne Gesamtzahl der eintretenden Kinder (Auflage 527)
        $basic = $snapshot->remember('class_assignment_basic', fn (): array => ClassAssignmentOverview::basicCounts($snapshot->round, $snapshot->sight()));

        return self::nominative($basic['with_class']).' mit Klasse, '.$basic['house_only'].' nur mit Schulhaus';
    }

    /** Nur mit read_sensitive: Die Zahl der einteilbaren Kinder verriete sonst offene Zuteilungen (Auflage 527). */
    public function measure(RoundSnapshot $snapshot): ?array
    {
        if (! $snapshot->sensitive()) {
            return null;
        }
        $counts = $this->sensitiveCounts($snapshot);

        return ['done' => $counts['with_class'], 'total' => $counts['eligible'], 'text' => $counts['with_class'].' von '.self::children($counts['eligible']).' eingeteilt'];
    }

    public function attention(RoundSnapshot $snapshot): ?string
    {
        $changed = $snapshot->round->placement_completed_at === null ? 0 : $this->divisionChanged($snapshot);

        return $changed > 0 ? self::nominative($changed).' wegen geänderter Abteilung neu einteilen' : null;
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->sensitive() && $snapshot->can('class_assignments.write')
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/klasseneinteilung', 'label' => 'Klasseneinteilung']
            : null;
    }

    public function note(RoundSnapshot $snapshot): string
    {
        $completed = $snapshot->round->placement_completed_at;

        return $completed !== null
            ? 'Abgeschlossen am '.$completed->timezone('Europe/Zurich')->format('d.m.Y').'. Spätere Umteilungen werden markiert.'
            : 'Kinder mit massgebender Zuteilung einem Schulhaus und einer Klasse der Sek zuteilen, danach abschliessen.';
    }

    private static function nominative(int $count): string
    {
        return $count === 1 ? '1 Kind' : $count.' Kinder';
    }

    private static function children(int $count): string
    {
        return $count === 1 ? '1 Kind' : $count.' Kindern';
    }
}
