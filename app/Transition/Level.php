<?php

namespace App\Transition;

/** Anforderungsstufe I, II oder III (VSA ZE1/ZE2, #124). Gespeichert verschlüsselt wie die Abteilung. */
enum Level: string
{
    case I = 'I';
    case II = 'II';
    case III = 'III';
}
