<?php

namespace Database\Factories;

use App\Models\BoardHearing;
use App\Models\TransitionStudent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundener Anhörungstermin vor der Schulpflege (#203).
 *
 * @extends Factory<BoardHearing>
 */
class BoardHearingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_student_id' => TransitionStudent::factory(),
            'scheduled_at' => '2027-05-10 17:00:00',
            'place' => 'Schulhaus Beispiel, Sitzungszimmer',
            'school_head_name' => 'Erfundene Schulleitung',
            'school_head_email' => 'schulleitung@example.org',
            'secondary_teacher_name' => 'Erfundene Sek-Lehrperson',
            'secondary_teacher_email' => 'sek.lehrperson@example.org',
        ];
    }
}
