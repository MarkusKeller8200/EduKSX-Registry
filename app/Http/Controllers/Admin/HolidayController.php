<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Standards\StandardSettings;
use App\Support\Organization;
use App\Support\SchoolHolidays;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Ferien (#966, Auflage 2367): Ferien je Schuljahr in Feldern. Der Standard folgt dem Ferienkalender des Kantons;
 * Sportferien legt jede Schule selbst fest. Recht `settings.write`, Änderungen mit frischem zweitem Faktor (Route).
 *
 * @phpstan-type PeriodRow array{name: string, from: string, until: string}
 */
class HolidayController extends Controller
{
    /** So viele Schuljahre über das letzte erfasste hinaus lassen sich ergänzen. */
    private const AHEAD = 1;

    public function index(Settings $settings): Response
    {
        $own = SchoolHolidays::years(SchoolHolidays::periods());
        $standard = SchoolHolidays::years(SchoolHolidays::parse((string) $settings->definition(SchoolHolidays::SETTING)->defaultValue()));
        $years = array_keys($own + $standard);
        sort($years);
        // laufendes Schuljahr und spätere zuerst, vergangene nur auf Wunsch
        $current = now()->year - (now()->month < 8 ? 1 : 0);
        $rows = [];
        foreach ([...$years, max([$current, ...$years]) + self::AHEAD] as $year) {
            $rows[] = [
                'year' => $year,
                'label' => $year.'/'.substr((string) ($year + 1), 2),
                'past' => $year < $current,
                'periods' => self::rows($own[$year] ?? []),
                'standard' => self::rows($standard[$year] ?? []),
            ];
        }

        return Inertia::render('admin/ferien', [
            'years' => $rows,
            'locked' => $settings->locked(SchoolHolidays::SETTING) !== null,
            'source' => SchoolHolidays::SOURCE,
            'compare' => '/admin/standardwerte/vergleich/'.SchoolHolidays::SETTING,
            'max' => ['name' => SchoolHolidays::MAX_NAME, 'periods' => SchoolHolidays::MAX_PERIODS],
        ]);
    }

    public function update(Request $request, Settings $settings, StandardSettings $standards, int $year): RedirectResponse
    {
        /** @var array{periods: list<PeriodRow>} $data */
        $data = $request->validate([
            'periods' => ['present', 'array', 'list', 'max:'.SchoolHolidays::MAX_PERIODS],
            'periods.*.name' => ['required', 'string', 'max:'.SchoolHolidays::MAX_NAME, 'regex:'.SchoolHolidays::NAME_PATTERN],
            'periods.*.from' => ['required', 'date_format:Y-m-d', "after_or_equal:{$year}-08-01", 'before_or_equal:'.($year + 1).'-07-31'],
            'periods.*.until' => ['required', 'date_format:Y-m-d', 'after_or_equal:periods.*.from', 'before_or_equal:'.($year + 1).'-12-31'],
        ], [
            'periods' => 'Höchstens '.SchoolHolidays::MAX_PERIODS.' Abschnitte je Schuljahr.',
            'periods.*.name' => 'Name: mit einem Buchstaben beginnen, höchstens '.SchoolHolidays::MAX_NAME.' Zeichen, nur Buchstaben, Zahlen, Punkt, Klammern, Schräg- und Bindestrich.',
            'periods.*.from' => 'Der Beginn liegt zwischen 1. August '.$year.' und 31. Juli '.($year + 1).'.',
            'periods.*.until' => 'Das Ende liegt am Beginn oder danach.',
        ]);
        if ($settings->locked(SchoolHolidays::SETTING) !== null) {
            throw ValidationException::withMessages(['periods' => 'Der Server gibt den Wert vor.']);
        }
        $years = SchoolHolidays::years(SchoolHolidays::periods());
        $years[$year] = array_map(fn (array $row): array => [
            'name' => trim($row['name']), 'from' => Carbon::parse($row['from'])->startOfDay(), 'to' => Carbon::parse($row['until'])->startOfDay(),
        ], $data['periods']);
        $changed = $standards->set([SchoolHolidays::SETTING => SchoolHolidays::render(array_merge(...$years))], (string) $request->user()?->getAuthIdentifier());
        if ($changed !== []) {
            SecurityLog::record('settings.updated', Organization::id(), ['keys' => $changed]);
        }

        return back()->with('status', $changed === [] ? 'Keine Änderung.' : 'Ferien gespeichert.');
    }

    /**
     * @param  list<array{name: string, from: Carbon, to: Carbon}>  $periods
     * @return list<PeriodRow>
     */
    private static function rows(array $periods): array
    {
        return array_map(fn (array $p): array => ['name' => $p['name'], 'from' => $p['from']->toDateString(), 'until' => $p['to']->toDateString()], $periods);
    }
}
