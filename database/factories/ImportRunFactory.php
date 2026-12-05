<?php

namespace Database\Factories;

use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportRun>
 */
class ImportRunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_round_id' => TransitionRound::factory(),
            'sending_municipality_id' => SendingMunicipality::factory(),
            'file_sha256' => hash('sha256', fake()->uuid()),
            'file_format' => 'csv',
            'file_encoding' => 'utf-8',
            'status' => 'mapping',
            'source_columns' => ['Schulhaus', 'Klasse', 'Name', 'Vorname', 'Jahrgang', 'KLP Name', 'KLP Vorname', 'KLP E-Mail'],
        ];
    }
}
