<?php

namespace Database\Factories;

use App\Models\ConversationAppointment;
use App\Models\TransitionStudent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundener Termin eines Zuteilungsgesprächs (#198).
 *
 * @extends Factory<ConversationAppointment>
 */
class ConversationAppointmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_student_id' => TransitionStudent::factory(),
            'scheduled_at' => '2027-01-20 16:30:00',
            'place' => 'Schulzimmer 6a',
        ];
    }
}
