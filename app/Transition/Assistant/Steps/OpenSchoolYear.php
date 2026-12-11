<?php

namespace App\Transition\Assistant\Steps;

use App\Transition\Assistant\BaseStep;
use App\Transition\Assistant\RoundSnapshot;
use App\Transition\Assistant\StepState;
use App\Transition\Process\RoundSchedule;
use App\Transition\RoundStatus;

/** Schritt 1: Schuljahr eröffnen – Einschulung angelegt und offen, Terminplan vollständig (#110, U28). */
final class OpenSchoolYear extends BaseStep
{
    public function key(): string
    {
        return 'open_school_year';
    }

    public function order(): int
    {
        return 10;
    }

    public function label(): string
    {
        return 'Schuljahr eröffnen';
    }

    public function office(): string
    {
        return 'Verwaltung Sek';
    }

    public function state(RoundSnapshot $snapshot): StepState
    {
        if ($snapshot->round->status === RoundStatus::Draft) {
            return StepState::Running;
        }

        return $this->scheduled($snapshot) === self::required() ? StepState::Done : StepState::Running;
    }

    public function progress(RoundSnapshot $snapshot): string
    {
        return 'Einschulung '.mb_strtolower($snapshot->round->status->label()).', '.$this->scheduled($snapshot).' von '.self::required().' Terminen im Terminplan';
    }

    /** @return array{href: string, label: string} */
    public function link(RoundSnapshot $snapshot): array
    {
        return ['href' => '/verwaltung/einschulungen/'.$snapshot->round->id, 'label' => 'Einschulung und Terminplan'];
    }

    /** Grundtermine; die Termine der Zweitgespräche sind freiwillig (#213, U49). */
    private static function required(): int
    {
        return count(RoundSchedule::FIELDS) - count(RoundSchedule::OPTIONAL);
    }

    private function scheduled(RoundSnapshot $snapshot): int
    {
        return count(array_filter(array_diff_key(RoundSchedule::dates($snapshot->round), array_flip(RoundSchedule::OPTIONAL))));
    }
}
