<?php

namespace Database\Factories;

use App\Models\ImportRow;
use App\Models\ImportRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportRow>
 */
class ImportRowFactory extends Factory
{
    public function definition(): array
    {
        return [
            'import_run_id' => ImportRun::factory(),
            'line_number' => fake()->numberBetween(2, 2000),
            'values' => ['Schulhaus Beispiel', '6a', fake()->lastName(), fake()->firstName(), '2014', fake()->lastName(), fake()->firstName(), fake()->safeEmail()],
        ];
    }
}
