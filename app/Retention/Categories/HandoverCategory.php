<?php

namespace App\Retention\Categories;

use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Transition\Handover\HandoverErasure;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Weitere Angaben ohne Einwilligung der Eltern (#1081, UT13): am Tag nach dem Abschluss der Klasse oder, nach einem Nein, sobald kein Rekurs
 * mehr läuft. Gezählt werden alle Kinder ohne Ja, nicht nur jene mit Angaben: Die Zahl soll nichts über den Inhalt sagen.
 */
final class HandoverCategory extends StudentCategory
{
    public function key(): string
    {
        return 'handover';
    }

    /** kein Stichtag der Einschulung; massgebend ist der Stand je Kind */
    protected function due(TransitionRound $round): CarbonImmutable
    {
        return CarbonImmutable::create(2000);
    }

    protected function candidates(Builder $query): Builder
    {
        return HandoverErasure::candidates($query->whereNull('handover_erased_at'));
    }

    protected function hold(TransitionStudent $student, CarbonImmutable $asOf): ?string
    {
        return match (true) {
            ! HandoverErasure::due($student) => 'gone',
            Holds::appealPending($student->id, $asOf) => 'appeal',
            default => null,
        };
    }

    protected function erase(TransitionStudent $student, CarbonImmutable $asOf): void
    {
        HandoverErasure::erase($student);
    }
}
