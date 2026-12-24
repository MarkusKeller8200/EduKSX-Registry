<?php

namespace App\Transition;

use App\Models\TransitionRound;
use Illuminate\Validation\ValidationException;

/** Abgeschlossene Einschulung ist schreibgeschützt (Story H2, #21): Änderungen der Verwaltung werden abgelehnt. */
final class RoundLock
{
    public const MESSAGE = 'Die Einschulung ist abgeschlossen. Die Angaben sind nur noch lesbar.';

    public const HELD = 'Nach dem Zurückspielen einer Sicherung ist die Einschulung gesperrt. Bitte zuerst den Stand bestätigen. Es geht nichts hinaus.';

    public const ENDED = 'Die Einschulung ist nicht mehr offen. Es wurde nichts gespeichert.';

    /**
     * Für jedes Schreiben von aussen (Lehrperson, Primar-Verwaltung, Eltern), als Erstes in der Transaktion: liest die Einschulung unter
     * Sperre und prüft den Zugang erneut (Auflage 1506). Ein gleichzeitiger Abschluss wartet oder gewinnt, dazwischen geht nichts durch.
     */
    public static function assertAccessible(string $roundId, string $field = 'round'): TransitionRound
    {
        $round = TransitionRound::query()->whereKey($roundId)->sharedLock()->first();
        if ($round === null || ! $round->isAccessible()) {
            throw ValidationException::withMessages([$field => self::ENDED]);
        }

        return $round;
    }

    /** Vor jedem Versand der Verwaltung: nichts aus einem unbestätigten Stand hinausgeben (Auflage 1534). */
    public static function assertNotHeld(TransitionRound $round, string $field = 'round'): void
    {
        if ($round->isHeld()) {
            throw ValidationException::withMessages([$field => self::HELD]);
        }
    }

    public static function assertWritable(TransitionRound $round, string $field = 'round'): void
    {
        if ($round->isClosed()) {
            throw ValidationException::withMessages([$field => self::MESSAGE]);
        }
    }
}
