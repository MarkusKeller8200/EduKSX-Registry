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
            // ohne Personennamen: Tests prüfen, dass Kindernamen nicht in Mails stehen (Zufallstreffer wie «Schulhaus Bärtschi»)
            'name' => 'Schulhaus '.fake()->randomElement(['Lindenhof', 'Ahorn', 'Bachwiese', 'Sonnenberg', 'Rietacker']).' '.fake()->unique()->numberBetween(10, 99999),
        ];
    }
}
