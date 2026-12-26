<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;

/** Schritt 4: Klassen und Klassenlehrpersonen je Gemeinde prüfen und quittieren (#112). */
final class CheckClasses extends BaseStep
{
    public function key(): string
    {
        return 'check_classes';
    }

    public function order(): int
    {
        return 40;
    }

    public function label(): string
    {
        return 'Klassen und Klassenlehrpersonen prüfen';
    }

    public function office(): string
    {
        return 'Verwaltung Sek';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        [$valid, $total] = $this->counts($snapshot);

        return self::fromCounts($valid, $total);
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        [$valid, $total, $stale] = $this->counts($snapshot);

        return $valid.' von '.$total.' Schulgemeinden geprüft'.($stale > 0 ? ', '.$stale.' erneut zu prüfen' : '');
    }

    public function link(RoundSnapshot $snapshot): ?array
    {
        return $snapshot->can('placement_decisions.read')
            ? ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id.'/pruefliste', 'label' => 'Prüfliste je Schulgemeinde']
            : null;
    }

    /** @return array{int, int, int} gültig quittiert, Gemeinden mit Klassen, veraltet */
    private function counts(RoundSnapshot $snapshot): array
    {
        $reviews = $snapshot->municipalityReviews();

        return [
            count(array_filter($reviews, fn (array $m): bool => $m['valid'])),
            count($reviews),
            count(array_filter($reviews, fn (array $m): bool => $m['stale'])),
        ];
    }
}
