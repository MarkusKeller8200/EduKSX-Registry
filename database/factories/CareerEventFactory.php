<?php

namespace Database\Factories;

use App\Models\CareerEvent;
use App\Models\Learner;
use App\Support\SchoolYear;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<CareerEvent>
 */
class CareerEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'learner_id' => Learner::factory(),
            'event_type' => 'entry',
            'occurred_on' => '2027-08-16',
            'school_year_start' => SchoolYear::of(Carbon::parse('2027-08-16')),
            'school_level' => 'secondary',
            'grade' => 1,
        ];
    }

    public function exit(string $on = '2028-07-10'): static
    {
        return $this->state([
            'event_type' => 'exit',
            'occurred_on' => $on,
            'school_year_start' => SchoolYear::of(Carbon::parse($on)),
            'school_level' => null,
            'grade' => null,
        ]);
    }
}
