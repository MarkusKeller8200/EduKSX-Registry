<?php

namespace App\Retention\Categories;

use App\Models\ClassAssignmentVariant;
use App\Models\ConversationAppointment;
use App\Models\SecondTalkPlan;
use App\Models\TransitionForm;
use App\Models\TransitionMunicipalityReview;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Retention\Holds;
use App\Retention\RestrictionHold;
use App\Retention\RetentionCount;
use App\Retention\RetentionDates;
use App\Transition\ClassAssignment\ClassAssignmentVariants;
use App\Transition\ClassAssignment\ClassTeachers;
use App\Transition\Legal\LegalBases;
use App\Transition\Planning\PlanningChecklist;
use App\Transition\Process\RoundSchedule;
use App\Transition\Process\TalkDateMails;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Arbeitsstände der Einschulung, C + 30 Tage (Story 22-6, Auflagen 247, 268): Planung des zweiten Gesprächs, Termine
 * des Zuteilungsgesprächs, Prüfstand am Formular (reviewed_at/by, review_cause) je Kind mit Rekurs-Sperre; Quittungen der Gemeinden
 * (transition_municipality_reviews) je Einschulung, ohne Bezug zu einem Kind. Hinweise je Termin (transition_rounds.schedule_notes, Auflage
 * 1570) je Einschulung. Verantwortliche und bestätigende Personen samt Funktion und Telefon (#571, Auflage 1577) je
 * Einschulung, ebenso wer Rechtsgrundlagen freigegeben hat (#832, Auflage 2443), die vorgesehenen Klassenlehrpersonen der Sek-Klassen (#705, Auflage 1923) und die Varianten der
 * Klasseneinteilung (#757, Auflage 2056). Gezählt: Kinder, Quittungen, Varianten bzw. Einschulungen mit Hinweisen, Personenangaben oder
 * Klassenlehrpersonen.
 */
final class RoundWorkCategory extends StudentCategory
{
    public function key(): string
    {
        return 'round_work';
    }

    protected function due(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::roundDue($round);
    }

    public function process(TransitionRound $round, CarbonImmutable $asOf, bool $apply): RetentionCount
    {
        $count = parent::process($round, $asOf, $apply);
        if ($asOf->lt($this->due($round))) {
            return $count;
        }
        $reviews = TransitionMunicipalityReview::query()->where('transition_round_id', $round->id);
        $held = RestrictionHold::held(RestrictionHold::STUDENTS, $asOf, $this->due($round));
        if (! $apply) {
            $count->deleted += $reviews->count() + (RoundSchedule::hasNotes($round) ? 1 : 0) + (PlanningChecklist::hasPersons($round) ? 1 : 0) + (LegalBases::hasPersons($round) ? 1 : 0)
                + (ClassTeachers::of($round)->names() === [] ? 0 : 1)
                + ClassAssignmentVariant::query()->where('transition_round_id', $round->id)->whereNotIn('id', ClassAssignmentVariants::withPlacesOf($round, $held))->count();

            return $count;
        }
        try {
            if (RoundSchedule::hasNotes($round)) {
                RoundSchedule::clearNotes($round);
                $count->deleted++;
            }
            if (PlanningChecklist::hasPersons($round)) {
                DB::transaction(fn () => PlanningChecklist::clearPersons($round));
                $count->deleted++;
            }
            if (LegalBases::hasPersons($round)) {
                DB::transaction(fn () => LegalBases::clearPersons($round));
                $count->deleted++;
            }
            if (ClassTeachers::of($round)->names() !== []) {
                DB::transaction(fn () => ClassTeachers::clear($round));
                $count->deleted++;
            }
            $count->deleted += DB::transaction(fn (): int => ClassAssignmentVariants::clear($round, $held));
            DB::transaction(function () use ($reviews, $count): void {
                foreach ($reviews->get() as $review) {
                    $review->delete();
                    $count->deleted++;
                }
            });
        } catch (Throwable $e) {
            $count->failed++;
            $count->errors[class_basename($e)] = true;
        }

        return $count;
    }

    protected function candidates(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->orWhereIn('id', DB::table('second_talk_plans')->select('transition_student_id'))
            ->orWhereIn('id', DB::table('conversation_appointments')->select('transition_student_id'))
            ->orWhereIn('id', DB::table('transition_forms')->select('transition_student_id')
                ->where(fn ($f) => $f->whereNotNull('reviewed_at')->orWhereNotNull('reviewed_by_id')->orWhereNotNull('review_cause')->orWhereNotNull('preliminary_talk_planned_on')->orWhereNotNull('talk_notice_at')))
            ->orWhereIn('id', DB::table('parent_accesses')->select('transition_student_id')->whereNotNull('talk_mail_at')));
    }

    protected function hold(TransitionStudent $student, CarbonImmutable $asOf): ?string
    {
        return Holds::appealPending($student->id, $asOf) ? 'appeal' : null;
    }

    protected function erase(TransitionStudent $student, CarbonImmutable $asOf): void
    {
        SecondTalkPlan::query()->where('transition_student_id', $student->id)->get()->each->delete();
        ConversationAppointment::query()->where('transition_student_id', $student->id)->get()->each->delete();
        TransitionForm::query()->where('transition_student_id', $student->id)->get()
            ->each(function (TransitionForm $form): void {
                TalkDateMails::clear($form);
                $form->forceFill(['reviewed_at' => null, 'reviewed_by_id' => null, 'review_cause' => null,
                    'preliminary_talk_planned_on' => null, 'preliminary_talk_shared_at' => null])->save();
            });
    }
}
