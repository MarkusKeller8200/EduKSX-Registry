<?php

namespace Database\Factories;

use App\Models\SendingMunicipality;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundene Primarschulgemeinde.
 *
 * @extends Factory<SendingMunicipality>
 */
class SendingMunicipalityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Primarschule '.fake()->city().' '.fake()->unique()->numberBetween(10, 99999),
        ];
    }
}
