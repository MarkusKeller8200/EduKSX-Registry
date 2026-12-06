<?php

namespace Tests\Feature;

use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Statistics\SmallCounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Kleinzahlregel (#55, DS17, AD17): 1–4 als «small», rückrechenbare Totale als «secondary», 0 sichtbar. */
final class SmallCountsTest extends TestCase
{
    use RefreshDatabase;

    private const SMALL = ['suppressed' => 'small'];

    private const SECONDARY = ['suppressed' => 'secondary'];

    public function test_einzelwerte(): void
    {
        $this->assertSame(5, SmallCounts::threshold());
        $this->assertSame(0, SmallCounts::value(0));
        foreach ([1, 2, 3, 4] as $small) {
            $this->assertSame(self::SMALL, SmallCounts::value($small), (string) $small);
        }
        $this->assertSame(5, SmallCounts::value(5));
        $this->assertSame(123, SmallCounts::value(123));
    }

    public function test_spalte_mit_total(): void
    {
        // keine Zelle unterdrückt: Total sichtbar
        $this->assertSame(['cells' => ['a' => 5, 'b' => 0, 'c' => 12], 'total' => 17], SmallCounts::column(['a' => 5, 'b' => 0, 'c' => 12]));

        // eine Zelle unterdrückt: Total wäre rückrechenbar → sekundär unterdrückt
        $this->assertSame(['cells' => [7, self::SMALL, 0], 'total' => self::SECONDARY], SmallCounts::column([7, 3, 0]));

        // Total selbst unter der Schwelle
        $this->assertSame(['cells' => [self::SMALL, self::SMALL], 'total' => self::SMALL], SmallCounts::column([1, 2]));

        // leer bzw. nur Nullen
        $this->assertSame(['cells' => [], 'total' => 0], SmallCounts::column([]));
        $this->assertSame(['cells' => [0, 0], 'total' => 0], SmallCounts::column([0, 0]));
    }

    public function test_uebersicht_schickt_keine_rohwerte_unter_der_schwelle(): void
    {
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2031]);
        $large = TransitionClass::factory()->create(['transition_round_id' => $round->id]);
        TransitionStudent::factory()->count(6)->create(['transition_class_id' => $large->id]);
        $small = TransitionClass::factory()->create(['transition_round_id' => $round->id]);
        TransitionStudent::factory()->count(2)->create(['transition_class_id' => $small->id]);
        $this->signIn('admin');

        $response = $this->get('/admin')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/uebersicht')
            ->where('municipalities', function ($list) use ($large, $small): bool {
                $byName = collect($list)->keyBy('name');

                return $byName[$large->school->municipality->name]['students_count'] === 6
                    && $byName[$small->school->municipality->name]['students_count'] === self::SMALL;
            })
            // 8 wäre sichtbar, liesse aber die 2 aus 8 − 6 zurückrechnen
            ->where('totals.students', self::SECONDARY)
            ->where('totals.classes', 2));

        $props = [];
        $response->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = (array) $page->toArray()['props'];
        });
        $json = (string) json_encode([$props['municipalities'], $props['totals']]);
        $this->assertStringNotContainsString('"students_count":2', $json);
        $this->assertStringNotContainsString('"students":8', $json);
    }
}
