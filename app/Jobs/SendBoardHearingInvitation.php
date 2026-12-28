<?php

namespace App\Jobs;

use App\Mail\BoardHearingInvitationMail;
use App\Models\BoardHearing;
use App\Models\EmailDispatch;
use App\Models\TransitionStudent;
use App\Support\MailRouting;
use App\Transition\Process\BoardHearings;
use App\Transition\Process\PrimarySchoolHeads;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Einladung zum Anhörungstermin an eine Empfänger:in (#203, U45, Datenschutz-Auflage 638). Der Auftrag trägt nur IDs
 * und die Rolle; Adresse und Inhalt werden beim Ausführen frisch gelesen. Vor dem Versand prüft er den Zustand: Termin
 * besteht noch und ist seit der Einladung unverändert (sonst «stale»), Kind weiterhin an die Schulpflege überwiesen und
 * noch nicht entschieden, Adresse aus erlaubter Domain – sonst wird nichts gesendet (Sicherheitsprotokoll
 * board_hearing.invitation_skipped nur mit IDs). Versandprotokoll email_dispatches (Art «hearing_invitation») nur mit
 * dienstlicher Adresse, Zeit, Art, Status und Versandweg, ohne Bezug zum Kind.
 */
final class SendBoardHearingInvitation implements ShouldQueue
{
    use Queueable;

    public const SCHOOL_HEAD = 'school_head';

    public const SECONDARY_TEACHER = 'secondary_teacher';

    public int $tries = 5;

    public function __construct(
        public readonly string $hearingId,
        public readonly string $organizationId,
        public readonly string $recipient,
        public readonly bool $changed = false,
        /** lock_version des Termins beim Auslösen der Einladung; null = nicht prüfen */
        public readonly ?int $notifiedVersion = null,
    ) {}

    public function handle(): void
    {
        $hearing = $this->hearing();
        if ($hearing === null) {
            return;   // inzwischen gelöscht (nicht eintretend, Einschulung gelöscht, von Hand gelöscht)
        }
        if ($this->notifiedVersion !== null && $hearing->lock_version !== $this->notifiedVersion) {
            $this->skip('stale');

            return;
        }
        $student = $this->student($hearing);
        if ($student === null || ! BoardHearings::applies($student)) {
            $this->skip('not_applicable');

            return;
        }
        if ($student->round->isHeld()) {
            $this->skip('round_held');   // Auftrag aus einer zurückgespielten Sicherung (Auflage 1534)

            return;
        }
        $email = $this->address($hearing, $student);
        if ($email === null) {
            $this->skip('recipient');

            return;
        }
        $scheduled = $hearing->scheduled_at->copy();
        $scheduled->locale('de');
        $participants = [$hearing->school_head_name.' (Schulleitung Primarschule)'];
        if ($hearing->secondary_teacher_name !== null) {
            $participants[] = $hearing->secondary_teacher_name.' (Lehrperson Sekundarschule)';
        }
        $mail = new BoardHearingInvitationMail(
            BoardHearingInvitationMail::childLabel($student->given_name, $student->family_name),
            $student->className(),
            $student->schoolName(),
            $scheduled->isoFormat('dddd, DD.MM.YYYY').', '.$scheduled->format('H:i').' Uhr',
            $hearing->place ?? 'wird noch mitgeteilt',
            $participants,
            $this->changed,
        );
        Mail::to($email)->send($mail);
        $this->protocol($student, $email, 'sent', mailer: MailRouting::currentMailer($mail));
    }

    /** Nach dem letzten Fehlversuch: Eintrag «failed» im Versandprotokoll, sofern die Adresse noch zulässig ist. */
    public function failed(?Throwable $exception): void
    {
        $hearing = $this->hearing();
        $student = $hearing !== null ? $this->student($hearing) : null;
        $email = $hearing !== null && $student !== null ? $this->address($hearing, $student) : null;
        if ($student === null || $email === null) {
            return;
        }
        $this->protocol($student, $email, 'failed', $exception !== null ? Str::limit(class_basename($exception), 60, '') : 'unknown');
    }

    private function hearing(): ?BoardHearing
    {
        /** @var BoardHearing|null $hearing */
        $hearing = BoardHearing::query()->inOrganization($this->organizationId)->find($this->hearingId);

        return $hearing;
    }

    private function student(BoardHearing $hearing): ?TransitionStudent
    {
        /** @var TransitionStudent|null $student */
        $student = TransitionStudent::query()->inOrganization($this->organizationId)->with(['round', 'placementDecisions', 'transitionClass.school'])
            ->find($hearing->transition_student_id);

        return $student;
    }

    /** Versandprotokoll: dienstliche Adresse, Zeit, Art, Status – kein Kind, kein Termin (Auflage 638). */
    private function protocol(TransitionStudent $student, string $email, string $status, ?string $error = null, ?string $mailer = null): void
    {
        $dispatch = new EmailDispatch;
        $dispatch->forceFill([
            'organization_id' => $this->organizationId,
            'transition_round_id' => $student->transition_round_id,
            'access_link_id' => null,
            'message_type' => 'hearing_invitation',
            'recipient_email' => $email,
            'status' => $status,
            'mailer' => $status === 'sent' ? ($mailer ?? MailRouting::currentMailer()) : null,
            'sent_at' => $status === 'sent' ? now() : null,
            'error_code' => $error,
        ])->save();
    }

    private function address(BoardHearing $hearing, TransitionStudent $student): ?string
    {
        // die Mail nennt die Schulleitung der Primarschule: Gehört die Adresse nicht dazu, erhält auch die Lehrperson keine (#735)
        if (! PrimarySchoolHeads::allowsEmail($student, $hearing->school_head_email)) {
            return null;
        }
        $email = BoardHearings::addresses($hearing)[$this->recipient] ?? null;

        return $email !== null && BoardHearings::allows($this->recipient, $student, $email) ? $email : null;
    }

    private function skip(string $reason): void
    {
        SecurityLog::record('board_hearing.invitation_skipped', $this->organizationId, [
            'hearing_id' => $this->hearingId,
            'reason' => $reason,
        ]);
    }
}
