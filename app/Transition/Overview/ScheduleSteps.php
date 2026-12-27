<?php

namespace App\Transition\Overview;

use App\Models\TransitionRound;
use App\Transition\Assistant\Assistant;
use App\Transition\Assistant\StepState;
use App\Transition\Deadline;
use App\Transition\RoundStatus;
use Illuminate\Support\Carbon;

/**
 * Verbindet Termine des Terminplans mit den Schritten im Ablauf (#665): Bezeichnung, Stand und Seite des Schritts. Nur
 * Schritte, die die Person sieht; der Link kommt aus dem Schritt und fehlt ohne das Recht der Zielseite. «Überfällig» ist
 * eine Frist, deren Tag vorbei und deren Schritt noch offen ist, solange die Einschulung nicht abgeschlossen ist. Schritte ohne sichtbare Frist (ZE2 ohne
 * `placement_decisions.read_sensitive`, Auflage 242) geben keinen Stand preis.
 */
final class ScheduleSteps
{
    /** Termin → Schritt */
    private const STEPS = [
        'template_sent_on' => 'invite_primary_offices',
        'data_delivery_due_on' => 'upload_lists',
        'links_sent_on' => 'invite_teachers',
        'preliminary_talk_due_on' => 'parent_conversations',
        'assessment_due_on' => 'parent_conversations',
        'transfer_talks_from_on' => 'parent_conversations',
        'second_talk_report_due_on' => 'plan_second_decision',
        'second_talks_from_on' => 'plan_second_decision',
        'second_submission_due_on' => 'plan_second_decision',
        'signatures_due_on' => 'review_forms',
        'placement_requests_due_on' => 'appeals_and_requests',
        'submission_due_on' => 'submit_classes',
        'placement_from_on' => 'school_assignment',
        'board_meeting_on' => 'appeals_and_requests',
        'board_decision_due_on' => 'appeals_and_requests',
    ];

    /**
     * Fristen, bis zu denen genau dieser Schritt erledigt sein muss; nur sie können überfällig sein. Nicht dabei: Gesuche
     * (werden erst nach der Frist behandelt) und ZE2 (der Schritt misst die Gespräche, nicht die Abgabe).
     */
    private const DUE = ['data_delivery_due_on', 'preliminary_talk_due_on', 'submission_due_on'];

    /** Schritt, der bis zu diesem Termin erledigt sein muss; null bei allen anderen Terminen (auch für die Erinnerung, #668). */
    public static function dueStep(string $field): ?string
    {
        return in_array($field, self::DUE, true) ? self::STEPS[$field] : null;
    }

    /**
     * @param  list<array{key: string, label: string, state: string, state_label: string, deadline: string|null, link: array{href: string, label: string}|null, ...}>  $steps  aus {@see Assistant::steps()}
     * @return array<string, array{label: string, state_label: string|null, overdue: bool, link: array{href: string, label: string}|null}>
     */
    public static function for(array $steps, TransitionRound $round): array
    {
        $steps = array_column($steps, null, 'key');
        $closed = $round->status === RoundStatus::Closed;
        $result = [];
        foreach (self::STEPS as $field => $key) {
            $date = $round->getAttribute($field);
            if (! isset($steps[$key]) || ! $date instanceof Carbon) {
                continue;
            }
            $step = $steps[$key];
            $visible = $key !== 'plan_second_decision' || $step['deadline'] !== null;
            $open = in_array($step['state'], [StepState::Open->value, StepState::Running->value], true);
            $result[$field] = [
                'label' => $step['label'],
                'state_label' => $visible ? $step['state_label'] : null,
                'overdue' => ! $closed && $visible && $open && in_array($field, self::DUE, true) && Deadline::passed($date),
                'link' => $step['link'],
            ];
        }

        return $result;
    }
}
