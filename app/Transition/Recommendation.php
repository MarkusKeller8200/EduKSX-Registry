<?php

namespace App\Transition;

/** Empfehlung zur Massnahme beim Übertritt: weiterführen, sistieren, abschliessen. */
enum Recommendation: string
{
    case Continue = 'continue';
    case Suspend = 'suspend';
    case Complete = 'complete';

    public function label(): string
    {
        return match ($this) {
            self::Continue => 'weiterführen',
            self::Suspend => 'sistieren',
            self::Complete => 'abschliessen',
        };
    }
}
