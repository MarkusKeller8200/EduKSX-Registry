<?php

namespace App\Retention\Categories;

use App\Models\EmailDispatch;
use App\Models\TransitionRound;
use App\Retention\RetentionCategory;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Versandprotokoll (Story 22-7, Auflagen 89, 143, 187, 628, 649, 908): alle Arten inkl. Erinnerungen C + 30 Tage;
 * PDF an die Eltern (decision_pdf_parents) und Einladung zur Anhörung (hearing_invitation) schon 30 Tage nach dem
 * Versand (sent_at, ohne Versand created_at; A5). Selbst ein Protokoll ohne Historie: Massenlöschung je Einschulung.
 * Kein Rückstellungsgrund. Gezählt: Zeilen.
 */
final class EmailCategory implements RetentionCategory
{
    public function key(): string
    {
        return 'email';
    }

    public function process(TransitionRound $round, CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = new RetentionCount;
        $query = EmailDispatch::query()->where('transition_round_id', $round->id);
        if ($asOf->lt(RetentionDates::emailDue($round))) {
            /** @var array<string, int> $types */
            $types = (array) config('registry.retention.email_days_after_sending', []);
            $query->where(function (Builder $q) use ($types, $asOf): void {
                $q->whereRaw('1 = 0');
                foreach ($types as $type => $days) {
                    $before = $asOf->subDays(max(0, (int) $days));
                    $q->orWhere(fn (Builder $t) => $t->where('message_type', $type)->where(fn (Builder $s) => $s
                        ->where(fn (Builder $w) => $w->whereNotNull('sent_at')->where('sent_at', '<=', $before))
                        ->orWhere(fn (Builder $w) => $w->whereNull('sent_at')->where('created_at', '<=', $before))));
                }
            });
        }
        if (! $apply) {
            $count->deleted = $query->count();

            return $count;
        }
        try {
            $count->deleted = $query->delete();
        } catch (Throwable $e) {
            $count->failed++;
            $count->errors[class_basename($e)] = true;
        }

        return $count;
    }
}
