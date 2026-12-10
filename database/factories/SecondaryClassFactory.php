<?php

namespace Database\Factories;

use App\Models\SecondaryClass;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionRound;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundene 1.-Sek-Klasse einer Einschulung (#31), ohne Abteilung im Namen (Auflage 526).
 *
 * @extends Factory<SecondaryClass>
 */
class SecondaryClassFactory extends Factory
{
    private static int $next = 0;

    public function definition(): array
    {
        $index = self::$next++;

        return [
            'transition_round_id' => TransitionRound::factory(),
            'secondary_school_house_id' => SecondarySchoolHouse::factory(),
            'name' => '1'.chr(ord('a') + $index % 26).($index >= 26 ? (string) intdiv($index, 26) : ''),
            'division' => null,
            'sort_order' => 0,
        ];
    }
}
