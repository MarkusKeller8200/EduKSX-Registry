<?php

namespace App\Jobs;

use App\Mail\SecondTalkNoticeMail;
use App\Models\EmailDispatch;
use App\Models\SecondTalkPlan;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Support\MailRouting;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Process\PrimarySchoolHeads;
use App\Transition\Process\SecondTalkPlanning;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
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
final class SendSecondTalkNotice implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Empfänger:in Sek-Lehrperson der Planung; ohne Vorsatz die ID einer Primar-Klassenlehrperson der Klasse */
    public const SECONDARY = 'secondary';

    /** Vorangestellt der ID einer Schulleitung des Primarschulhauses (#703) */
    public const PRIMARY_HEAD = 'primary_head:';

    public int $tries = 5;

    public function __construct(
        public readonly string $planId,
        public readonly string $organizationId,
        public readonly string $recipient,
        public readonly bool $changed = false,
        /** lock_version der Planung beim Auslösen der Mitteilung; null = nicht prüfen */
        public readonly ?int $notifiedVersion = null,
        /** Termin von der Klassenlehrperson eingetragen (#215): Text «Die Klassenlehrperson hat … festgelegt» */
        public readonly bool $byTeacher = false,
    ) {}

    public function handle(): void
    {
        $plan = SecondTalkPlan::query()->inOrganization($this->organizationId)->find($this->planId);
        if ($plan === null) {
            return;   // inzwischen gelöscht (nicht eintretend, Einschulung gelöscht)
        }
        if ($this->notifiedVersion !== null && $plan->lock_version !== $this->notifiedVersion) {
            $this->skip('stale');

            return;
        }
        $student = $this->student($plan);
        if ($student === null || ! SecondTalkPlanning::applies($student)) {
            $this->skip('not_applicable');

            return;
        }
        if ($student->round->isHeld()) {
            $this->skip('round_held');   // Auftrag aus einer zurückgespielten Sicherung (Auflage 1534)

            return;
        }
        $email = $this->address($plan, $student);
        if ($email === null) {
            $this->skip('recipient');

            return;
        }
        $scheduledLabel = null;
        if ($plan->scheduled_at !== null) {
            $scheduled = $plan->scheduled_at->copy()->setTimezone('Europe/Zurich');
            $scheduled->locale('de');
            $scheduledLabel = $scheduled->isoFormat('dddd, DD.MM.YYYY').', '.$scheduled->format('H:i').' Uhr';
        }
        $mail = new SecondTalkNoticeMail(
            trim($student->given_name).' '.mb_substr(trim($student->family_name), 0, 1).'.',
            $student->className(),
            $student->schoolName(),
            $scheduledLabel,
            $plan->place ?? SecondTalkNoticeMail::PLACE_OPEN,
            $plan->secondary_teacher_name,
            // Mitteilung der KLP: «geändert» nur, wenn die Sek-LP schon eine Mitteilung erhalten hat (zusammengefasst, Auflage 679)
            $this->byTeacher ? $plan->secondary_notified_at !== null : $this->changed,
            match (true) {
                $this->recipient === self::SECONDARY => SecondTalkNoticeMail::FOR_SECONDARY,
                $this->toPrimaryHead() => SecondTalkNoticeMail::FOR_PRIMARY_HEAD,
                default => SecondTalkNoticeMail::FOR_CLASS_TEACHER,
            },
            $this->contacts($plan, $student),
            $this->byTeacher,
        );
        // Signatur der Gemeinde nur in den Mitteilungen an die Primarschule (#315); an die Sek-LP die der Sek
        if ($this->recipient !== self::SECONDARY) {
            $mail->signedBy($student->sending_municipality_id);
        }
        Mail::to($email)->send($mail);
        if ($this->recipient === self::SECONDARY) {
            // ohne Modell-Ereignisse: kein neuer Stand (lock_version) und keine Historie für diesen Vermerk
            SecondTalkPlan::query()->inOrganization($this->organizationId)->whereKey($plan->id)
                ->toBase()->update(['secondary_notified_at' => now()]);
        }
        $this->protocol($student, $email, 'sent', mailer: MailRouting::currentMailer($mail));
    }

    /** Nach dem letzten Fehlversuch: Eintrag «failed» im Versandprotokoll, sofern die Adresse noch zulässig ist. */
    public function failed(?Throwable $exception): void
    {
        $plan = SecondTalkPlan::query()->inOrganization($this->organizationId)->find($this->planId);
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
        $student = TransitionStudent::query()->inOrganization($this->organizationId)->with(['round', 'placementDecisions', 'transitionClass.school', 'transitionClass.teachers'])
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
        if ($this->toPrimaryHead()) {
            // nur Schulleitungen des Schulhauses und der Einschulung, Domain der Schulgemeinde (Auflage 1918)
            return PrimarySchoolHeads::reachable($student)->firstWhere('id', substr($this->recipient, strlen(self::PRIMARY_HEAD)))?->email;
        }
        /** @var TransitionTeacher|null $teacher nur Klassenlehrpersonen der Klasse des Kindes */
        $teacher = $student->transitionClass?->teachers->firstWhere('id', $this->recipient);

        return $teacher !== null && TeacherEmailDomains::allows($teacher, $teacher->email) ? $teacher->email : null;
    }

    /**
     * Kontakt für das Vorgespräch (#215, Auflage 678): an die Sek-Lehrperson die Klassenlehrpersonen der Klasse, an
     * eine Klassenlehrperson die Sek-Lehrperson; je Name und dienstliche Adresse, Adresse nur aus erlaubter Domain.
     *
     * @return list<string> leer für die Schulleitung Primar (Auflage 1917)
     */
    private function contacts(SecondTalkPlan $plan, TransitionStudent $student): array
    {
        if ($this->toPrimaryHead()) {
            return [];
        }
        if ($this->recipient !== self::SECONDARY) {
            $email = SecondTalkPlanning::allowsSecondaryEmail($plan->secondary_teacher_email) ? $plan->secondary_teacher_email : null;

            return [$plan->secondary_teacher_name.($email !== null ? ', '.$email : '')];
        }
        $contacts = [];
        foreach ($student->transitionClass->teachers ?? [] as $teacher) {
            /** @var TransitionTeacher $teacher */
            $name = trim($teacher->given_name.' '.$teacher->family_name);
            $email = TeacherEmailDomains::allows($teacher, $teacher->email) ? $teacher->email : null;
            $contacts[] = $name.($email !== null ? ', '.$email : '');
        }

        return $contacts;
    }

    private function toPrimaryHead(): bool
    {
        return str_starts_with($this->recipient, self::PRIMARY_HEAD);
    }

    private function skip(string $reason): void
    {
        SecurityLog::record('second_talk.notice_skipped', $this->organizationId, [
            'plan_id' => $this->planId,
            'reason' => $reason,
        ]);
    }
}
