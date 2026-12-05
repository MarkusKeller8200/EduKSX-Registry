<?php

namespace App\Transition;

/** Abteilung der Sekundarstufe (Entscheid U9: nur A, B, C, keine Anforderungsstufen). Gespeichert verschlüsselt. */
enum Division: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
}
