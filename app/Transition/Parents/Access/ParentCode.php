<?php

namespace App\Transition\Parents\Access;

use EduKSX\Core\Access\GuestAccess;

/**
 * Zugangscode vom Brief (#224, E1b; #440): eigener Code, nicht der Dokumentcode aus Z5 (Auflage 615 «Code ist kein Zugang»). Der Core
 * erzeugt und prüft ihn ({@see GuestAccess::accessCode()}): 12 zufällige Zeichen nach Crockford (ohne I, L, O, U) und ein Prüfzeichen. Hier
 * steht nur, wie er gedruckt und eingegeben wird: in Gruppen `ABCDE-FGHJK-MNP`.
 */
final class ParentCode
{
    public static function format(#[\SensitiveParameter] string $code): string
    {
        return substr($code, 0, 5).'-'.substr($code, 5, 5).'-'.substr($code, 10);
    }

    /** Eingabe vereinheitlichen; null bei einem Tippfehler (Länge, Zeichen, Prüfzeichen), er zählt nicht als Versuch. */
    public static function normalize(#[\SensitiveParameter] string $input): ?string
    {
        $code = GuestAccess::normalize(str_replace('–', '-', $input));

        return GuestAccess::typo($code) ? null : $code;
    }
}
