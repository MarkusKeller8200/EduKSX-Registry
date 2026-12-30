<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Standards\StandardSettings;
use App\Support\Organization;
use App\Support\SchoolHolidays;
use Closure;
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
    private const NAME = 'Name: höchstens '.SchoolHolidays::MAX_NAME.' Zeichen, ohne Web-Adresse und ohne «<» oder «>». Nach einem Punkt steht ein Leerzeichen.';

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
            'periods.*.name' => ['required', 'string', 'max:'.SchoolHolidays::MAX_NAME, fn (string $attribute, mixed $value, Closure $fail) => is_string($value) && SchoolHolidays::validName(trim($value)) ? null : $fail(self::NAME)],
            'periods.*.from' => ['required', 'date_format:Y-m-d', "after_or_equal:{$year}-08-01", 'before_or_equal:'.($year + 1).'-07-31'],
            'periods.*.until' => ['required', 'date_format:Y-m-d', 'after_or_equal:periods.*.from', 'before_or_equal:'.($year + 1).'-12-31'],
        ], [
            'periods' => 'Höchstens '.SchoolHolidays::MAX_PERIODS.' Abschnitte je Schuljahr.',
            'periods.*.name' => self::NAME,
            'periods.*.from' => 'Der Beginn liegt zwischen 1. August '.$year.' und 31. Juli '.($year + 1).'.',
            'periods.*.until' => 'Das Ende liegt am Beginn oder danach.',
        ]);
        if ($settings->locked(SchoolHolidays::SETTING) !== null) {
            throw ValidationException::withMessages(['periods' => 'Der Server gibt den Wert vor.']);
        }
        // direkt lesen: Was sich nicht lesen lässt, darf beim Speichern nicht still wegfallen
        $text = $settings->string(SchoolHolidays::SETTING);
        if (($problem = SchoolHolidays::problem($text, false)) !== null) {
            throw ValidationException::withMessages(['periods' => 'In den bisherigen Ferien stimmt eine Zeile nicht: '.$problem.' Stellen Sie die Ferien unter «Standardwerte» zurück und erfassen Sie sie neu.']);
        }
        $years = SchoolHolidays::years(SchoolHolidays::parse($text));
        $years[$year] = array_map(fn (array $row): array => [
            'name' => trim($row['name']), 'from' => Carbon::parse($row['from'])->startOfDay(), 'to' => Carbon::parse($row['until'])->startOfDay(),
        ], $data['periods']);
        $text = SchoolHolidays::render(array_merge(...$years));
        if (($problem = SchoolHolidays::problem($text, false)) !== null) {
            throw ValidationException::withMessages(['periods' => $problem]);
        }
        $changed = $standards->set([SchoolHolidays::SETTING => $text], (string) $request->user()?->getAuthIdentifier());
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
