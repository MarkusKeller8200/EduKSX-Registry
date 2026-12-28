<?php

namespace App\Retention\Categories;

use App\Models\SecondTalkRequest;
use App\Models\TransitionRound;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Retention\RetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Anfragen der Klassenlehrperson zum Zweitgespräch (Story 22-6, Auflagen 721, 910): 30 Tage nach «erledigt»
 * (A6), spätestens C + 30 Tage. Rekurs-Sperre (915). Gezählt: Anfragen.
 */
final class SecondTalkRequestsCategory implements RetentionCategory
{
    public function key(): string
    {
        return 'second_talk_requests';
    }

    public function process(TransitionRound $round, CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $days = RetentionDates::int('second_talk_request_days_after_done', 30);
        $doneBefore = $asOf->subDays($days);
        $roundDue = RetentionDates::roundDue($round);
        $requests = SecondTalkRequest::query()->where('transition_round_id', $round->id)
            ->when($asOf->lt($roundDue), fn (Builder $q) => $q->whereNotNull('done_at')->where('done_at', '<=', $doneBefore))
            ->orderBy('id')->get(['id', 'transition_student_id', 'done_at']);
        $tracked = RestrictionHold::tracked(RestrictionHold::STUDENTS);
        foreach ($requests as $request) {
            // die frühere der beiden Fristen
            $due = $request->done_at === null ? $roundDue : $roundDue->min($request->done_at->toImmutable()->addDays($days));
            if (isset($tracked[$request->transition_student_id]) && RestrictionHold::pending(RestrictionHold::STUDENTS, $request->transition_student_id, $asOf, $due)) {
                $count->deferredRestricted++;

                continue;
            }
            if (Holds::appealPending($request->transition_student_id, $asOf)) {
                $count->deferredAppeal++;

                continue;
            }
            if (! $apply) {
                $count->deleted++;

                continue;
            }
            try {
                $deleted = DB::transaction(function () use ($request, $asOf, $due): bool {
                    $fresh = SecondTalkRequest::query()->whereKey($request->id)->lockForUpdate()->first();
                    if ($fresh === null || Holds::appealPending($fresh->transition_student_id, $asOf)
                        || RestrictionHold::pending(RestrictionHold::STUDENTS, $fresh->transition_student_id, $asOf, $due)) {
                        return false;
                    }
                    $fresh->delete();

                    return true;
                });
                $count->deleted += $deleted ? 1 : 0;
            } catch (Throwable $e) {
                $count->failed++;
                $count->errors[class_basename($e)] = true;
            }
        }

        return $count;
    }
}
