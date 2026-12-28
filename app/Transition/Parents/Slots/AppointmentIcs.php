<?php

namespace App\Transition\Parents\Slots;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Kalenderdatei (ICS) zur Terminbestätigung an die Eltern (#292, Paket L6, Entscheid F5, Auflage 1130): Titel fest
 * «Gespräch Übertritt», Beginn und Ende (UTC), Ort des Gesprächs (Text des Termins) und sonst nichts – keine
 * Beschreibung, keine Teilnehmenden, keine Organisator-Adresse, kein Link, kein Name des Kindes. UID gleichbleibend je
 * Zugang, aber ohne IDs (HMAC mit dem App-Schlüssel), mit SEQUENCE: eine geänderte Bestätigung ersetzt den Eintrag.
 * METHOD:PUBLISH (kein Einladungs-Workflow).
 */
final class AppointmentIcs
{
    public const TITLE = 'Gespräch Übertritt';

    public const FILENAME = 'gespraech-uebertritt.ics';

    /** ohne Brief (#745): Mail und Datei nennen den Zweck nicht */
    public const NEUTRAL_TITLE = 'Gespräch';

    public const NEUTRAL_FILENAME = 'gespraech.ics';

    /**
     * @param  string  $uid  gleichbleibend je Zugang (AppointmentConfirmations::uid), damit ein geänderter Termin den
     *                       bisherigen Kalendereintrag ersetzt statt einen zweiten anzulegen
     * @param  int  $sequence  steigt mit jeder Bestätigung
     */
    public static function build(Carbon $start, int $minutes, ?string $place, string $uid, int $sequence = 0, bool $neutral = false): string
    {
        $utc = fn (Carbon $at): string => $at->copy()->setTimezone('UTC')->format('Ymd\THis\Z');
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//EduKSX//Registry//DE',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$uid.'@registry.invalid',
            'SEQUENCE:'.max(0, $sequence),
            'DTSTAMP:'.$utc(now()),
            'DTSTART:'.$utc($start),
            'DTEND:'.$utc($start->copy()->addMinutes(max(5, $minutes))),
            'SUMMARY:'.self::escape($neutral ? self::NEUTRAL_TITLE : self::TITLE),
        ];
        $place = trim((string) $place);
        if ($place !== '') {
            $lines[] = 'LOCATION:'.self::escape(Str::limit($place, 200, ''));
        }
        $lines[] = 'TRANSP:OPAQUE';
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** Text nach RFC 5545 maskieren (Backslash, Strichpunkt, Komma, Zeilenumbruch). */
    public static function escape(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\\,', '\\n'], $text);
    }

    /** Zeilen über 75 Byte falten, ohne UTF-8-Zeichen zu trennen. */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $parts = [];
        $current = '';
        foreach (mb_str_split($line) as $char) {
            $limit = $parts === [] ? 75 : 74;
            if (strlen($current.$char) > $limit) {
                $parts[] = $current;
                $current = '';
            }
            $current .= $char;
        }
        $parts[] = $current;

        return implode("\r\n ", $parts);
    }
}
