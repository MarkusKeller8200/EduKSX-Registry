<?php

namespace Tests\Unit;

use App\Support\Quantity;
use PHPUnit\Framework\TestCase;

/** Einzahl nur bei genau 1 (#853, #856). */
final class QuantityTest extends TestCase
{
    public function test_einzahl_nur_bei_genau_eins(): void
    {
        $this->assertSame(['0 Zeilen', '1 Zeile', '2 Zeilen', '21 Zeilen'], array_map(
            fn (int $count): string => Quantity::of($count, 'Zeile', 'Zeilen'), [0, 1, 2, 21],
        ));
    }
}
