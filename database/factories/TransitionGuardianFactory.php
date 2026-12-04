<?php

namespace Database\Factories;

use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundene erziehungsberechtigte Person.
 *
 * @extends Factory<TransitionGuardian>
 */
class TransitionGuardianFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_student_id' => TransitionStudent::factory(),
            'position' => 1,
            'relationship_type' => fake()->randomElement(['mother', 'father', 'guardian']),
            'last_name' => fake()->lastName(),
            'first_name' => fake()->firstName(),
            'email' => fake()->safeEmail(),
            'mobile_phone' => fake()->phoneNumber(),
        ];
    }
}
