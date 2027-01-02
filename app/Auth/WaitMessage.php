<?php

namespace App\Auth;

/** Meldung nach zu vielen Versuchen: kurze Wartezeiten in Sekunden, lange in Minuten (#1048; die Bremse des Core wartet bis 15 Minuten). */
final class WaitMessage
{
    public static function for(int $seconds): string
    {
        $wait = $seconds > 90 ? ceil($seconds / 60).' Minuten' : ($seconds === 1 ? 'einer Sekunde' : $seconds.' Sekunden');

        return "Zu viele Versuche. Bitte in {$wait} nochmals.";
    }
}
