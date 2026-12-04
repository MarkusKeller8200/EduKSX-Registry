<?php

namespace Database\Factories;

use App\Models\AccessLink;
use App\Models\OneTimeCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OneTimeCode>
 */
class OneTimeCodeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'access_link_id' => AccessLink::factory(),
            'code_hash' => hash_hmac('sha256', (string) fake()->numberBetween(100000, 999999), 'test'),
            'expires_at' => now()->addMinutes(10),
        ];
    }
}
