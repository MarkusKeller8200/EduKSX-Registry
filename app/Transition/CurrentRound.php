<?php

namespace App\Transition;

use App\Models\TransitionRound;

/** Laufende Einschulung für Übersichten der Administration: offen vor vorbereitet, jeweils das jüngste Schuljahr; sonst die jüngste Einschulung. */
final class CurrentRound
{
    public static function find(): ?TransitionRound
    {
        foreach ([RoundStatus::Open, RoundStatus::Draft] as $status) {
            $round = TransitionRound::query()->where('status', $status->value)->orderByDesc('school_year_start')->first();
            if ($round !== null) {
                return $round;
            }
        }

        return TransitionRound::query()->orderByDesc('school_year_start')->first();
    }
}
