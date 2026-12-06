<?php

namespace App\Support;

/**
 * Schuljahr nach EduKSX-UI Guideline §6.1 (DS18, #56): kurz «SJ 27/28» für Tabellen, Namen, Knöpfe und Filter, lang
 * «Schuljahr 2027/28» für Titel, Fliesstext und Dokumente, jeweils mit geschütztem Leerzeichen. Gespeichert wird nur das
 * Startjahr (`school_year_start`). Gleiche Testfälle wie `formatSchoolYear()`/`schoolYearOf()` in `@eduksx/ui`.
 *
 * Der Stichtag ist hier noch der Parameter mit Vorgabe 1. August; die Einstellung dazu kommt mit dem PR
 * «Einstellungen» (KONZEPT-ADMIN Schritt 6).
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

    /** Startjahr zu einem Datum (Kalenderdatum in Europe/Zurich); Stichtag Vorgabe 1. August. */
    public static function of(\DateTimeInterface $date, int $month = 8, int $day = 1): int
    {
        $local = \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone('Europe/Zurich'));
        $y = (int) $local->format('Y');
        $after = (int) $local->format('n') > $month
            || ((int) $local->format('n') === $month && (int) $local->format('j') >= $day);

        return $after ? $y : $y - 1;
    }
}
