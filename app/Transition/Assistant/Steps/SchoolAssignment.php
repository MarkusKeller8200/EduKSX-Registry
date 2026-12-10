<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use App\Transition\ClassAssignment\ClassAssignmentOverview;

/**
 * Schritt 11: Schulhaus- und Klasseneinteilung (#31, K5, Entscheide F8, F9). «erledigt» = Abschlussvermerk gesetzt,
 * sonst «läuft». Fortschritt nur als Zahlen ohne Abteilungen: mit placement_decisions.read_sensitive «N von M Kindern
 * eingeteilt» (M = einteilbar, mit massgebender Zuteilung), ohne das Recht nur «N von T eintretenden Kindern» (keine
 * Zahl «Zuteilung offen», Auflage 527). Link nur mit class_assignments.write und read_sensitive.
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
        return 'Schulhaus- und Klasseneinteilung';
    }

    public function office(): string
    {
        return 'Verwaltung Sek';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        return $snapshot->round->placement_completed_at !== null ? StepState::Done : StepState::Running;
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        if ($snapshot->sensitive()) {
            $counts = $snapshot->remember('class_assignment_counts', fn (): array => ClassAssignmentOverview::counts($snapshot->round));
            $open = $counts['eligible'] - $counts['with_class'];

            return $counts['with_class'].' von '.self::children($counts['eligible']).' eingeteilt, '.$open.' noch ohne Klasse';
        }
        $basic = $snapshot->remember('class_assignment_basic', fn (): array => ClassAssignmentOverview::basicCounts($snapshot->round));

        return $basic['with_class'].' von '.self::children($basic['entering']).' eingeteilt';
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

    private static function children(int $count): string
    {
        return $count === 1 ? '1 Kind' : $count.' Kindern';
    }
}
