<?php

namespace App\Support;

use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ferien der Schule (#329, U73) aus der Einstellung «Ferien der Schule» (Rubrik «Stufenübertritt»): je Zeile
 * «Name TT.MM.JJJJ–TT.MM.JJJJ», z. B. «Sportferien 15.02.2027–26.02.2027». Nur für Hinweise im Terminplan: fällt ein
 * Termin in die Ferien oder auf ein Wochenende, zeigt die Registry eine Warnung (nie blockierend). Keine Personendaten.
 */
final class SchoolHolidays
{
    public const SETTING = 'school.holidays';

    /** Eine Zeile: Name, Beginn, Ende (Bindestrich, Gedankenstrich oder «bis»). */
    private const LINE = '(.*?\S)\s+(\d{1,2}\.\d{1,2}\.\d{4})\s*(?:–|-|bis)\s*(\d{1,2}\.\d{1,2}\.\d{4})';

    /** Ganzer Wert: eine oder mehrere Zeilen (für die Prüfung der Einstellung). */
    public const PATTERN = '#\A(?:[ \t]*'.self::LINE.'[ \t]*(?:\R|\z))+\z#u';

    /**
     * Ferien aus der Einstellung; unlesbare Zeilen werden übergangen.
     *
     * @return list<array{name: string, from: Carbon, to: Carbon}>
     */
    public static function periods(): array
    {
        try {
            $value = app(Settings::class)->string(self::SETTING);
        } catch (Throwable $e) {
            Log::warning('Ferien der Schule aus den Einstellungen nicht lesbar.', ['exception' => $e::class]);

            return [];
        }

        return self::parse($value);
    }

    /**
     * @return list<array{name: string, from: Carbon, to: Carbon}>
     */
    public static function parse(string $value): array
    {
        $periods = [];
        foreach (preg_split('/\R/u', $value) ?: [] as $line) {
            if (preg_match('#^\s*'.self::LINE.'\s*$#u', $line, $m) !== 1) {
                continue;
            }
            $from = self::date($m[2]);
            $to = self::date($m[3]);
            if ($from === null || $to === null || $to->lt($from)) {
                continue;
            }
            $periods[] = ['name' => $m[1], 'from' => $from, 'to' => $to];
        }

        return $periods;
    }

    /**
     * Warnung für einen Termin: Ferien oder Wochenende; null, wenn keine.
     *
     * @param  list<array{name: string, from: Carbon, to: Carbon}>|null  $periods  null = aus der Einstellung
     */
    public static function warning(Carbon $date, ?array $periods = null): ?string
    {
        foreach ($periods ?? self::periods() as $period) {
            if ($date->betweenIncluded($period['from']->copy()->startOfDay(), $period['to']->copy()->endOfDay())) {
                return 'liegt in den '.$period['name'].' ('.$period['from']->format('d.m.').'–'.$period['to']->format('d.m.Y').')';
            }
        }
        if ($date->isWeekend()) {
            return 'liegt auf einem Wochenende ('.($date->isSaturday() ? 'Samstag' : 'Sonntag').')';
        }

        return null;
    }

    private static function date(string $value): ?Carbon
    {
        [$day, $month, $year] = array_map('intval', explode('.', $value));
        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return Carbon::create($year, $month, $day)?->startOfDay();
    }
}
