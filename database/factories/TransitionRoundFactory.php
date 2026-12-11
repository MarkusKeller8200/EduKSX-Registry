<?php

namespace Database\Factories;

use App\Models\TransitionRound;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransitionRound>
 */
class TransitionRoundFactory extends Factory
{
    public function definition(): array
    {
        $year = fake()->unique()->numberBetween(2040, 2099); // eindeutig: (Organisation, Jahr) ist UNIQUE; ab 2040, weil Tests feste Jahre 2021–2032 verwenden

        return [
            'name' => TransitionRound::defaultName($year),
            'school_year_start' => $year,
            'submission_due_on' => $year.'-03-31',
            'second_submission_due_on' => $year.'-05-15',
            'links_valid_until_on' => $year.'-06-30',
            'status' => 'draft',
        ];
    }

    public function open(): static
    {
        return $this->state(['status' => 'open']);
    }
}
