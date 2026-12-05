<?php

namespace Database\Factories;

use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Transition\MeasureType;
use App\Transition\Recommendation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundene sonderpädagogische Massnahme (K4).
 *
 * @extends Factory<TransitionMeasure>
 */
class TransitionMeasureFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_student_id' => TransitionStudent::factory(),
            'measure_type' => MeasureType::SpeechTherapy->value,
            'detail' => 'Erfundene Angabe',
            'started_in' => '2025',
            'provider_name' => 'Erfundene Fachperson',
            'recommendation' => Recommendation::Continue->value,
        ];
    }
}
