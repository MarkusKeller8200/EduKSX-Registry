<?php

namespace Database\Factories;

use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundenes Kind (nur Name, Vorname, Jahrgang, Klasse – U7).
 *
 * @extends Factory<TransitionStudent>
 */
class TransitionStudentFactory extends Factory
{
    public function definition(): array
    {
        return [
            // zuerst die Klasse: die Runde folgt aus ihr
            'transition_class_id' => TransitionClass::factory(),
            'transition_round_id' => /** @param array<string, mixed> $attributes */ fn (array $attributes): string => TransitionClass::query()->findOrFail((string) $attributes['transition_class_id'])->transition_round_id,
            'family_name' => fake()->lastName(),
            'given_name' => fake()->firstName(),
            'birth_year' => fake()->numberBetween(2014, 2015),
        ];
    }
}
