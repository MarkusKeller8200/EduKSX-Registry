<?php

namespace App\Support;

use App\Mail\Templates\MailTemplates;
use EduKSX\Core\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ferien der Schule (#329, U73) aus der Einstellung «Ferien der Schule» (Administration › Ferien, #966): je Zeile
 * «Name TT.MM.JJJJ–TT.MM.JJJJ», z. B. «Sportferien 15.02.2027–26.02.2027», ein Absatz je Schuljahr, damit sich Schuljahre einzeln
 * mit dem Standard vergleichen lassen. Nur für Hinweise im Terminplan: fällt ein
 * Termin in die Ferien oder auf ein Wochenende, zeigt die Registry eine Warnung (nie blockierend). Keine Personendaten.
 */
final class SchoolHolidays
{
    public const SETTING = 'school.holidays';

    /** Eine Zeile: Name, Beginn, Ende (Bindestrich, Gedankenstrich oder «bis»). */
    private const LINE = '(.*?\S)\s+(\d{1,2}\.\d{1,2}\.\d{4})\s*(?:–|-|bis)\s*(\d{1,2}\.\d{1,2}\.\d{4})';

    /** Ganzer Wert: eine oder mehrere Zeilen (für die Prüfung der Einstellung). */
    public const PATTERN = '#\A(?:[ \t]*'.self::LINE.'[ \t]*(?:\R(?:[ \t]*\R)*|\z))+\z#u';

    public const GROUP = 'Ferien';

    public const MAX_NAME = 60;

    /** Abschnitte je Schuljahr */
    public const MAX_PERIODS = 20;

    /** z. B. «1. August», «Brücke – Auffahrt»; ohne Auszeichnung und Steuerzeichen */
    public const NAME_PATTERN = '/^[^\s<>\p{C}][^<>\p{C}]*$/Du';

    /** Ein Punkt mitten im Wort, z. B. «beispiel.eu» */
    private const DOMAIN = '/[\p{L}\p{N}\-]\.\p{L}{2}/u';

    private const MAX_LENGTH = 12_000;

    /** Quelle des Standards: Feriendaten der Volksschule, Festlegungen und Empfehlungen bis Schuljahr 2032/33 (Stand 26.06.2023) */
    public const SOURCE = 'https://www.zh.ch/de/bildung/bildungssystem/schulferien.html';

    /** Schuljahr eines Abschnitts: August bis Juli, nach dem Beginn */
    private const FIRST_MONTH = 8;

    public static function define(Settings $settings): void
    {
        $settings->define(self::SETTING, [
            'type' => 'text', 'label' => 'Ferien der Schule', 'max' => self::MAX_LENGTH, 'group' => self::GROUP, 'hint' => '',
            'default' => fn (): string => trim((string) file_get_contents(resource_path('lists/ferien.txt'))),
            'pattern' => self::PATTERN, 'pattern_hint' => 'Je Zeile «Name TT.MM.JJJJ–TT.MM.JJJJ», z. B. «Sportferien 15.02.2027–26.02.2027».',
        ]);
    }

    /**
     * Abschnitte nach Schuljahr (Jahr des Beginns), beides aufsteigend
     *
     * @param  list<array{name: string, from: Carbon, to: Carbon}>  $periods
     * @return array<int, list<array{name: string, from: Carbon, to: Carbon}>>
     */
    public static function years(array $periods): array
    {
        usort($periods, fn (array $a, array $b): int => [$a['from'], $a['to'], $a['name']] <=> [$b['from'], $b['to'], $b['name']]);
        $years = [];
        foreach ($periods as $period) {
            $years[$period['from']->year - ($period['from']->month < self::FIRST_MONTH ? 1 : 0)][] = $period;
        }

        return $years;
    }

    /** @param  list<array{name: string, from: Carbon, to: Carbon}>  $periods */
    public static function render(array $periods): string
    {
        return implode("\n\n", array_map(fn (array $year): string => implode("\n", array_map(
            fn (array $p): string => $p['name'].' '.$p['from']->format('d.m.Y').'–'.$p['to']->format('d.m.Y'), $year,
        )), self::years($periods)));
    }

    /** Der Name steht im Terminplan und im Kalender-Abo: keine Web-Adressen, viele Kalender machen daraus Links (Auflage 2367). */
    public static function validName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1 && ! MailTemplates::containsUrl($name) && preg_match(self::DOMAIN, $name) !== 1;
    }

    /**
     * Fehler im Text, sonst null: jede Zeile muss lesbar sein, damit nichts still verloren geht.
     *
     * @param  bool  $names  auch die Namen prüfen; früher erfasste Ferien durften jeden Namen haben und bleiben
     */
    public static function problem(string $text, bool $names = true): ?string
    {
        if (mb_strlen($text) > self::MAX_LENGTH) {
            return 'Die Ferien haben zusammen mehr als '.self::MAX_LENGTH.' Zeichen.';
        }
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $period = self::parse($line)[0] ?? null;
            if (trim($line) !== '' && ($period === null || $names && (mb_strlen($period['name']) > self::MAX_NAME || ! self::validName($period['name'])))) {
                return '«'.mb_strimwidth(trim($line), 0, 60, '…').'»: Name, Beginn oder Ende stimmt nicht.';
            }
        }

        return array_any(self::years(self::parse($text)), fn (array $year): bool => count($year) > self::MAX_PERIODS) ? 'Höchstens '.self::MAX_PERIODS.' Abschnitte je Schuljahr.' : null;
    }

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
