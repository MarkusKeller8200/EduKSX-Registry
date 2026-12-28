<?php

namespace App\Support;

/** Zahl mit Einzahl oder Mehrzahl ausgeschrieben, z. B. «1 Gespräch», «3 Gespräche» (#853, #856); im Browser `plural()` in lib/class-review.ts. */
final class Quantity
{
    public static function of(int $count, string $one, string $many): string
    {
        return $count.' '.($count === 1 ? $one : $many);
    }
}
