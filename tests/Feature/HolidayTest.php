<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Models\StandardBase;
use App\Models\TransitionRound;
use App\Standards\StandardCatalog;
use App\Standards\StandardRules;
use App\Standards\Standards;
use App\Standards\ThreeWay;
use App\Support\SchoolHolidays;
use App\Transition\Overview\ScheduleView;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use Tests\TestCase;

/** Ferien je Schuljahr (#966). */
final class HolidayTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/ferien';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-15 10:00'));
    }

    /** @return list<array{name: string, from: string, until: string}> */
    private static function sport(string $from = '2028-02-14', string $until = '2028-02-25'): array
    {
        return [['name' => 'Sportferien', 'from' => $from, 'until' => $until]];
    }

    public function test_standard_nach_dem_ferienkalender(): void
    {
        $standard = (string) app(Settings::class)->definition(SchoolHolidays::SETTING)->defaultValue();
        $this->assertNull(SchoolHolidays::problem($standard));
        $years = SchoolHolidays::years(SchoolHolidays::parse($standard));
        $this->assertSame($standard, SchoolHolidays::render(SchoolHolidays::parse($standard)));
        $this->assertSame(range(2026, 2032), array_keys($years));
        foreach ($years as $year => $periods) {
            $names = array_column($periods, 'name');
            // Sportferien legt die Schule fest; nur 2027 ist seit #562 vorgegeben
            $this->assertSame($year === 2026, in_array('Sportferien', $names, true));
            foreach ($periods as $period) {
                if (str_ends_with($period['name'], 'ferien')) {
                    $this->assertTrue($period['from']->isMonday() && $period['to']->isFriday(), $period['name'].' '.$year);
                }
            }
        }
    }

    public function test_nur_mit_recht_und_frischem_zweitem_faktor(): void
    {
        $this->signIn('secretariat');
        $this->get(self::URL)->assertForbidden();
        $this->put(self::URL.'/2027', ['periods' => []])->assertForbidden();
        $this->signIn('admin');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subHour()->getTimestamp()]);
        $this->get(self::URL)->assertOk();
        $this->put(self::URL.'/2027', ['periods' => []]);
        $this->assertDatabaseMissing('settings', ['key' => SchoolHolidays::SETTING]);
    }

    public function test_schuljahr_aendern_laesst_die_anderen_und_zurueck_zum_standard(): void
    {
        $this->signIn('admin');
        $before = SchoolHolidays::years(SchoolHolidays::periods());
        $rows = array_map(fn (array $p): array => ['name' => $p['name'], 'from' => $p['from']->toDateString(), 'until' => $p['to']->toDateString()], $before[2027]);
        $this->put(self::URL.'/2027', ['periods' => [...$rows, ...self::sport()]])->assertSessionHasNoErrors()->assertSessionHas('status', 'Ferien gespeichert.');

        $after = SchoolHolidays::years(SchoolHolidays::periods());
        $this->assertSame('Sportferien', $after[2027][2]['name']);   // nach Datum eingereiht
        $this->assertEquals(array_diff_key($before, [2027 => 1]), array_diff_key($after, [2027 => 1]));
        $this->assertSame('liegt in den Sportferien (14.02.–25.02.2028)', SchoolHolidays::warning(Carbon::parse('2028-02-16')));
        $this->assertDatabaseHas('standard_bases', ['kind' => StandardBase::SETTING, 'item_key' => SchoolHolidays::SETTING]);
        $this->get(self::URL)->assertInertia(fn (AssertableInertia $page) => $page->component('admin/ferien')->has('years', 8)
            ->where('years.0.past', false)->has('years.1.periods', 7)->has('years.1.standard', 6)->has('years.7.standard', 0));

        $this->put(self::URL.'/2027', ['periods' => $rows])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('settings', ['key' => SchoolHolidays::SETTING]);
    }

    public function test_fehlerhafte_eingaben(): void
    {
        $this->signIn('admin');
        foreach ([
            'periods.0.from' => self::sport('2027-02-15', '2027-02-26'),   // anderes Schuljahr
            'periods.0.until' => self::sport('2028-02-25', '2028-02-14'),
            'periods.0.name' => [['name' => "Ferien\nX 01.01.2028–02.01.2028"] + self::sport()[0]],
            'periods' => array_fill(0, SchoolHolidays::MAX_PERIODS + 1, self::sport()[0]),
        ] as $field => $periods) {
            $this->put(self::URL.'/2027', ['periods' => $periods])->assertSessionHasErrors($field);
        }
        $item = StandardCatalog::items()[SchoolHolidays::SETTING];
        foreach (['Sportferien 31.02.2028–01.03.2028', 'Sportferien 25.02.2028–14.02.2028', 'Frei', '<b> 14.02.2028–25.02.2028'] as $text) {
            try {
                StandardRules::check($item, SchoolHolidays::SETTING, $text);
                $this->fail($text);
            } catch (InvalidArgumentException) {
                $this->assertDatabaseMissing('settings', ['key' => SchoolHolidays::SETTING]);
            }
        }
        // bisherige Werte ohne Absätze bleiben gültig, in einheitlicher Form
        $old = "Sportferien 15.02.2027–26.02.2027\nHerbstferien 11.10.2027–22.10.2027";
        $this->assertSame(str_replace("\n", "\n\n", $old), StandardRules::check($item, SchoolHolidays::SETTING, $old));
        $this->assertNotNull(SchoolHolidays::problem(str_repeat("Sportferien 15.02.2027–26.02.2027\n", 400)));
    }

    public function test_namen_ohne_web_adressen(): void
    {
        foreach (['1. August', 'Auffahrt, Brücke', "Knabenschiessen & Chilbi's", 'Weiterbildung: schulfrei', 'Brücke – Auffahrt', 'Schulsilvester!', 'Tag der «Offenen Tür»'] as $name) {
            $this->assertTrue(SchoolHolidays::validName($name), $name);
        }
        foreach (['www.beispiel.example', 'Ferien boese.ch', 'boese.eu', 'bit.ly/abc', 'boese.swiss/x', 'https://boese.example', '<b>Frei</b>', "Frei\n", ' Frei', ''] as $name) {
            $this->assertFalse(SchoolHolidays::validName($name), $name);
        }
        $this->signIn('admin');
        $this->put(self::URL.'/2027', ['periods' => [['name' => 'Infos boese.ch'] + self::sport()[0]]])->assertSessionHasErrors('periods.0.name');
    }

    public function test_unlesbare_bisherige_ferien_gehen_beim_speichern_nicht_still_verloren(): void
    {
        $this->signIn('admin');
        // z. B. nach einer strengeren Prüfregel
        app(Settings::class)->set([SchoolHolidays::SETTING => 'Sportferien 15.02.2027–26.02.2027']);
        DB::table('settings')->where('key', SchoolHolidays::SETTING)->update(['value' => json_encode("Sportferien 15.02.2027–26.02.2027\nHerbst irgendwann")]);
        app(Settings::class)->flush();
        $this->put(self::URL.'/2027', ['periods' => self::sport()])->assertSessionHasErrors('periods');
        $this->assertStringContainsString('Herbst irgendwann', app(Settings::class)->string(SchoolHolidays::SETTING));
    }

    public function test_frueher_erfasste_namen_bleiben_beim_speichern_und_vergleichen(): void
    {
        $this->signIn('admin');
        $old = 'Lager siehe schule.example 15.02.2027–26.02.2027';
        app(Settings::class)->set([SchoolHolidays::SETTING => $old]);
        $this->put(self::URL.'/2027', ['periods' => self::sport()])->assertSessionHasNoErrors();
        $this->assertStringContainsString($old, app(Settings::class)->string(SchoolHolidays::SETTING));
        $page = app(Standards::class)->compare($item = StandardCatalog::items()[SchoolHolidays::SETTING]);
        $this->assertCount(7, $page['fields'][0]['chunks']);
        // beim Übernehmen nennt die Meldung die Zeile, die zuerst unter «Ferien» zu ändern ist; bis dahin bleibt alles
        try {
            app(Standards::class)->take($item, [SchoolHolidays::SETTING => [6]], $page['stamp'], null);
            $this->fail('Meldung fehlt.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Lager siehe', $e->getMessage());
        }
        $this->put(self::URL.'/2026', ['periods' => [['name' => 'Lager', 'from' => '2027-02-15', 'until' => '2027-02-26']]])->assertSessionHasNoErrors();
        $stamp = app(Standards::class)->compare($item)['stamp'];
        app(Standards::class)->take($item, [SchoolHolidays::SETTING => [6]], $stamp, null);
        $years = SchoolHolidays::years(SchoolHolidays::periods());
        $this->assertSame([2026, 2027, 2032], array_keys($years));
    }

    public function test_historie_nur_mit_geaendert(): void
    {
        $this->signIn('admin');
        $this->put(self::URL.'/2027', ['periods' => [['name' => 'Projektwoche'] + self::sport()[0]]])->assertSessionHasNoErrors();
        $changes = (string) DB::table(DataChanges::table())->where('subject_id', SchoolHolidays::SETTING)->value('changes');
        $this->assertStringContainsString('changed', $changes);
        $this->assertStringNotContainsString('Projektwoche', $changes);
    }

    public function test_vergleich_je_schuljahr_behaelt_eigene_sportferien(): void
    {
        $this->signIn('admin');
        // alter Text ohne Absätze: ein eigenes und ein vergangenes Schuljahr
        app(Settings::class)->set([SchoolHolidays::SETTING => "Sportferien 14.02.2028–25.02.2028\nHerbstferien 05.10.2026–16.10.2026"]);
        $chunks = app(Standards::class)->compare(StandardCatalog::items()[SchoolHolidays::SETTING])['fields'][0]['chunks'];
        $this->assertCount(7, $chunks);   // je Schuljahr eine Stelle
        $own = array_find_key($chunks, fn (array $chunk): bool => str_contains(implode('', $chunk['own']), 'Sportferien 14.02.2028'));
        $text = ThreeWay::merge($chunks, array_values(array_diff(array_keys($chunks), [$own])));
        $years = SchoolHolidays::years(SchoolHolidays::parse($text));
        $this->assertSame(range(2026, 2032), array_keys($years));
        $this->assertSame(['Sportferien'], array_column($years[2027], 'name'));
    }

    public function test_terminplan_zeigt_nur_die_ferien_rund_um_die_einschulung(): void
    {
        $names = fn (array $rows): array => [count($rows), $rows[0]['from'], end($rows)['from']];
        $round = TransitionRound::factory()->open()->create(['school_year_start' => 2027]);
        $this->assertSame([9, '2026-10-05', '2027-12-20'], $names(ScheduleView::holidays($round)));
        $this->assertSame([12, '2026-10-05', '2028-06-05'], $names(ScheduleView::holidays()));
    }
}
