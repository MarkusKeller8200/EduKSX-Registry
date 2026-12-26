<?php

namespace App\Documents;

use App\Models\TransitionRound;
use App\Support\RegistrySettings;
use App\Support\SchoolHolidays;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Platzhalter der Briefe (#579): Termine der Einschulung, Ferien der Schule, Ort, Demo und Kontakte. Jeder Termin und jede
 * Ferienzeit gibt es in drei Formen, die hier gemeinsam entstehen: `{x}` 02.03.2027, `{x_tag}` Di 02.03.2027,
 * `{x_lang}` 2. März 2027. Keine Angaben zu Kindern.
 *
 * @phpstan-type Entry array{0: string, 1: string, 2: string}
 */
final class LetterPlaceholders
{
    /** Termine der Einschulung: Platzhalter => [Spalte, Bedeutung]. */
    private const DATES = [
        'vorlage_versand' => ['template_sent_on', 'Versand der Excel-Vorlage an die Primarschulverwaltungen'],
        'datenlieferung' => ['data_delivery_due_on', 'Datenlieferung der Primarschulen bis'],
        'linkversand' => ['links_sent_on', 'Linkversand an die Klassenlehrpersonen'],
        'empfehlung' => ['assessment_due_on', 'Gesamtbeurteilung und Empfehlung bis'],
        'gymipruefung' => ['gymnasium_exam_on', 'Aufnahmeprüfung Gymnasium'],
        'einteilungsgesuche' => ['placement_requests_due_on', 'Einteilungsgesuche der Eltern bis'],
        'abschluss' => ['submission_due_on', 'Abschluss der Übertrittsformulare (Frist Zuteilungsentscheid 1)'],
        'unterschriften' => ['signatures_due_on', 'Frist Unterschriften der Eltern'],
        'einteilung_von' => ['placement_from_on', 'Einteilung durch die Sekundarschule von'],
        'einteilung_bis' => ['placement_to_on', 'Einteilung durch die Sekundarschule bis'],
        'beilagen' => ['attachments_due_on', 'Abgabe der Beilagen bis'],
        'zuteilungsbriefe' => ['decision_letters_on', 'Versand der Zuteilungsbriefe'],
        'umstufung' => ['first_regrading_on', 'Erster Umstufungstermin'],
    ];

    /** Zeitraum aus zwei Spalten. */
    private const RANGE = ['gespraeche_zeitraum' => ['transfer_talks_from_on', 'transfer_talks_to_on', 'Zeitraum der Übertrittsgespräche']];

    /** Nur Monat und Jahr. */
    private const MONTHS = [
        'vorinformation_monat' => ['pre_information_on', 'Monat der Vorinformation'],
        'zuteilungsbriefe_monat' => ['decision_letters_on', 'Monat der Zuteilungsbriefe'],
        'behoerdenentscheid_monat' => ['board_decision_due_on', 'Monat des Behördenentscheids bei Uneinigkeit'],
    ];

    /**
     * Ferien der Schule im Kalenderjahr des Schulbeginns: Platzhalter => [Bedeutung, Teile des Namens, Tage nach Ostern
     * (berechnet, wenn nicht erfasst)].
     */
    private const HOLIDAYS = [
        'sportferien' => ['Sportferien', ['sport'], null],
        'gruendonnerstag' => ['Gründonnerstag', ['gründonnerstag', 'gruendonnerstag'], -3],
        'ostern' => ['Ostern', ['oster'], null],
        'fruehlingsferien' => ['Frühlingsferien', ['frühling', 'fruehling'], null],
        'auffahrt' => ['Auffahrt', ['auffahrt'], 39],
        'pfingstmontag' => ['Pfingstmontag', ['pfingst'], null],
        'sommerferien' => ['Sommerferien', ['sommer'], null],
    ];

    private const CONTACTS = ['kontakt_administration' => 'Verantwortung Administration', 'kontakt_technik' => 'Verantwortung Technik'];

    private const CONTACT_FIELDS = ['funktion' => ['Funktion', 'Schulverwaltung'], 'name' => ['Name', 'Petra Beispiel'],
        'email' => ['E-Mail', 'verwaltung@sek-muster.example'], 'telefon' => ['Telefon', '044 000 00 00']];

    private const WEEKDAYS = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

    private const MONTH_NAMES = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    /**
     * Alle Platzhalter mit Bedeutung, erfundenem Beispiel und Gruppe der Legende.
     *
     * @return array<string, Entry>
     */
    public static function catalog(): array
    {
        static $catalog = null;
        if ($catalog !== null) {
            return $catalog;
        }
        $example = CarbonImmutable::create(2027, 3, 2);
        $catalog = [
            'schuljahr' => ['Schuljahr der Einschulung', '2027/28', 'Schule und Dokument'],
            'ort' => ['Ort der Schule (aus PLZ und Ort)', 'Musterstadt', 'Schule und Dokument'],
            'datum' => ['Datum, an dem das Dokument erzeugt wird', '15.01.2027', 'Schule und Dokument'],
            'demo_adresse' => ['Adresse der Demo (Einstellungen, Angaben der Schule)', 'https://demo.sek-muster.example', 'Schule und Dokument'],
        ];
        foreach (self::DATES as $name => [, $label]) {
            foreach (self::forms($name, $example, null) as $key => $value) {
                $catalog[$key] = [$label.self::suffix($name, $key), $value, 'Termine'];
            }
        }
        foreach (self::RANGE as $name => [, , $label]) {
            foreach (self::forms($name, $example, $example->addWeeks(3)) as $key => $value) {
                $catalog[$key] = [$label.self::suffix($name, $key), $value, 'Termine'];
            }
        }
        foreach (self::MONTHS as $name => [, $label]) {
            $catalog[$name] = [$label, self::month($example), 'Termine'];
        }
        foreach (self::HOLIDAYS as $name => [$label]) {
            $single = in_array($name, ['gruendonnerstag', 'auffahrt', 'pfingstmontag'], true);
            foreach (self::forms($name, $example, $single ? null : $example->addDays(11)) as $key => $value) {
                $catalog[$key] = [$label.self::suffix($name, $key), $value, 'Ferien und Feiertage'];
            }
        }
        foreach (self::CONTACTS as $contact => $label) {
            foreach (self::CONTACT_FIELDS as $field => [$title, $value]) {
                $catalog[$contact.'_'.$field] = [$label.': '.$title, $value, 'Kontakte'];
            }
        }

        return $catalog;
    }

    /**
     * Werte für eine Einschulung; fehlende Termine und Ferien sind leer.
     *
     * @return array<string, string>
     */
    public static function values(TransitionRound $round): array
    {
        $school = RegistrySettings::school();
        $year = $round->school_year_start;
        $values = [
            'schuljahr' => $year.'/'.substr((string) ($year + 1), -2),
            'ort' => trim((string) preg_replace('/^\s*(?:[A-Z]{1,2}-)?\d{4,5}\s+/', '', $school['locality'])),
            'datum' => now('Europe/Zurich')->format('d.m.Y'),
            'demo_adresse' => RegistrySettings::demoAddress() ?? '',
        ];
        foreach (self::DATES as $name => [$column]) {
            $values += self::forms($name, $round->getAttribute($column), null);
        }
        foreach (self::RANGE as $name => [$from, $to]) {
            // ohne «bis» bleibt der Zeitraum leer: ein einzelner Tag wäre falsch
            $until = $round->getAttribute($to);
            $values += self::forms($name, $until === null ? null : $round->getAttribute($from), $until);
        }
        foreach (self::MONTHS as $name => [$column]) {
            $date = $round->getAttribute($column);
            $values[$name] = $date === null ? '' : self::month($date);
        }
        $periods = array_values(array_filter(SchoolHolidays::periods(), fn (array $period): bool => $period['from']->year === $year));
        foreach (self::HOLIDAYS as $name => [, $needles, $afterEaster]) {
            [$from, $to] = self::holiday($periods, $needles);
            if ($from === null && $afterEaster !== null) {
                $from = self::easter($year)->addDays($afterEaster);
            }
            $values += self::forms($name, $from, $to);
        }

        return $values + self::contacts();
    }

    /**
     * Verantwortliche für Administration und Technik: die eine Stelle für ihre Werte. Sie kommen mit #571 aus der Planung;
     * bis dahin leer (im Brief «[fehlt: …]»).
     *
     * @return array<string, string>
     */
    public static function contacts(): array
    {
        $values = [];
        foreach (array_keys(self::CONTACTS) as $contact) {
            foreach (array_keys(self::CONTACT_FIELDS) as $field) {
                $values[$contact.'_'.$field] = '';
            }
        }

        return $values;
    }

    /** Ostersonntag (gregorianisch, Verfahren nach Meeus/Jones/Butcher). */
    public static function easter(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return CarbonImmutable::create($year, intdiv($n, 31), $n % 31 + 1);
    }

    /**
     * Die drei Formen eines Tags oder Zeitraums.
     *
     * @return array<string, string> Platzhalter => Wert
     */
    private static function forms(string $name, ?DateTimeInterface $from, ?DateTimeInterface $to): array
    {
        if ($from === null) {
            return [$name => '', $name.'_tag' => '', $name.'_lang' => ''];
        }
        $short = fn (DateTimeInterface $date): string => $date->format('d.m.Y');
        $weekday = fn (DateTimeInterface $date): string => self::WEEKDAYS[(int) $date->format('w')].' '.$date->format('d.m.Y');
        $long = fn (DateTimeInterface $date): string => (int) $date->format('j').'. '.self::month($date);
        if ($to === null || $to->format('Y-m-d') === $from->format('Y-m-d')) {
            return [$name => $short($from), $name.'_tag' => $weekday($from), $name.'_lang' => $long($from)];
        }
        // ausgeschrieben Monat und Jahr nur einmal, wenn sie gleich sind: «15. bis 26. Februar 2027»
        $start = match (true) {
            $from->format('Y-m') === $to->format('Y-m') => (int) $from->format('j').'.',
            $from->format('Y') === $to->format('Y') => (int) $from->format('j').'. '.self::MONTH_NAMES[(int) $from->format('n')],
            default => $long($from),
        };

        return [$name => $short($from).'–'.$short($to), $name.'_tag' => $weekday($from).' – '.$weekday($to), $name.'_lang' => $start.' bis '.$long($to)];
    }

    private static function month(DateTimeInterface $date): string
    {
        return self::MONTH_NAMES[(int) $date->format('n')].' '.$date->format('Y');
    }

    private static function suffix(string $name, string $key): string
    {
        return match ($key) {
            $name.'_tag' => ' (mit Wochentag)',
            $name.'_lang' => ' (ausgeschrieben)',
            default => '',
        };
    }

    /**
     * @param  list<array{name: string, from: Carbon, to: Carbon}>  $periods
     * @param  list<string>  $needles
     * @return array{0: DateTimeInterface|null, 1: DateTimeInterface|null}
     */
    private static function holiday(array $periods, array $needles): array
    {
        foreach ($periods as $period) {
            foreach ($needles as $needle) {
                if (str_contains(mb_strtolower($period['name']), $needle)) {
                    return [$period['from'], $period['to']];
                }
            }
        }

        return [null, null];
    }
}
