<?php

namespace App\Jobs;

use App\Mail\SecondTalkNoticeMail;
use App\Models\SecondTalkPlan;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Process\SecondTalkPlanning;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Mitteilung zum zweiten Übertrittsgespräch an eine Empfänger:in (#114). Der Auftrag trägt nur IDs; Adresse und Inhalt
 * werden beim Ausführen frisch gelesen. Vor dem Versand prüft er den Zustand (Datenschutz-Auflagen 189, 262): Planung
 * besteht noch, ZE1 weiterhin «nicht einverstanden», Kind nicht «nicht eintretend», Adresse aus erlaubter Domain
 * (Auflage 263) – sonst wird nichts gesendet (Sicherheitsprotokoll second_talk.notice_skipped nur mit IDs).
 */
final class SendSecondTalkNotice implements ShouldQueue
{
    use Queueable;

    /** Empfänger:in Sek-Lehrperson der Planung; sonst die ID einer Primar-Klassenlehrperson der Klasse */
    public const SECONDARY = 'secondary';

    public int $tries = 5;

    public function __construct(
        public readonly string $planId,
        public readonly string $organizationId,
        public readonly string $recipient,
        public readonly bool $changed = false,
    ) {}

    public function handle(): void
    {
        $plan = SecondTalkPlan::query()->withoutGlobalScope('organization')
            ->where('organization_id', $this->organizationId)->find($this->planId);
        if ($plan === null) {
            return;   // inzwischen gelöscht (nicht eintretend, Einschulung gelöscht)
        }
        /** @var TransitionStudent|null $student */
        $student = TransitionStudent::query()->withoutGlobalScope('organization')
            ->where('organization_id', $this->organizationId)->with(['placementDecisions', 'transitionClass.school', 'transitionClass.teachers'])
            ->find($plan->transition_student_id);
        if ($student === null || ! SecondTalkPlanning::applies($student) || $plan->scheduled_at === null) {
            $this->skip('not_applicable');

            return;
        }
        $email = $this->address($plan, $student);
        if ($email === null) {
            $this->skip('recipient');

            return;
        }
        $scheduled = $plan->scheduled_at->copy()->locale('de');
        Mail::to($email)->send(new SecondTalkNoticeMail(
            trim($student->given_name).' '.mb_substr(trim($student->family_name), 0, 1).'.',
            $student->transitionClass->name,
            $student->transitionClass->school->name,
            $scheduled->isoFormat('dddd, DD.MM.YYYY').', '.$scheduled->format('H:i').' Uhr',
            $plan->place ?? 'wird noch mitgeteilt',
            $plan->secondary_teacher_name,
            $this->changed,
        ));
    }

    private function address(SecondTalkPlan $plan, TransitionStudent $student): ?string
    {
        if ($this->recipient === self::SECONDARY) {
            return SecondTalkPlanning::allowsSecondaryEmail($plan->secondary_teacher_email) ? $plan->secondary_teacher_email : null;
        }
        /** @var TransitionTeacher|null $teacher nur Klassenlehrpersonen der Klasse des Kindes */
        $teacher = $student->transitionClass->teachers->firstWhere('id', $this->recipient);

        return $teacher !== null && TeacherEmailDomains::allows($teacher, $teacher->email) ? $teacher->email : null;
    }

    private function skip(string $reason): void
    {
        SecurityLog::record('second_talk.notice_skipped', $this->organizationId, [
            'plan_id' => $this->planId,
            'reason' => $reason,
        ]);
    }
}
