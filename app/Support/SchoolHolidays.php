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
                return match (true) {
                    $period['from']->isSameDay($period['to']) => 'fällt auf '.$period['name'].' ('.$period['to']->format('d.m.Y').')',
                    self::isHoliday($period) => 'liegt in den '.self::named($period),
                    default => 'liegt im Zeitraum '.self::named($period),
                };
            }
        }
        if ($date->isWeekend()) {
            return 'liegt auf einem Wochenende ('.self::weekday($date).')';
        }

        return null;
    }

    /**
     * Warnung für einen Zeitraum (#666): Überschneidung mit den Ferien, Beginn oder Ende auf einem Wochenende; null, wenn keine.
     * Ein einzelner freier Tag mitten im Zeitraum zählt nicht, nur als erster oder letzter Tag.
     *
     * @param  list<array{name: string, from: Carbon, to: Carbon}>|null  $periods  null = aus der Einstellung
     */
    public static function rangeWarning(Carbon $from, Carbon $until, ?array $periods = null): ?string
    {
        if ($from->isSameDay($until)) {
            return self::warning($from, $periods);
        }
        $parts = [];
        foreach ($periods ?? self::periods() as $period) {
            $single = $period['from']->isSameDay($period['to']);
            if ($single ? ! $period['from']->isSameDay($from) && ! $period['from']->isSameDay($until) : $period['to']->lt($from) || $period['from']->gt($until)) {
                continue;
            }
            if (! $period['from']->gt($from) && ! $period['to']->lt($until)) {
                // ganz in den Ferien: Wochenenden sagen nichts mehr aus
                return 'fällt vollständig in '.(self::isHoliday($period) ? 'die ' : '').self::named($period);
            }
            $parts[] = 'überschneidet sich mit '.(self::isHoliday($period) ? 'den ' : '').self::named($period);
        }
        foreach (['beginnt' => $from, 'endet' => $until] as $verb => $day) {
            if ($day->isWeekend()) {
                $parts[] = $verb.' an einem '.self::weekday($day);
            }
        }

        return $parts === [] ? null : implode(' und ', $parts);
    }

    /** @param  array{name: string, from: Carbon, to: Carbon}  $period */
    private static function isHoliday(array $period): bool
    {
        return str_ends_with($period['name'], 'ferien');
    }

    /** @param  array{name: string, from: Carbon, to: Carbon}  $period */
    private static function named(array $period): string
    {
        $dates = $period['from']->isSameDay($period['to']) ? $period['to']->format('d.m.Y') : $period['from']->format('d.m.').'–'.$period['to']->format('d.m.Y');

        return (self::isHoliday($period) ? $period['name'] : '«'.$period['name'].'»').' ('.$dates.')';
    }

    private static function weekday(Carbon $date): string
    {
        return $date->isSaturday() ? 'Samstag' : 'Sonntag';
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
