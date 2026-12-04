<?php

namespace Database\Factories;

use App\Models\PlacementDecision;
use App\Models\TransitionStudent;
use App\Transition\Division;
use App\Transition\ParentConsent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundener Zuteilungsentscheid ZE1.
 *
 * @extends Factory<PlacementDecision>
 */
class PlacementDecisionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_student_id' => TransitionStudent::factory(),
            'stage' => 1,
            'status' => 'draft',
            'division' => fake()->randomElement([Division::A->value, Division::B->value, Division::C->value]),
            'remark' => 'Erfundene Bemerkung zum Antrag.',
            'conversation_held_on' => '2027-02-15',
            'conversation_remark' => 'Erfundene Bemerkung zum Gespräch.',
            'parent_consent' => ParentConsent::Agreed->value,
            'parents_declared_on' => '2027-02-15',
        ];
    }
}
