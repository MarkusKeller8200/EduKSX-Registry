<?php

namespace App\Jobs;

use App\Jobs\Middleware\InOrganization;
use App\Mail\TalkDateNoticeMail;
use App\Models\EmailDispatch;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Support\MailRouting;
use App\Support\Organization;
use App\Transition\Process\TalkDateMails;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Datum des Standortgesprächs an eine freigegebene Lehrperson der Sek (#744, Auflage 2074). Der Auftrag ist verschlüsselt und trägt nur
 * IDs und das Datum; beim Ausführen prüft er alles erneut: Schalter, Datum unverändert, Frist, Abschluss, «nicht eintretend», Freigabe und
 * Domain der Lehrperson, Klassenlehrperson noch in der Klasse. Sonst geht nichts hinaus, und der Stand am Formular wird zurückgesetzt.
 */
final class SendTalkDateNotice implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const TYPE = 'talk_date_notice';

    public int $tries = 5;

    public function __construct(
        public readonly string $dispatchId,
        public readonly string $organizationId,
        public readonly string $studentId,
        public readonly string $teacherId,
        public readonly string $classTeacherId,
        public readonly string $date,
    ) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InOrganization($this->organizationId)];
    }

    public function handle(): void
    {
        $dispatch = EmailDispatch::query()->inOrganization($this->organizationId)->find($this->dispatchId);
        if ($dispatch === null) {
            return;
        }
        /** @var TransitionStudent|null $student */
        $student = TransitionStudent::query()->inOrganization($this->organizationId)->with(['form', 'round', 'transitionClass.school', 'transitionClass.teachers'])->find($this->studentId);
        if ($student === null || TalkDateMails::date($student) !== $this->date) {
            $this->skip($dispatch, 'stale');

            return;
        }
        $teacher = TalkDateMails::teachers($student)->firstWhere('id', $this->teacherId);
        /** @var TransitionTeacher|null $classTeacher */
        $classTeacher = $student->transitionClass?->teachers->firstWhere('id', $this->classTeacherId);
        if ($teacher === null || $classTeacher === null) {
            $this->skip($dispatch, 'recipient');

            return;
        }
        $mail = new TalkDateNoticeMail(TalkDateMails::label($this->date), $student->schoolName(), trim($classTeacher->given_name.' '.$classTeacher->family_name));
        $mail->signedBy($student->sending_municipality_id);
        $sent = Mail::to($teacher->email)->send($mail);
        $dispatch->forceFill([
            'status' => 'sent',
            'mailer' => MailRouting::currentMailer($mail),
            'sent_at' => now(),
            'smtp_message_id' => $sent !== null ? Str::limit($sent->getMessageId(), 250, '') : null,
            'error_code' => null,
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        EmailDispatch::query()->inOrganization($this->organizationId)->whereKey($this->dispatchId)
            ->update(['status' => 'failed', 'error_code' => $exception !== null ? Str::limit(class_basename($exception), 60, '') : 'unknown']);
        Organization::run($this->organizationId, fn () => TalkDateMails::teacherNotSent($this->studentId, $this->date));
    }

    private function skip(EmailDispatch $dispatch, string $reason): void
    {
        $dispatch->forceFill(['status' => 'failed', 'error_code' => 'skipped_'.$reason])->save();
        TalkDateMails::teacherNotSent($this->studentId, $this->date);
        SecurityLog::record('talk_dates.mail_skipped', $this->organizationId, ['student_id' => $this->studentId, 'reason' => $reason]);
    }
}
