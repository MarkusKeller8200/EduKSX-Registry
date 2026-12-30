<?php

namespace Tests\Unit;

use App\Standards\ThreeWay;
use PHPUnit\Framework\TestCase;

/** Drei-Wege-Vergleich nach Absätzen (#961). */
final class ThreeWayTest extends TestCase
{
    /** @return list<string> */
    private static function kinds(?string $base, string $standard, string $own): array
    {
        return array_column(ThreeWay::compare($base, $standard, $own), 'kind');
    }

    public function test_wer_hat_geaendert(): void
    {
        $this->assertSame(['same', 'standard', 'same', 'own', 'same'], self::kinds("A\n\nB\n\nC\n\nD\n\nE", "A\n\nB neu\n\nC\n\nD\n\nE", "A\n\nB\n\nC\n\nD eigen\n\nE"));
        // nebeneinander, gleich viele Absätze: einzeln wählbar
        $this->assertSame(['standard', 'own', 'both'], self::kinds("A\n\nB\n\nC", "A neu\n\nB\n\nC neu", "A\n\nB eigen\n\nC eigen"));
        // von beiden gleich geändert
        $this->assertSame(['same', 'same'], self::kinds("A\n\nB", "A\n\nB neu", "A\n\nB neu"));
        $this->assertSame(['same', 'standard'], self::kinds('A', "A\n\nNeu", 'A'));
        $this->assertSame(['own', 'same'], self::kinds("A\n\nB", "A\n\nB", 'B'));
        $this->assertSame(['same', 'unknown'], self::kinds(null, "A\n\nB", "A\n\nC"));
        $this->assertSame([], self::kinds('', '', ''));
        $this->assertSame(['own'], self::kinds('', '', 'Eigen'));
    }

    public function test_zusammensetzen(): void
    {
        $chunks = ThreeWay::compare("A\n\nB\n\nC\n\nD", "A\n\nB neu\n\nC\n\nD\n\nE", "A\n\nB\n\nC eigen\n\nD");
        $this->assertSame("A\n\nB\n\nC eigen\n\nD", ThreeWay::merge($chunks, []));
        $this->assertSame("A\n\nB neu\n\nC eigen\n\nD", ThreeWay::merge($chunks, [1]));
        $this->assertSame("A\n\nB neu\n\nC\n\nD\n\nE", ThreeWay::merge($chunks, array_keys($chunks)));
    }

    public function test_nur_leerzeilen_und_zeilenenden(): void
    {
        $chunks = ThreeWay::compare("A\n\nB", "A\n\nB", "A\n\n\nB");
        $this->assertSame(['own'], array_column($chunks, 'kind'));
        $this->assertSame("A\n\n\nB", ThreeWay::merge($chunks, []));
        $this->assertSame("A\n\nB", ThreeWay::merge($chunks, [0]));
        $this->assertCount(2, ThreeWay::compare(null, "A\n\nB", "A\r\n\r\nC"));
    }

    public function test_sehr_lange_texte_bleiben_vergleichbar(): void
    {
        $text = fn (string $mark): string => implode("\n\n", array_map(fn (int $i): string => $mark.$i, range(1, 7000)));
        $start = microtime(true);
        $chunks = ThreeWay::compare($text('a'), $text('b'), $text('c'));
        $this->assertLessThan(2, microtime(true) - $start);
        $this->assertSame($text('b'), ThreeWay::merge($chunks, array_keys($chunks)));
    }
}
