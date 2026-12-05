<?php

namespace Database\Factories;

use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundene Primar-Klassenlehrperson.
 *
 * @extends Factory<TransitionTeacher>
 */
class TransitionTeacherFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_round_id' => TransitionRound::factory(),
            'family_name' => fake()->lastName(),
            'given_name' => fake()->firstName(),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
