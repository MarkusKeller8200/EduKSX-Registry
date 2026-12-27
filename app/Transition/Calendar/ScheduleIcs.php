<?php

namespace App\Transition\Calendar;

use App\Models\TransitionRound;
use App\Support\HashKey;
use App\Transition\Overview\ScheduleView;
use App\Transition\Parents\Slots\AppointmentIcs;
use App\Transition\RoundStatus;
use Illuminate\Support\Carbon;

/**
 * Terminplan als Kalender (#667, Auflage 1804): alle eröffneten Einschulungen und die Ferien, je Eintrag nur
 * Bezeichnung, Datum und Schuljahr. Nie interne Hinweise (1572), Stand, Links oder Angaben zu Personen.
 * Ganztägig und als «frei», damit die Termine niemanden als besetzt zeigen.
 */
final class ScheduleIcs
{
    public static function build(): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//EduKSX//Registry//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:Terminplan Übertritt', 'REFRESH-INTERVAL;VALUE=DURATION:PT12H', 'X-PUBLISHED-TTL:PT12H'];
        $rounds = TransitionRound::query()->where('status', RoundStatus::Open->value)->orderBy('school_year_start')->get();
        foreach ($rounds as $round) {
            foreach (ScheduleView::all($round, false) as $entry) {
                array_push($lines, ...self::event($round->id.'|'.$entry['key'], $entry['label'], $entry['date'], $entry['until'], 'Schuljahr '.$round->schoolYearLabel('lang')));
            }
        }
        foreach (ScheduleView::holidays() as $holiday) {
            array_push($lines, ...self::event('ferien|'.$holiday['name'].'|'.$holiday['from'], $holiday['name'], $holiday['from'], $holiday['until'], null));
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(AppointmentIcs::fold(...), $lines))."\r\n";
    }

    /** @return list<string> */
    private static function event(string $key, string $title, string $from, ?string $until, ?string $description): array
    {
        return array_values(array_filter([
            'BEGIN:VEVENT',
            // gleichbleibend, aber ohne Kennungen
            'UID:'.substr(hash_hmac('sha256', 'terminplan|'.$key, HashKey::get()), 0, 32).'@registry.invalid',
            'DTSTAMP:'.now()->setTimezone('UTC')->format('Ymd\THis\Z'),
            'DTSTART;VALUE=DATE:'.Carbon::parse($from)->format('Ymd'),
            // das Ende zählt in iCalendar nicht mehr dazu
            'DTEND;VALUE=DATE:'.Carbon::parse($until ?? $from)->addDay()->format('Ymd'),
            'SUMMARY:'.AppointmentIcs::escape($title),
            $description === null ? null : 'DESCRIPTION:'.AppointmentIcs::escape($description),
            'TRANSP:TRANSPARENT',
            'END:VEVENT',
        ], fn (?string $line): bool => $line !== null));
    }
}
