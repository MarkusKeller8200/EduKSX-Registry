<?php

namespace Database\Factories;

use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SendingSchool>
 */
class SendingSchoolFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sending_municipality_id' => SendingMunicipality::factory(),
            'name' => 'Schulhaus '.fake()->lastName().' '.fake()->numberBetween(10, 99),
        ];
    }
}
