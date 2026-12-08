<?php

namespace Database\Factories;

use App\Models\SecondTalkPlan;
use App\Models\TransitionStudent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundene Planung des zweiten Übertrittsgesprächs (#114).
 *
 * @extends Factory<SecondTalkPlan>
 */
class SecondTalkPlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_student_id' => TransitionStudent::factory(),
            'secondary_teacher_name' => 'Erfundene Sek-Lehrperson',
            'secondary_teacher_email' => 'sek.lehrperson@example.org',
            'scheduled_at' => '2027-03-15 14:00:00',
            'place' => 'Schulhaus Beispiel, Zimmer 12',
        ];
    }
}
