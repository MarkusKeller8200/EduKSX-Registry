<?php

namespace App\Jobs;

use App\Mail\SecondTalkNoticeMail;
use App\Models\EmailDispatch;
use App\Models\SecondTalkPlan;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Support\MailRouting;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Process\SecondTalkPlanning;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mitteilung zum zweiten Übertrittsgespräch an eine Empfänger:in (#114). Der Auftrag trägt nur IDs; Adresse und Inhalt
 * werden beim Ausführen frisch gelesen. Vor dem Versand prüft er den Zustand (Datenschutz-Auflagen 189, 262): Planung
 * besteht noch, ZE1 weiterhin «nicht einverstanden», Kind nicht «nicht eintretend», Adresse aus erlaubter Domain
 * (Auflage 263), Planung seit der Mitteilung unverändert (sonst «stale»: eine neuere Mitteilung folgt oder die Verwaltung
 * muss erneut mitteilen) – sonst wird nichts gesendet (Sicherheitsprotokoll second_talk.notice_skipped nur mit IDs).
 * Versandprotokoll email_dispatches (Auflagen 187, 263): nach dem Versand «sent», nach dem letzten Fehlversuch
 * «failed»; nur dienstliche Adresse, Zeit, Art, Status und Versandweg (Mailer, #107; wie SendTransitionMail), ohne
 * Bezug zum Kind.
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
        /** lock_version der Planung beim Auslösen der Mitteilung; null = nicht prüfen */
        public readonly ?int $notifiedVersion = null,
    ) {}

    public function handle(): void
    {
        $plan = SecondTalkPlan::query()->withoutGlobalScope('organization')
            ->where('organization_id', $this->organizationId)->find($this->planId);
        if ($plan === null) {
            return;   // inzwischen gelöscht (nicht eintretend, Einschulung gelöscht)
        }
        if ($this->notifiedVersion !== null && $plan->lock_version !== $this->notifiedVersion) {
            $this->skip('stale');

            return;
        }
        $student = $this->student($plan);
        if ($student === null || ! SecondTalkPlanning::applies($student) || $plan->scheduled_at === null) {
            $this->skip('not_applicable');

            return;
        }
        $email = $this->address($plan, $student);
        if ($email === null) {
            $this->skip('recipient');

            return;
        }
        $scheduled = $plan->scheduled_at->copy();
        $scheduled->locale('de');
        $mail = new SecondTalkNoticeMail(
            trim($student->given_name).' '.mb_substr(trim($student->family_name), 0, 1).'.',
            $student->className(),
            $student->schoolName(),
            $scheduled->isoFormat('dddd, DD.MM.YYYY').', '.$scheduled->format('H:i').' Uhr',
            $plan->place ?? 'wird noch mitgeteilt',
            $plan->secondary_teacher_name,
            $this->changed,
        );
        Mail::to($email)->send($mail);
        $this->protocol($student, $email, 'sent', mailer: MailRouting::currentMailer($mail));
    }

    /** Nach dem letzten Fehlversuch: Eintrag «failed» im Versandprotokoll, sofern die Adresse noch zulässig ist. */
    public function failed(?Throwable $exception): void
    {
        $plan = SecondTalkPlan::query()->withoutGlobalScope('organization')
            ->where('organization_id', $this->organizationId)->find($this->planId);
        $student = $plan !== null ? $this->student($plan) : null;
        $email = $plan !== null && $student !== null ? $this->address($plan, $student) : null;
        if ($student === null || $email === null) {
            return;
        }
        $this->protocol($student, $email, 'failed', $exception !== null ? Str::limit(class_basename($exception), 60, '') : 'unknown');
    }

    private function student(SecondTalkPlan $plan): ?TransitionStudent
    {
        /** @var TransitionStudent|null $student */
        $student = TransitionStudent::query()->withoutGlobalScope('organization')
            ->where('organization_id', $this->organizationId)->with(['placementDecisions', 'transitionClass.school', 'transitionClass.teachers'])
            ->find($plan->transition_student_id);

        return $student;
    }

    /** Versandprotokoll: dienstliche Adresse, Zeit, Art, Status – kein Kind, keine Planung (Auflagen 187, 263). */
    private function protocol(TransitionStudent $student, string $email, string $status, ?string $error = null, ?string $mailer = null): void
    {
        $dispatch = new EmailDispatch;
        $dispatch->forceFill([
            'organization_id' => $this->organizationId,
            'transition_round_id' => $student->transition_round_id,
            'access_link_id' => null,
            'message_type' => 'second_talk_notice',
            'recipient_email' => $email,
            'status' => $status,
            'mailer' => $status === 'sent' ? ($mailer ?? MailRouting::currentMailer()) : null,
            'sent_at' => $status === 'sent' ? now() : null,
            'error_code' => $error,
        ])->save();
    }

    private function address(SecondTalkPlan $plan, TransitionStudent $student): ?string
    {
        if ($this->recipient === self::SECONDARY) {
            return SecondTalkPlanning::allowsSecondaryEmail($plan->secondary_teacher_email) ? $plan->secondary_teacher_email : null;
        }
        /** @var TransitionTeacher|null $teacher nur Klassenlehrpersonen der Klasse des Kindes */
        $teacher = $student->transitionClass?->teachers->firstWhere('id', $this->recipient);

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
