<?php

namespace App\Transition;

/** Erklärung der Eltern zum Zuteilungsentscheid (§ 39 Abs. 2 VSV). Gespeichert verschlüsselt. */
enum ParentConsent: string
{
    case Agreed = 'agreed';
    case Disagreed = 'disagreed';
}
