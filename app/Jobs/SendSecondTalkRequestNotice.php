<?php

namespace App\Jobs;

use App\Access\RoleRequests;
use App\Jobs\Middleware\InOrganization;
use App\Mail\SecondTalkRequestMail;
use App\Models\EmailDispatch;
use App\Models\SecondTalkRequest;
use App\Models\User;
use App\Support\MailRouting;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\Process\SecondTalkRequests;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mitteilung über eine neue Anfrage für ein Zweitgespräch an ein Konto (#229, Auflagen 717, 719). Der Auftrag trägt nur
 * IDs. Vor dem Versand prüft er: Anfrage besteht und ist nicht erledigt, die Uneinigkeit im ZE1 gilt noch, Konto aktiv und noch zuständig bzw. berechtigt
 * (SecondTalkRequests::notifies) – sonst wird nichts gesendet (second_talk_request.notice_skipped, nur IDs).
 * Versandprotokoll email_dispatches «second_talk_request»: dienstliche Adresse, Zeit, Status, Versandweg, ohne Bezug
 * zum Kind.
 */
final class SendSecondTalkRequestNotice implements ShouldQueue
{
    use Queueable;

    public const MESSAGE_TYPE = 'second_talk_request';

    public int $tries = 5;

    public function __construct(
        public readonly string $requestId,
        public readonly string $organizationId,
        /** null = Adresse der Schulleitung, wenn mit Rollen aus Ident niemand bekannt ist (#432) */
        public readonly ?string $userId,
    ) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InOrganization($this->organizationId)];
    }

    public function handle(): void
    {
        $request = SecondTalkRequest::query()->with(['student.placementDecisions', 'student.round'])->find($this->requestId);
        if ($request === null) {
            return;   // inzwischen gelöscht (nicht eintretend, Einschulung gelöscht)
        }
        // Uneinigkeit gilt nicht mehr, oder Auftrag aus einer zurückgespielten Sicherung (#703, Auflage 1916)
        if (! SecondTalkPlanning::applies($request->student)) {
            // ohne Modell: gilt sie später wieder, holt SecondTalkRequests::automatic die Mitteilung nach
            SecondTalkRequest::query()->whereKey($request->id)->toBase()->update(['notified_at' => null]);
            $this->skip('not_applicable');

            return;
        }
        if ($request->student->round->isHeld()) {
            $this->skip('round_held');

            return;
        }
        $user = $this->userId !== null ? User::query()->find($this->userId) : null;
        $email = $this->userId === null ? RoleRequests::schoolHeadAddress()
            : ($user !== null && SecondTalkRequests::notifies($user, $request->student) ? $user->email : null);
        if ($request->done_at !== null || $email === null) {
            $this->skip($request->done_at !== null ? 'done' : 'recipient');

            return;
        }
        $mail = new SecondTalkRequestMail(url('/verwaltung/zuteilung/ze2-anfragen'));
        Mail::to($email)->send($mail);
        $this->protocol($request, $email, 'sent', mailer: MailRouting::currentMailer($mail));
    }

    public function failed(?Throwable $exception): void
    {
        $request = SecondTalkRequest::query()->inOrganization($this->organizationId)->find($this->requestId);
        $email = $this->userId !== null ? User::query()->inOrganization($this->organizationId)->find($this->userId)?->email : RoleRequests::schoolHeadAddress();
        if ($request === null || $email === null) {
            return;
        }
        $this->protocol($request, $email, 'failed', $exception !== null ? Str::limit(class_basename($exception), 60, '') : 'unknown');
    }

    private function protocol(SecondTalkRequest $request, string $email, string $status, ?string $error = null, ?string $mailer = null): void
    {
        $dispatch = new EmailDispatch;
        $dispatch->forceFill([
            'organization_id' => $this->organizationId,
            'transition_round_id' => $request->transition_round_id,
            'access_link_id' => null,
            'message_type' => self::MESSAGE_TYPE,
            'recipient_email' => $email,
            'status' => $status,
            'mailer' => $status === 'sent' ? ($mailer ?? MailRouting::currentMailer()) : null,
            'sent_at' => $status === 'sent' ? now() : null,
            'error_code' => $error,
        ])->save();
    }

    private function skip(string $reason): void
    {
        SecurityLog::record('second_talk_request.notice_skipped', $this->organizationId, [
            'request_id' => $this->requestId,
            'reason' => $reason,
        ]);
    }
}
