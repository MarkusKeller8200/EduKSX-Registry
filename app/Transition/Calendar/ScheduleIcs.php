<?php

namespace App\Transition\Calendar;

use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Support\HashKey;
use App\Transition\Overview\ScheduleView;
use App\Transition\Overview\TeacherCalendar;
use App\Transition\Parents\Slots\AppointmentIcs;
use App\Transition\RoundStatus;
use Illuminate\Support\Carbon;

/**
 * Terminplan als Kalender (#667, Auflage 1804): alle eröffneten Einschulungen und die Ferien, je Eintrag nur
 * Bezeichnung, Datum und Schuljahr. Nie interne Hinweise (1572), Stand, Links oder Angaben zu Personen.
 * Ganztägig und als «frei», damit die Termine niemanden als besetzt zeigen. Klassenlehrpersonen: {@see forClass()}.
 */
final class ScheduleIcs
{
    /** Einziger Titel eines Gesprächs im Abo der Klassenlehrperson */
    public const CONVERSATION = 'Übertrittsgespräch';

    public static function build(): string
    {
        $lines = [];
        $rounds = TransitionRound::query()->where('status', RoundStatus::Open->value)->orderBy('school_year_start')->get();
        foreach ($rounds as $round) {
            foreach (ScheduleView::all($round, false) as $entry) {
                array_push($lines, ...self::event($round->id.'|'.$entry['key'], $entry['label'], $entry['date'], $entry['until'], 'Schuljahr '.$round->schoolYearLabel('lang')));
            }
        }

        return self::calendar($lines, ...$rounds->all());
    }

    /**
     * Terminplan einer Klassenlehrperson (#677, Auflage 1811): dazu jedes Gespräch der Klasse nur als belegte Zeit. Kein Name,
     * Ort, Stand oder Link, keine Klasse; erstes und zweites Gespräch sind gleich bezeichnet und aufgebaut.
     */
    public static function forClass(TransitionClass $class): string
    {
        $lines = [];
        foreach (ScheduleView::teacher($class) as $entry) {
            array_push($lines, ...self::event($class->round->id.'|'.$entry['key'], $entry['label'], $entry['date'], $entry['until'], 'Schuljahr '.$class->round->schoolYearLabel('lang')));
        }
        $utc = fn (Carbon $at): string => $at->copy()->setTimezone('UTC')->format('Ymd\THis\Z');
        foreach (TeacherCalendar::times($class) as $time) {
            array_push($lines, 'BEGIN:VEVENT', 'UID:'.self::uid('gespraech|'.$time['key']), 'DTSTAMP:'.$utc(now()), 'DTSTART:'.$utc($time['start']),
                'DTEND:'.$utc($time['start']->copy()->addMinutes($time['minutes'])), 'SUMMARY:'.self::CONVERSATION, 'TRANSP:OPAQUE', 'END:VEVENT');
        }

        return self::calendar($lines, $class->round);
    }

    /** @param  list<string>  $events */
    private static function calendar(array $events, TransitionRound ...$rounds): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//EduKSX//Registry//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:Terminplan Übertritt', 'REFRESH-INTERVAL;VALUE=DURATION:PT12H', 'X-PUBLISHED-TTL:PT12H', ...$events];
        foreach (ScheduleView::holidays(...$rounds) as $holiday) {
            array_push($lines, ...self::event('ferien|'.$holiday['name'].'|'.$holiday['from'], $holiday['name'], $holiday['from'], $holiday['until'], null));
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(AppointmentIcs::fold(...), $lines))."\r\n";
    }

    /** gleichbleibend, aber ohne Kennungen */
    private static function uid(string $key): string
    {
        return substr(hash_hmac('sha256', 'terminplan|'.$key, HashKey::get()), 0, 32).'@registry.invalid';
    }

    /** @return list<string> */
    private static function event(string $key, string $title, string $from, ?string $until, ?string $description): array
    {
        return array_values(array_filter([
            'BEGIN:VEVENT',
            'UID:'.self::uid($key),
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
