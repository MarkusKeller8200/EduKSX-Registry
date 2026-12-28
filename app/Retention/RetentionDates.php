<?php

namespace App\Retention;

use App\Career\TransitionTakeover;
use App\Models\TransitionRound;
use Carbon\CarbonImmutable;

/**
 * Fälligkeiten der Löschfristen (#22). Stichtag C ist für alle Kategorien der Beginn des Sek-Schuljahrs der
 * Einschulung (school_year_start und Stichtag aus SchoolYear::cutoff, Vorgabe 1. August, 00:00 Europe/Zurich), nie
 * closed_at: Wiederöffnen und erneuter Abschluss verschieben keine Frist (Auflagen 144, 901, 914). Dauern aus
 * config/registry.php › retention (A1–A8, beschlossen am 26. und 28.12.2026).
 */
final class RetentionDates
{
    public const TIMEZONE = 'Europe/Zurich';

    /** Stichtag C: Beginn des Sek-Schuljahrs der Einschulung (A1). */
    public static function cutoff(TransitionRound $round): CarbonImmutable
    {
        return CarbonImmutable::instance(TransitionTakeover::schoolYearBegin($round))->setTimezone(self::TIMEZONE)->startOfDay();
    }

    /** Alle Daten des Kindes: C + 3 Monate (Entscheid 26.12.2026, Auflage 1628). */
    public static function personalDue(TransitionRound $round): CarbonImmutable
    {
        return self::cutoff($round)->addMonths(self::int('personal_months_after_cutoff', 3));
    }

    /** @return array{0: int, 1: int} Monat und Tag der Frist für die Rückseite */
    public static function specialNeedsDay(): array
    {
        $value = (string) config('registry.retention.special_needs_on', '10-31');

        return preg_match('/^(\d{1,2})-(\d{1,2})$/', $value, $m) === 1 && checkdate((int) $m[1], (int) $m[2], 2001)
            ? [(int) $m[1], (int) $m[2]] : [10, 31];
    }

    /** K4 (Rückseite): 31.10. 00:00 im Jahr des Sek-Beginns (U14, A2). */
    public static function specialNeedsDue(TransitionRound $round): CarbonImmutable
    {
        [$month, $day] = self::specialNeedsDay();

        return CarbonImmutable::create($round->school_year_start, $month, $day, 0, 0, 0, self::TIMEZONE)
            ?? throw new \LogicException('Frist der Beilage «Fördermassnahmen» ungültig.');
    }

    /** Arbeitsstände der Einschulung (Wünsche, Planung, Termine, Prüfstand, Versandprotokoll): C + 30 Tage. */
    public static function roundDue(TransitionRound $round): CarbonImmutable
    {
        return self::cutoff($round)->addDays(self::int('round_days_after_cutoff', 30));
    }

    /**
     * Namen aus dem Elternzugang, die sich keinem Kind zuordnen lassen: 30 Tage nach der Frist «Einteilungsgesuche bis»,
     * spätestens mit den übrigen Wünschen (#746, Auflage 1998).
     */
    public static function unassignedWishesDue(TransitionRound $round): CarbonImmutable
    {
        $due = $round->placement_requests_due_on;
        $last = self::roundDue($round);

        return $due === null ? $last : CarbonImmutable::parse($due->toDateString(), self::TIMEZONE)
            ->addDays(self::int('unassigned_wishes_days_after_deadline', 30) + 1)->min($last);
    }

    /** Versandprotokoll allgemein: C + 30 Tage (Auflagen 89, 187). */
    public static function emailDue(TransitionRound $round): CarbonImmutable
    {
        return self::cutoff($round)->addDays(self::int('email_days_after_cutoff', 30));
    }

    /** Nachweis der digitalen Unterschrift: mit den übrigen Daten des Kindes (Entscheid 26.12.2026). */
    public static function signatureProofDue(TransitionRound $round): CarbonImmutable
    {
        return self::personalDue($round);
    }

    /** Klassenlehrpersonen Primar (transition_teachers): C + 3 Monate (A7, Auflage 146). */
    public static function teachersDue(TransitionRound $round): CarbonImmutable
    {
        return self::cutoff($round)->addMonths(self::int('teachers_months_after_cutoff', 3));
    }

    /** Import-Läufe mit Spaltennamen der Datei (import_runs): C + 30 Tage (Auflage 136). */
    public static function importRunsDue(TransitionRound $round): CarbonImmutable
    {
        return self::cutoff($round)->addDays(self::int('import_run_days_after_cutoff', 30));
    }

    public static function int(string $key, int $default): int
    {
        $value = config('registry.retention.'.$key, $default);

        return is_numeric($value) ? max(0, (int) $value) : $default;
    }
}
