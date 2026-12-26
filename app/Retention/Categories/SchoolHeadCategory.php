<?php

namespace App\Retention\Categories;

use App\Models\SendingSchoolHead;
use App\Models\TransitionRound;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Schulleitungen der Primarschule (sending_school_heads, #596, Auflage 1595): Stichtag + 3 Monate wie die
 * Klassenlehrpersonen. Nie zurückgestellt: Der Datensatz verweist auf kein Kind, darum gilt auch keine Rekurs-Sperre.
 *
 * @extends RecordCategory<SendingSchoolHead>
 */
final class SchoolHeadCategory extends RecordCategory
{
    public function key(): string
    {
        return 'school_heads';
    }

    protected function due(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::teachersDue($round);
    }

    protected function candidates(TransitionRound $round, CarbonImmutable $asOf): Builder
    {
        return SendingSchoolHead::query()->where('transition_round_id', $round->id);
    }

    protected function hold(Model $record, TransitionRound $round, CarbonImmutable $asOf): ?string
    {
        return null;
    }
}
