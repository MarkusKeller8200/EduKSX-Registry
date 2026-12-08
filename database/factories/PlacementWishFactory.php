<?php

namespace Database\Factories;

use App\Models\PlacementWish;
use App\Models\TransitionStudent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundener Einteilungswunsch der Eltern (#115).
 *
 * @extends Factory<PlacementWish>
 */
class PlacementWishFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_student_id' => TransitionStudent::factory(),
            'kind' => 'school_house',
            'content' => 'Erfundener Wunsch: Schulhaus Beispiel',
            'received_on' => '2027-03-01',
        ];
    }
}
