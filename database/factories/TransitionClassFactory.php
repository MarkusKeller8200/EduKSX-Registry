<?php

namespace Database\Factories;

use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransitionClass>
 */
class TransitionClassFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_round_id' => TransitionRound::factory(),
            'sending_school_id' => SendingSchool::factory(),
            'name' => '6'.fake()->randomElement(['a', 'b', 'c', 'd']).fake()->unique()->numberBetween(1, 99999),
            'status' => 'pending',
        ];
    }
}
