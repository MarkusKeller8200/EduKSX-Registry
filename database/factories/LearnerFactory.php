<?php

namespace Database\Factories;

use App\Models\Learner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundene Lernende (feste Werte, keine Faker-Namen: AGENTS.md, #64).
 *
 * @extends Factory<Learner>
 */
class LearnerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'family_name' => 'Testkind',
            'given_name' => 'Erfunden',
            'born_on' => '2014-05-12',
        ];
    }
}
