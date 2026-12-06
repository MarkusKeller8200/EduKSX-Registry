<?php

namespace App\Transition;

use App\Models\TransitionRound;
use Illuminate\Validation\ValidationException;

/** Abgeschlossene Einschulung ist schreibgeschützt (Story H2, #21): Änderungen der Verwaltung werden abgelehnt. */
final class RoundLock
{
    public const MESSAGE = 'Die Einschulung ist abgeschlossen. Die Angaben sind nur noch lesbar.';

    public static function assertWritable(TransitionRound $round, string $field = 'round'): void
    {
        if ($round->isClosed()) {
            throw ValidationException::withMessages([$field => self::MESSAGE]);
        }
    }
}
