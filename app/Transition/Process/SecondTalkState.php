<?php

namespace App\Transition\Process;

use App\Models\PlacementDecision;
use App\Models\TransitionStudent;
use App\Transition\Form\ReviewState;
use App\Transition\ParentConsent;

/**
 * Bearbeitungsstand eines Zweitgesprächs bis zum geprüften ZE2 (#702), berechnet statt gespeichert. Er verrät die
 * Uneinigkeit der Eltern und erscheint darum nur auf der Seite «Zweitgespräche & ZE2» (Auflage 1911).
 */
enum SecondTalkState: string
{
    case Recorded = 'recorded';
    case Requested = 'requested';
    case Assigned = 'assigned';
    case Notified = 'notified';
    case Scheduled = 'scheduled';
    case Completed = 'completed';
    case Reviewed = 'reviewed';
    case NoAgreement = 'no_agreement';
    case Cancelled = 'cancelled';

    /**
     * Die Relationen form, placementDecisions und secondTalkPlan sollten geladen sein.
     *
     * @param  bool  $requested  Anfrage der Klassenlehrperson vorhanden und für das Konto sichtbar (Auflage 718)
     */
    public static function of(TransitionStudent $student, bool $requested): self
    {
        if (! SecondTalkPlanning::applies($student)) {
            return self::Cancelled;
        }
        $review = ReviewState::of($student->form);
        /** @var PlacementDecision|null $second */
        $second = $student->placementDecisions->firstWhere('stage', 2);
        if ($second !== null && ($review === ReviewState::Reviewed || $review->pending())) {
            return match (true) {
                $second->parent_consent === ParentConsent::Disagreed->value => self::NoAgreement,
                $review === ReviewState::Reviewed => self::Reviewed,
                default => self::Completed,
            };
        }
        $plan = $student->secondTalkPlan;

        return match (true) {
            $plan === null => $requested ? self::Requested : self::Recorded,
            $plan->scheduled_at !== null => self::Scheduled,
            $plan->notified_at !== null && ! $plan->changedSinceNotice() => self::Notified,
            default => self::Assigned,
        };
    }
}
