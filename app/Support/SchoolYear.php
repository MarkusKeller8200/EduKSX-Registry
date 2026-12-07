<?php

namespace App\Support;

use EduKSX\Core\Settings\Settings;

/**
 * Schuljahr nach EduKSX-UI Guideline §6.1 (DS18, #56): kurz «SJ 27/28» für Tabellen, Namen, Knöpfe und Filter, lang
 * «Schuljahr 2027/28» für Titel, Fliesstext und Dokumente, jeweils mit geschütztem Leerzeichen. Gespeichert wird nur das
 * Startjahr (`school_year_start`). Gleiche Testfälle wie `formatSchoolYear()`/`schoolYearOf()` in `@eduksx/ui`.
 *
 * Stichtag (#56, #63): Einstellung `school_year.cutoff` der Administration, Vorgabe `registry.school_year.cutoff`
 * (REGISTRY_SCHOOL_YEAR_CUTOFF, «MM-TT», 1. August). Ein zentrales Modul mit Schuljahresdaten gibt es noch nicht.
 */
final class SchoolYear
{
    public static function format(int $start, string $style = 'kurz'): string
    {
        $two = fn (int $n): string => str_pad((string) ($n % 100), 2, '0', STR_PAD_LEFT);

        return $style === 'lang'
            ? "Schuljahr\u{00A0}{$start}/".$two($start + 1)
            : "SJ\u{00A0}".$two($start).'/'.$two($start + 1);
    }

    /** Startjahr zu einem Datum (Kalenderdatum in Europe/Zurich); ohne Angabe gilt der eingestellte Stichtag. */
    public static function of(\DateTimeInterface $date, ?int $month = null, ?int $day = null): int
    {
        if ($month === null || $day === null) {
            ['month' => $month, 'day' => $day] = self::cutoff();
        }
        $local = \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone('Europe/Zurich'));
        $y = (int) $local->format('Y');
        $after = (int) $local->format('n') > $month
            || ((int) $local->format('n') === $month && (int) $local->format('j') >= $day);

        return $after ? $y : $y - 1;
    }

    /** Startjahr des laufenden Schuljahrs (heute, Europe/Zurich). */
    public static function current(): int
    {
        return self::of(now());
    }

    /**
     * Eingestellter Stichtag; ungültige Angaben fallen auf den 1. August zurück, damit ein Tippfehler in der Umgebung
     * die Berechnung nicht verschiebt.
     *
     * @return array{month: int, day: int}
     */
    public static function cutoff(): array
    {
        // Einstellung (#63): Wert der Administration, sonst REGISTRY_SCHOOL_YEAR_CUTOFF, sonst 08-01
        try {
            $value = trim(app(Settings::class)->string('school_year.cutoff'));
        } catch (\Throwable) {
            $value = trim((string) config('registry.school_year.cutoff', '08-01'));
        }
        if (preg_match('/^(\d{1,2})-(\d{1,2})$/', $value, $m) === 1) {
            $month = (int) $m[1];
            $day = (int) $m[2];
            if (checkdate($month, $day, 2001)) {
                return ['month' => $month, 'day' => $day];
            }
        }

        return ['month' => 8, 'day' => 1];
    }
}
