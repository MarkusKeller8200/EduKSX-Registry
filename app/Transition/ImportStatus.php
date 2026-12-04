<?php

namespace App\Transition;

/** Schritt eines Importlaufs (Stories A1–A3): Spalten zuordnen → Vorschau → übernommen bzw. verworfen. */
enum ImportStatus: string
{
    case Mapping = 'mapping';
    case Preview = 'preview';
    case Applied = 'applied';
    case Discarded = 'discarded';

    public function isOpen(): bool
    {
        return $this === self::Mapping || $this === self::Preview;
    }
}
