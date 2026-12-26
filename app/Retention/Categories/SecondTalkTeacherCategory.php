<?php

namespace App\Retention\Categories;

use App\Models\SecondTalkTeacher;
use App\Models\TransitionRound;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Lehrpersonen der Sekundarschule für Zweitgespräche (#216, Auflage 1628): Stichtag + 3 Monate wie die Klassenlehrpersonen.
 * Planungen halten keinen Bezug auf sie (Auflage 684). Gezählt: Einträge.
 *
 * @extends RecordCategory<SecondTalkTeacher>
 */
final class SecondTalkTeacherCategory extends RecordCategory
{
    public function key(): string
    {
        return 'second_talk_teachers';
    }

    protected function due(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::teachersDue($round);
    }

    protected function candidates(TransitionRound $round, CarbonImmutable $asOf): Builder
    {
        return SecondTalkTeacher::query()->where('transition_round_id', $round->id);
    }

    protected function hold(Model $record, TransitionRound $round, CarbonImmutable $asOf): ?string
    {
        return null;
    }
}
