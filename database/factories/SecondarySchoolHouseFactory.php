<?php

namespace Database\Factories;

use App\Models\SecondarySchoolHouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundenes Sek-Schulhaus (#31); feste Namen ohne Ortsbezug (Auflage 540).
 *
 * @extends Factory<SecondarySchoolHouse>
 */
class SecondarySchoolHouseFactory extends Factory
{
    private const NAMES = ['Ahorn', 'Birke', 'Eiche', 'Linde', 'Ulme', 'Weide', 'Esche', 'Buche'];

    private static int $next = 0;

    public function definition(): array
    {
        $index = self::$next++;

        return [
            'name' => 'Schulhaus '.self::NAMES[$index % count(self::NAMES)].($index >= count(self::NAMES) ? ' '.intdiv($index, count(self::NAMES)) : ''),
            'sort_order' => 0,
        ];
    }
}
