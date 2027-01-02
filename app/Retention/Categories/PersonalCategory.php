<?php

namespace App\Retention\Categories;

use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Retention\RetentionDates;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Process\TransitionDataEraser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * K2 (Personalien, Erziehungsberechtigte), K3 (AHV-Nummer), K5 (weitere und besondere Angaben) und die Elternzugänge:
 * C + 3 Monate (Story 22-3, A3, Entscheid 26.12.2026). K1 folgt mit ChildCategory. Rekurs-Sperre (Auflagen 91, 915).
 */
final class PersonalCategory extends StudentCategory
{
    public function key(): string
    {
        return 'personal';
    }

    protected function due(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::personalDue($round);
    }

    protected function candidates(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            foreach (TransitionDataEraser::STUDENT_COLUMNS as $column) {
                $q->orWhereNotNull($column);
            }
            foreach (['transition_guardians', 'transition_student_details', 'parent_accesses', 'parent_report_items', 'parent_person_invitations', 'parent_preliminary_responses', 'parent_pending_submissions', 'delivered_students', 'provisional_placements', 'conversation_waivers'] as $table) {
                $q->orWhereIn('id', DB::table($table)->select('transition_student_id'));
            }
        });
    }

    protected function hold(TransitionStudent $student, CarbonImmutable $asOf): ?string
    {
        return Holds::appealPending($student->id, $asOf) ? 'appeal' : null;
    }

    protected function erase(TransitionStudent $student, CarbonImmutable $asOf): void
    {
        TransitionDataEraser::forgetPersonal($student);
        // bleibt bei «nicht eintretend» bis zum Ende der Lieferung, darum nur hier (#1031)
        DeliveredState::forgetStudent($student);
    }
}
