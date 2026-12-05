<?php

namespace Database\Factories;

use App\Models\EmailDispatch;
use App\Models\TransitionRound;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailDispatch>
 */
class EmailDispatchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_round_id' => TransitionRound::factory(),
            'message_type' => 'access_link',
            'recipient_email' => fake()->safeEmail(),
            'status' => 'sent',
            'sent_at' => now(),
        ];
    }
}
